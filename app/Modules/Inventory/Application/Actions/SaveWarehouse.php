<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\WarehouseData;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Création et modification d'un emplacement de stockage (entrepôt).
 * Référentiel : uniquement sur le central, permission identity.site.manage.
 * Le code (SITE-01-E01) est attribué par le système et contient celui du site :
 * un emplacement ne change donc jamais de code ni de site. Jamais de suppression : voir ChangeWarehouseStatus.
 */
final class SaveWarehouse
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
        private readonly Sites $sites,
        private readonly CodeGenerator $codes,
    ) {}

    public function create(string $actorId, string $siteId, WarehouseData $data): string
    {
        $values = $this->validated($actorId, $data);
        $site = $this->sites->find($siteId);
        if ($site === null || ! $site['is_active']) {
            throw new BusinessRuleViolation('Site inconnu ou désactivé.');
        }

        return Transaction::run(function () use ($actorId, $site, $values) {
            $id = Id::generate();
            $now = now('UTC');
            $values = ['site_id' => $site['id'], 'code' => $this->codes->warehouse($site['code'])] + $values;
            DB::table('warehouses')->insert($values + [
                'id' => $id, 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
            ]);

            $this->audit->record($actorId, 'inventory.warehouse.created', 'warehouses', $id, $site['id'], null, $values);
            $this->outbox->record('inventory.warehouse.created', 'warehouses', $id, 1, $values + ['is_active' => true], $site['id']);

            return $id;
        });
    }

    public function update(string $actorId, string $warehouseId, WarehouseData $data): void
    {
        $values = $this->validated($actorId, $data);

        Transaction::run(function () use ($actorId, $warehouseId, $values) {
            $current = DB::table('warehouses')->where('id', $warehouseId)->whereNull('deleted_at')
                ->lockForUpdate()->first(['site_id', 'name', 'type', 'version']);
            if ($current === null) {
                throw new BusinessRuleViolation('Emplacement inconnu.');
            }
            $version = (int) $current->version + 1;
            DB::table('warehouses')->where('id', $warehouseId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);

            $siteId = (string) $current->site_id;
            $this->audit->record($actorId, 'inventory.warehouse.updated', 'warehouses', $warehouseId, $siteId,
                ['name' => $current->name, 'type' => $current->type], $values);
            $this->outbox->record('inventory.warehouse.updated', 'warehouses', $warehouseId, $version, $values, $siteId);
        });
    }

    /** @return array{name: string, type: string} */
    private function validated(string $actorId, WarehouseData $data): array
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La gestion des emplacements se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::SITE_MANAGE);

        $name = trim($data->name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le libellé est obligatoire (255 caractères au plus).');
        }
        $type = WarehouseType::tryFrom($data->type) ?? throw new BusinessRuleViolation("Type d’emplacement inconnu : {$data->type}");

        return ['name' => $name, 'type' => $type->value];
    }
}
