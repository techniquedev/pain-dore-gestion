<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Étape 1 d'un bon de livraison : la direction demande des quantités, du magasin
 * général (ou d'un emplacement d'un site de production) vers un autre site. Chaque article arrive dans un
 * emplacement autorisé par sa fiche, le principal par défaut. Statut « À préparer », aucun mouvement de stock.
 */
final class CreateDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly Sites $sites,
        private readonly CodeGenerator $codes,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
    ) {}

    /**
     * @param  list<DeliveryLine>  $lines
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $toSiteId, string $fromWarehouseId, array $lines): array
    {
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_CREATE);
        $this->rules->ensureCentral();

        $from = DB::table('warehouses')->where('id', $fromWarehouseId)->where('is_active', true)->whereNull('deleted_at')->first(['id', 'site_id', 'type'])
            ?? throw new BusinessRuleViolation('Lieu de départ introuvable ou inactif.');
        $fromSite = $this->sites->find((string) $from->site_id);
        $toSite = $this->sites->find($toSiteId);
        if ($toSite === null || ! $toSite['is_active']) {
            throw new BusinessRuleViolation('Site destinataire inconnu ou désactivé.');
        }
        if ($fromSite === null || ! in_array((string) $from->type, WarehouseType::stores(), true)
            || ($fromSite['type'] !== SiteType::Main->value && $fromSite['produces'] === [])) {
            throw new BusinessRuleViolation('Une livraison part du magasin général ou d’un emplacement d’un site de production.');
        }
        if ($fromSite['id'] === $toSite['id']) {
            throw new BusinessRuleViolation('Le site destinataire doit être différent du site de départ : dans un même site, faire une mise en rayon ou un déplacement.');
        }

        $requested = $this->rules->requested($lines, $toSite['id']);

        return Transaction::run(function () use ($actorId, $fromSite, $toSite, $from, $requested) {
            $id = Id::generate();
            $number = $this->codes->delivery();
            $now = now('UTC');
            $values = [
                'number' => $number, 'from_warehouse_id' => (string) $from->id, 'to_site_id' => $toSite['id'],
                'status' => DeliveryStatus::ToPrepare->value,
            ];
            $common = ['version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId];
            DB::table('stock_transfers')->insert($values + ['id' => $id, 'site_id' => $fromSite['id']] + $common);

            $lines = [];
            foreach ($requested as $productId => ['quantity' => $quantity, 'warehouse' => $warehouse]) {
                $line = ['id' => Id::generate(), 'product_id' => $productId, 'position' => count($lines) + 1, 'requested_quantity' => $quantity, 'to_warehouse_id' => $warehouse];
                DB::table('stock_transfer_lines')->insert($line + ['transfer_id' => $id] + $common);
                $lines[] = $line;
            }

            $this->journal->event($actorId, $id, DeliveryEventType::Created, array_map(
                fn (array $l) => ['line_id' => $l['id'], 'product_id' => $l['product_id'], 'before' => null, 'after' => $l['requested_quantity']], $lines,
            ));
            $this->audit->record($actorId, 'inventory.delivery.created', 'stock_transfers', $id, $fromSite['id'], null, $values + ['lines' => $lines]);
            $this->outbox->record('inventory.delivery.created', 'stock_transfers', $id, 1, $values + ['lines' => $lines], $fromSite['id']);

            return ['id' => $id, 'number' => $number];
        });
    }
}
