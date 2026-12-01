<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Active ou désactive un emplacement. Rien n'est supprimé : un emplacement
 * inactif garde son journal, mais n'accepte plus de mouvement.
 */
final class ChangeWarehouseStatus
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
    ) {}

    public function handle(string $actorId, string $warehouseId, bool $active): void
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La gestion des emplacements se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::SITE_MANAGE);

        Transaction::run(function () use ($actorId, $warehouseId, $active) {
            $warehouse = DB::table('warehouses')->where('id', Id::toBytes($warehouseId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['site_id', 'is_active', 'version']);
            if ($warehouse === null) {
                throw new BusinessRuleViolation('Emplacement inconnu.');
            }
            if ((bool) $warehouse->is_active === $active) {
                throw new BusinessRuleViolation($active ? 'Cet emplacement est déjà actif.' : 'Cet emplacement est déjà inactif.');
            }

            $version = (int) $warehouse->version + 1;
            DB::table('warehouses')->where('id', Id::toBytes($warehouseId))
                ->update(['is_active' => $active, 'version' => $version, 'updated_at' => now('UTC')]);

            $siteId = (string) Id::fromBytes($warehouse->site_id);
            $action = $active ? 'inventory.warehouse.reactivated' : 'inventory.warehouse.deactivated';
            $this->audit->record($actorId, $action, 'warehouses', $warehouseId, $siteId, ['is_active' => ! $active], ['is_active' => $active]);
            $this->outbox->record($action, 'warehouses', $warehouseId, $version, ['is_active' => $active], $siteId);
        });
    }
}
