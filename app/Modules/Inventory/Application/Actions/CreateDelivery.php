<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Étape 1 d'un bon de livraison : la direction demande des quantités, du magasin
 * central vers un site. Statut « À préparer », aucun mouvement de stock.
 */
final class CreateDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly Sites $sites,
        private readonly CodeGenerator $codes,
        private readonly DeliveryRules $rules,
    ) {}

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $toSiteId, string $fromWarehouseId, string $toWarehouseId, array $lines): array
    {
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_CREATE);
        $this->rules->ensureCentral();

        $from = $this->warehouse($fromWarehouseId, 'de départ');
        $to = $this->warehouse($toWarehouseId, 'd’arrivée');
        $fromSite = $this->sites->find((string) $from->site_id);
        $toSite = $this->sites->find($toSiteId);
        if ($toSite === null || ! $toSite['is_active']) {
            throw new BusinessRuleViolation('Site destinataire inconnu ou désactivé.');
        }
        if ($fromSite === null || $fromSite['type'] !== SiteType::Production->value) {
            throw new BusinessRuleViolation('L’emplacement de départ doit être au magasin central (site de production).');
        }
        if ((string) $to->site_id !== $toSite['id']) {
            throw new BusinessRuleViolation('L’emplacement d’arrivée n’appartient pas au site destinataire.');
        }
        if ($fromSite['id'] === $toSite['id']) {
            throw new BusinessRuleViolation('Le site destinataire doit être différent du site de départ.');
        }

        $requested = $this->requested($lines);

        return Transaction::run(function () use ($actorId, $fromSite, $toSite, $from, $to, $requested) {
            $id = Id::generate();
            $number = $this->codes->delivery();
            $now = now('UTC');
            $values = [
                'number' => $number, 'from_warehouse_id' => (string) $from->id, 'to_site_id' => $toSite['id'],
                'to_warehouse_id' => (string) $to->id, 'status' => DeliveryStatus::ToPrepare->value,
            ];
            $common = ['version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId];
            DB::table('stock_transfers')->insert($values + ['id' => $id, 'site_id' => $fromSite['id']] + $common);

            $lines = [];
            foreach ($requested as $productId => $quantity) {
                $line = ['id' => Id::generate(), 'product_id' => $productId, 'position' => count($lines) + 1, 'requested_quantity' => $quantity];
                DB::table('stock_transfer_lines')->insert($line + ['transfer_id' => $id] + $common);
                $lines[] = $line;
            }

            $this->audit->record($actorId, 'inventory.delivery.created', 'stock_transfers', $id, $fromSite['id'], null, $values + ['lines' => $lines]);
            $this->outbox->record('inventory.delivery.created', 'stock_transfers', $id, 1, $values + ['lines' => $lines], $fromSite['id']);

            return ['id' => $id, 'number' => $number];
        });
    }

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array<string, string> produit => quantité demandée, en unité de stock
     */
    private function requested(array $lines): array
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins un article.');
        }
        $infos = $this->products->stockInfos(array_map(fn (DeliveryLine $l) => $l->productId, $lines));
        $result = [];
        foreach ($lines as $line) {
            $info = $infos[$line->productId] ?? null;
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            if (isset($result[$line->productId])) {
                throw new BusinessRuleViolation("{$info->name} figure deux fois sur le bon.");
            }
            $quantity = StockUnits::toStock($line->quantity, $line->unit, $info);
            if (! $quantity->isPositive()) {
                throw new BusinessRuleViolation("La quantité demandée de {$info->name} doit être positive.");
            }
            $result[$line->productId] = $quantity->toDecimal();
        }

        return $result;
    }

    private function warehouse(string $id, string $label): stdClass
    {
        return DB::table('warehouses')->where('id', $id)->where('is_active', true)->whereNull('deleted_at')->first(['id', 'site_id'])
            ?? throw new BusinessRuleViolation("Emplacement {$label} introuvable ou inactif.");
    }
}
