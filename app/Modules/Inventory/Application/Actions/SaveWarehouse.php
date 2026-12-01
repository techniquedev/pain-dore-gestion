<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\WarehouseData;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Création et modification d'un emplacement de stockage (entrepôt).
 * Référentiel : uniquement sur le central, permission identity.site.manage.
 * Un emplacement qui a des mouvements ne change jamais de site (son journal
 * appartient au site d'origine). Jamais de suppression : voir ChangeWarehouseStatus.
 */
final class SaveWarehouse
{
    public const CODE_PATTERN = '/^[A-Z0-9-]{2,20}$/';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
        private readonly Sites $sites,
    ) {}

    public function create(string $actorId, WarehouseData $data): string
    {
        $values = $this->validated($actorId, $data);

        return Transaction::run(function () use ($actorId, $values) {
            $this->ensureCodeFree($values['site_id'], $values['code'], null);
            $id = Id::generate();
            $now = now('UTC');
            try {
                DB::table('warehouses')->insert([
                    'id' => Id::toBytes($id), 'site_id' => Id::toBytes($values['site_id']), 'code' => $values['code'],
                    'name' => $values['name'], 'type' => $values['type'], 'is_active' => true, 'version' => 1,
                    'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation("Le code {$values['code']} existe déjà sur ce site.");
            }

            $this->audit->record($actorId, 'inventory.warehouse.created', 'warehouses', $id, $values['site_id'], null, $values);
            $this->outbox->record('inventory.warehouse.created', 'warehouses', $id, 1, $values + ['is_active' => true], $values['site_id']);

            return $id;
        });
    }

    public function update(string $actorId, string $warehouseId, WarehouseData $data): void
    {
        $values = $this->validated($actorId, $data);

        Transaction::run(function () use ($actorId, $warehouseId, $values) {
            $current = DB::table('warehouses')->where('id', Id::toBytes($warehouseId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['site_id', 'code', 'name', 'type', 'version']);
            if ($current === null) {
                throw new BusinessRuleViolation('Emplacement inconnu.');
            }
            $oldSite = (string) Id::fromBytes($current->site_id);
            if ($oldSite !== $values['site_id']
                && DB::table('stock_movements')->where('warehouse_id', Id::toBytes($warehouseId))->exists()) {
                throw new BusinessRuleViolation('Cet emplacement a des mouvements de stock : il ne peut pas changer de site.');
            }
            $this->ensureCodeFree($values['site_id'], $values['code'], $warehouseId);

            $version = (int) $current->version + 1;
            try {
                DB::table('warehouses')->where('id', Id::toBytes($warehouseId))->update([
                    'site_id' => Id::toBytes($values['site_id']), 'code' => $values['code'], 'name' => $values['name'],
                    'type' => $values['type'], 'version' => $version, 'updated_at' => now('UTC'),
                ]);
                // Les niveaux (tous à zéro, sans mouvement) suivent l'emplacement.
                DB::table('stock_levels')->where('warehouse_id', Id::toBytes($warehouseId))
                    ->update(['site_id' => Id::toBytes($values['site_id'])]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation("Le code {$values['code']} existe déjà sur ce site.");
            }

            $before = ['site_id' => $oldSite, 'code' => $current->code, 'name' => $current->name, 'type' => $current->type];
            $this->audit->record($actorId, 'inventory.warehouse.updated', 'warehouses', $warehouseId, $values['site_id'], $before, $values);
            $this->outbox->record('inventory.warehouse.updated', 'warehouses', $warehouseId, $version, $values, $values['site_id']);
        });
    }

    /** @return array{site_id: string, code: string, name: string, type: string} */
    private function validated(string $actorId, WarehouseData $data): array
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La gestion des emplacements se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::SITE_MANAGE);

        $code = mb_strtoupper(trim($data->code));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new BusinessRuleViolation('Code d’emplacement invalide : 2 à 20 caractères parmi A-Z, 0-9 et « - ».');
        }
        $name = trim($data->name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le libellé est obligatoire (255 caractères au plus).');
        }
        $type = WarehouseType::tryFrom($data->type) ?? throw new BusinessRuleViolation("Type d’emplacement inconnu : {$data->type}");
        $site = $this->sites->find($data->siteId);
        if ($site === null || ! $site['is_active']) {
            throw new BusinessRuleViolation('Site inconnu ou désactivé.');
        }

        return ['site_id' => $site['id'], 'code' => $code, 'name' => $name, 'type' => $type->value];
    }

    private function ensureCodeFree(string $siteId, string $code, ?string $exceptId): void
    {
        $query = DB::table('warehouses')->where('site_id', Id::toBytes($siteId))->where('code', $code);
        if ($exceptId !== null) {
            $query->where('id', '!=', Id::toBytes($exceptId));
        }
        if ($query->exists()) {
            throw new BusinessRuleViolation("Le code {$code} existe déjà sur ce site.");
        }
    }
}
