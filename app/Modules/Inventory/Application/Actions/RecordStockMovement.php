<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\MovementResult;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Enregistre un ou plusieurs mouvements de stock, de façon atomique.
 *
 * Pour chaque ligne, dans UNE transaction :
 *   1 ligne stock_movements + mise à jour de stock_levels + 1 événement outbox.
 *
 * Concurrence : chaque niveau est verrouillé (SELECT … FOR UPDATE) avant
 * modification, toujours dans le même ordre (product_id puis warehouse_id
 * croissants) pour éviter les interblocages ; la transaction est rejouée
 * jusqu'à 3 fois en cas d'interblocage détecté.
 */
final class RecordStockMovement
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly ProductLookup $products,
        private readonly CurrentSite $currentSite,
    ) {}

    /**
     * @param  list<MovementLine>  $lines
     * @param  array{type: string, id: string}|null  $reference  ex. ['type' => 'purchase', 'id' => '…']
     */
    public function handle(string $actorId, array $lines, ?array $reference = null, ?DateTimeInterface $occurredAt = null): MovementResult
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Aucune ligne de mouvement.');
        }

        // 1. Validation hors transaction : rien ne s'ouvre si l'entrée est invalide.
        $deltas = [];
        $infos = [];
        $sites = [];
        foreach ($lines as $i => $line) {
            $sites[$i] = $this->warehouseSite($line->warehouseId);
            // Le droit est vérifié sur le site de l'emplacement (un magasinier n'agit que sur ses sites).
            $this->authorizer->ensure($actorId, $line->type->permission(), (string) Id::fromBytes($sites[$i]));

            $info = $this->products->stockInfo($line->productId);
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            $infos[$i] = $info;

            if ($line->type === MovementType::Adjustment && trim((string) $line->reason) === '') {
                throw new BusinessRuleViolation("Le motif est obligatoire pour un ajustement ({$info->name}).");
            }

            try {
                $qty = Quantity::of($this->inStockUnit($line, $info), 'stock');
            } catch (InvalidArgumentException) {
                throw new BusinessRuleViolation("Quantité invalide pour {$info->name} (3 décimales au plus).");
            }
            if ($qty->isZero()) {
                throw new BusinessRuleViolation('Une quantité nulle ne crée pas de mouvement.');
            }
            if ($line->type->sign() !== 0 && $qty->isNegative()) {
                throw new BusinessRuleViolation('Pour une entrée ou une sortie, saisir une quantité positive.');
            }
            $deltas[$i] = $line->type->sign() === -1 ? $qty->negate() : $qty;
        }

        // 2. Lignes de niveau manquantes créées à zéro AVANT la transaction : dans la
        //    transaction on ne verrouille que des lignes existantes (verrous de ligne
        //    simples, sans verrou d'intervalle source d'interblocages).
        foreach ($lines as $i => $line) {
            $this->ensureLevelExists($line, $sites[$i], $infos[$i]);
        }

        // 3. Ordre de verrouillage stable.
        $order = array_keys($lines);
        usort($order, fn (int $a, int $b) => [Id::toBytes($lines[$a]->productId), Id::toBytes($lines[$a]->warehouseId)]
            <=> [Id::toBytes($lines[$b]->productId), Id::toBytes($lines[$b]->warehouseId)]);

        $occurredAt ??= now('UTC');

        return Transaction::run(function () use ($actorId, $lines, $deltas, $infos, $sites, $order, $reference, $occurredAt) {
            $movementIds = [];
            $balances = [];
            $below = [];
            $now = now('UTC');

            foreach ($order as $i) {
                $line = $lines[$i];
                $info = $infos[$i];
                $siteBin = $sites[$i];
                $warehouseBin = Id::toBytes($line->warehouseId);
                $productBin = Id::toBytes($line->productId);

                $level = DB::table('stock_levels')
                    ->where('warehouse_id', $warehouseBin)
                    ->where('product_id', $productBin)
                    ->lockForUpdate()
                    ->first() ?? throw new RuntimeException('Niveau de stock introuvable.');

                $current = Quantity::of((string) $level->quantity, 'stock');
                $next = $current->add($deltas[$i]);
                if ($next->isNegative() && ! $info->allowNegativeStock) {
                    // RG-04 : le stock d'un emplacement ne devient jamais négatif.
                    throw new BusinessRuleViolation(sprintf(
                        'Stock insuffisant pour %s : disponible %s, demandé %s.',
                        $info->name, self::display($current, $info), self::display($deltas[$i]->negate(), $info),
                    ));
                }

                $movementId = Id::generate();
                DB::table('stock_movements')->insert([
                    'id' => Id::toBytes($movementId),
                    'site_id' => $siteBin,
                    'warehouse_id' => $warehouseBin,
                    'product_id' => $productBin,
                    'type' => $line->type->value,
                    'quantity' => $deltas[$i]->toDecimal(),
                    'balance_after' => $next->toDecimal(),
                    'reference_type' => $reference['type'] ?? null,
                    'reference_id' => isset($reference['id']) ? Id::toBytes($reference['id']) : null,
                    'reason' => $line->reason,
                    'occurred_at' => $occurredAt,
                    'version' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'created_by' => Id::toBytes($actorId),
                ]);

                DB::table('stock_levels')->where('id', $level->id)->update([
                    'quantity' => $next->toDecimal(),
                    'allow_negative' => $info->allowNegativeStock,
                    'version' => DB::raw('version + 1'),
                    'updated_at' => $now,
                ]);

                $this->outbox->record('inventory.movement.recorded', 'stock_movements', $movementId, 1, [
                    'warehouse_id' => $line->warehouseId,
                    'product_id' => $line->productId,
                    'type' => $line->type->value,
                    'quantity' => $deltas[$i]->toDecimal(),
                    'balance_after' => $next->toDecimal(),
                    'reference_type' => $reference['type'] ?? null,
                    'reference_id' => $reference['id'] ?? null,
                    'reason' => $line->reason,
                    'occurred_at' => $occurredAt->format('Y-m-d\TH:i:s.uP'),
                    'created_by' => $actorId,
                ], Id::fromBytes($siteBin));

                $movementIds[] = $movementId;
                $balances[$line->warehouseId.':'.$line->productId] = $next->toDecimal();

                $threshold = Quantity::of($info->alertThreshold, 'stock');
                if ($threshold->isPositive() && $next->subtract($threshold)->isNegative()) {
                    $below[] = $line->productId;
                }
            }

            return new MovementResult($movementIds, $balances, array_values(array_unique($below)));
        });
    }

    /** Quantité de la ligne dans l'unité de stock (conversion exacte depuis l'unité d'achat). */
    private function inStockUnit(MovementLine $line, ProductStockInfo $info): string
    {
        try {
            $quantity = Decimal::normalize($line->quantity);
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation("Quantité invalide pour {$info->name} (3 décimales au plus).");
        }
        if ($line->unit === MovementLine::UNIT_STOCK) {
            return $quantity;
        }
        if ($line->unit !== MovementLine::UNIT_PURCHASE || $info->purchaseFactor === null) {
            throw new BusinessRuleViolation("{$info->name} n’a pas d’unité d’achat : saisir la quantité en {$info->stockUnitCode}.");
        }

        return Decimal::round(Decimal::mul($quantity, $info->purchaseFactor), 3);
    }

    /** « 15 kg », « 2,5 sacs (125 kg) » pour les messages. */
    private static function display(Quantity $quantity, ProductStockInfo $info): string
    {
        $stock = str_replace('.', ',', Decimal::trim($quantity->toDecimal()));
        $unit = Decimal::compare(Decimal::trim(ltrim($quantity->toDecimal(), '-')), '2') >= 0 ? $info->stockUnitPlural : $info->stockUnitShort;

        return $stock.' '.($unit !== '' ? $unit : $info->stockUnitCode);
    }

    /** Site propriétaire de l'entrepôt (binaire), après contrôle d'appartenance au site courant. */
    private function warehouseSite(string $warehouseId): string
    {
        $warehouse = DB::table('warehouses')->where('id', Id::toBytes($warehouseId))->whereNull('deleted_at')->first();
        if ($warehouse === null || ! $warehouse->is_active) {
            throw new BusinessRuleViolation('Entrepôt introuvable ou inactif.');
        }
        // Serveur de site configuré : seuls ses emplacements (sans site configuré, pas de filtrage, comme SiteScope).
        if ($this->currentSite->isSite() && $this->currentSite->id() !== null && $warehouse->site_id !== Id::toBytes($this->currentSite->id())) {
            throw new BusinessRuleViolation("Cet entrepôt n'appartient pas à ce site.");
        }

        return $warehouse->site_id;
    }

    private function ensureLevelExists(MovementLine $line, string $siteBin, ProductStockInfo $info): void
    {
        $now = now('UTC');
        DB::table('stock_levels')->insertOrIgnore([
            'id' => Id::toBytes(Id::generate()),
            'site_id' => $siteBin,
            'warehouse_id' => Id::toBytes($line->warehouseId),
            'product_id' => Id::toBytes($line->productId),
            'quantity' => '0.000',
            'allow_negative' => $info->allowNegativeStock,
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
