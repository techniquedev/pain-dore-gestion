<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\MovementResult;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Enregistre un ou plusieurs mouvements de stock, de façon atomique.
 *
 * Pour chaque ligne, dans UNE transaction :
 *   1 ligne stock_movements + mise à jour de stock_levels et stock_lots + 1 événement outbox.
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
        private readonly StockLots $lots,
    ) {}

    /**
     * @param  list<MovementLine>  $lines
     * @param  array{type: string, id: string}|null  $reference  ex. ['type' => 'transfer', 'id' => '…']
     * @param  string|null  $permission  droit exigé à la place de celui du type (étapes d'un bon de livraison)
     * @param  string|null  $permissionSiteId  site où ce droit est vérifié, à la place de celui du lieu de stock (bon de sortie vers l'atelier d'un autre site)
     */
    public function handle(string $actorId, array $lines, ?array $reference = null, ?DateTimeInterface $occurredAt = null, ?string $permission = null, ?string $permissionSiteId = null): MovementResult
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Aucune ligne de mouvement.');
        }

        // 1. Validation hors transaction : rien ne s'ouvre si l'entrée est invalide.
        $deltas = [];
        $infos = [];
        $sites = [];
        $types = [];
        foreach ($lines as $i => $line) {
            [$sites[$i], $types[$i]] = $this->warehouse($line->warehouseId);
            // Le droit est vérifié sur le site de l'emplacement (un magasinier n'agit que sur ses sites).
            $this->authorizer->ensure($actorId, $permission ?? $line->type->permission(), $permissionSiteId ?? $sites[$i]);

            $info = $this->products->stockInfo($line->productId);
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            $infos[$i] = $info;

            if ($line->type === MovementType::Adjustment && trim((string) $line->reason) === '') {
                throw new BusinessRuleViolation("Le motif est obligatoire pour un ajustement ({$info->name}).");
            }

            if ($line->scrap && ($line->type !== MovementType::Out || trim((string) $line->reason) === '')) {
                throw new BusinessRuleViolation("Le motif est obligatoire pour un rebut ({$info->name}).");
            }

            $qty = StockUnits::toStock($line->quantity, $line->unit, $info);
            if ($qty->isZero()) {
                throw new BusinessRuleViolation('Une quantité nulle ne crée pas de mouvement.');
            }
            if ($line->type->sign() !== 0 && $qty->isNegative()) {
                throw new BusinessRuleViolation('Pour une entrée ou une sortie, saisir une quantité positive.');
            }
            $deltas[$i] = $line->type->sign() === -1 ? $qty->negate() : $qty;
            // Rien n'entre dans un emplacement que la fiche produit n'autorise pas ; on peut toujours en sortir.
            if ($deltas[$i]->isPositive() && ($location = $types[$i]->location()) !== null) {
                $info->ensureAllowedIn($location);
            }
        }

        // 2. Lignes de niveau manquantes créées à zéro AVANT la transaction : dans la
        //    transaction on ne verrouille que des lignes existantes (verrous de ligne
        //    simples, sans verrou d'intervalle source d'interblocages).
        foreach ($lines as $i => $line) {
            $this->ensureLevelExists($line, $sites[$i], $infos[$i]);
        }

        // 3. Ordre de verrouillage stable.
        $order = array_keys($lines);
        usort($order, fn (int $a, int $b) => [$lines[$a]->productId, $lines[$a]->warehouseId]
            <=> [$lines[$b]->productId, $lines[$b]->warehouseId]);

        $occurredAt ??= now('UTC');

        return Transaction::run(function () use ($actorId, $lines, $deltas, $infos, $sites, $order, $reference, $occurredAt) {
            $movementIds = [];
            $balances = [];
            $below = [];
            $lots = [];
            $now = now('UTC');

            foreach ($order as $i) {
                $line = $lines[$i];
                $info = $infos[$i];
                $siteId = $sites[$i];
                $warehouseId = $line->warehouseId;
                $productId = $line->productId;

                $level = DB::table('stock_levels')
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first() ?? throw new RuntimeException('Niveau de stock introuvable.');

                $current = Quantity::of((string) $level->quantity, 'stock');
                $next = $current->add($deltas[$i]);
                if ($next->isNegative() && ($line->neverNegative || ! $info->allowNegativeStock)) {
                    // RG-04 : le stock d'un emplacement ne devient jamais négatif.
                    throw new BusinessRuleViolation(sprintf(
                        'Stock insuffisant pour %s : disponible %s, demandé %s.',
                        $info->name, StockUnits::display($current, $info), StockUnits::display($deltas[$i]->negate(), $info),
                    ));
                }

                // Rebut, ou correction après comptage (signe libre) : seuls à pouvoir toucher un lot périmé.
                $withExpired = $line->scrap || $line->type->sign() === 0;
                if ($deltas[$i]->isNegative() && ! $withExpired) {
                    $this->lots->ensureNotExpired($warehouseId, $info, $current, $deltas[$i]->negate(), $line->firstLot);
                }
                $lots[$i] = match (true) {
                    ! $deltas[$i]->isNegative() => $this->lots->put($actorId, $siteId, $warehouseId, $productId, $line->lots, $next),
                    $line->withoutLot => [],
                    default => $this->lots->take($warehouseId, $productId, $deltas[$i]->negate(), $line->firstLot, $withExpired),
                };

                $movementId = Id::generate();
                DB::table('stock_movements')->insert([
                    'id' => $movementId,
                    'site_id' => $siteId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'type' => $line->type->value,
                    'quantity' => $deltas[$i]->toDecimal(),
                    'balance_after' => $next->toDecimal(),
                    'reference_type' => $reference['type'] ?? null,
                    'reference_id' => isset($reference['id']) ? $reference['id'] : null,
                    'reason' => $line->reason,
                    'lots' => $lots[$i] === [] ? null : json_encode($lots[$i], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'occurred_at' => $occurredAt,
                    'version' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'created_by' => $actorId,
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
                    'lots' => $lots[$i],
                    'occurred_at' => $occurredAt->format('Y-m-d\TH:i:s.uP'),
                    'created_by' => $actorId,
                ], $siteId);

                $movementIds[] = $movementId;
                $balances[$line->warehouseId.':'.$line->productId] = $next->toDecimal();

                $threshold = Quantity::of($info->alertThreshold, 'stock');
                if ($threshold->isPositive() && $next->subtract($threshold)->isNegative()) {
                    $below[] = $line->productId;
                }
            }

            return new MovementResult($movementIds, $balances, array_values(array_unique($below)), $lots);
        });
    }

    /**
     * Site et type de l'entrepôt, après contrôle d'appartenance au site courant.
     *
     * @return array{0: string, 1: WarehouseType}
     */
    private function warehouse(string $warehouseId): array
    {
        $warehouse = DB::table('warehouses')->where('id', $warehouseId)->whereNull('deleted_at')->first();
        if ($warehouse === null || ! $warehouse->is_active) {
            throw new BusinessRuleViolation('Entrepôt introuvable ou inactif.');
        }
        // Serveur de site configuré : seuls ses emplacements (sans site configuré, pas de filtrage, comme SiteScope).
        if ($this->currentSite->isSite() && $this->currentSite->id() !== null && ! Id::same((string) $warehouse->site_id, $this->currentSite->id())) {
            throw new BusinessRuleViolation("Cet entrepôt n'appartient pas à ce site.");
        }

        return [(string) $warehouse->site_id, WarehouseType::from((string) $warehouse->type)];
    }

    private function ensureLevelExists(MovementLine $line, string $siteId, ProductStockInfo $info): void
    {
        $now = now('UTC');
        DB::table('stock_levels')->insertOrIgnore([
            'id' => Id::generate(),
            'site_id' => $siteId,
            'warehouse_id' => $line->warehouseId,
            'product_id' => $line->productId,
            'quantity' => '0.000',
            'allow_negative' => $info->allowNegativeStock,
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
