<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\RequestStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/**
 * Lieux de stock d'un site, créés par le système : personne ne les saisit ni ne les renomme.
 * - trois emplacements, avec les mêmes noms sur chaque site ;
 * - le magasin général, sur le site principal seulement ;
 * - un atelier par ligne de production cochée ; une ligne décochée désactive son atelier, s'il est vide.
 * Appelée par SaveSite (Identity) dans sa transaction, droit déjà vérifié. Rien n'est supprimé.
 */
final class ArrangeSite
{
    public function __construct(
        private readonly CodeGenerator $codes,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @param list<string> $lines bakery, pastry, dairy */
    public function handle(?string $actorId, string $siteId, string $siteCode, bool $main, bool $stocked, array $lines): void
    {
        // Les verrous et l'atomicité viennent de la transaction de l'appelant : hors transaction, rien ne s'écrit.
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ArrangeSite s’appelle dans la transaction de SaveSite.');
        }
        $wanted = $main ? [WarehouseType::CentralStore] : [];
        if ($main || $stocked || $lines !== []) {
            array_push($wanted, ...array_map(fn (StockLocation $l) => WarehouseType::from($l->value), StockLocation::cases()));
        }
        $workshops = array_filter(WarehouseType::cases(), fn (WarehouseType $t) => $t->line() !== null);
        array_push($wanted, ...array_values(array_filter($workshops, fn (WarehouseType $t) => in_array($t->line(), $lines, true))));

        $existing = DB::table('warehouses')->where('site_id', $siteId)->whereNull('deleted_at')->lockForUpdate()
            ->get(['id', 'type', 'is_active', 'version'])->keyBy('type');
        foreach ($wanted as $type) {
            $row = $existing->get($type->value);
            if ($row === null) {
                $this->create($actorId, $siteId, $siteCode, $type);
            } elseif (! $row->is_active) {
                $this->activate($actorId, $siteId, $row, true);
            }
        }
        foreach ($workshops as $type) {
            $row = $existing->get($type->value);
            if ($row !== null && $row->is_active && ! in_array($type, $wanted, true)) {
                $this->ensureUnused($row, $type);
                $this->activate($actorId, $siteId, $row, false);
            }
        }
    }

    private function create(?string $actorId, string $siteId, string $siteCode, WarehouseType $type): void
    {
        if ($type === WarehouseType::CentralStore && DB::table('warehouses')->where('type', $type->value)->whereNull('deleted_at')->exists()) {
            throw new BusinessRuleViolation('Le magasin général existe déjà sur un autre site : il est unique.');
        }
        $id = Id::generate();
        $now = now('UTC');
        $values = ['site_id' => $siteId, 'code' => $this->codes->warehouse($siteCode), 'name' => $type->label(), 'type' => $type->value];
        DB::table('warehouses')->insert($values + [
            'id' => $id, 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
        ]);
        $this->audit->record($actorId, 'inventory.warehouse.created', 'warehouses', $id, $siteId, null, $values);
        $this->outbox->record('inventory.warehouse.created', 'warehouses', $id, 1, $values + ['is_active' => true], $siteId);
    }

    private function activate(?string $actorId, string $siteId, stdClass $row, bool $active): void
    {
        $id = (string) $row->id;
        $version = (int) $row->version + 1;
        DB::table('warehouses')->where('id', $id)->update(['is_active' => $active, 'version' => $version, 'updated_at' => now('UTC')]);
        $action = $active ? 'inventory.warehouse.reactivated' : 'inventory.warehouse.deactivated';
        $this->audit->record($actorId, $action, 'warehouses', $id, $siteId, ['is_active' => ! $active], ['is_active' => $active]);
        $this->outbox->record($action, 'warehouses', $id, $version, ['is_active' => $active], $siteId);
    }

    private function ensureUnused(stdClass $row, WarehouseType $type): void
    {
        if (DB::table('stock_levels')->where('warehouse_id', $row->id)->where('quantity', '<>', 0)->exists()) {
            throw new BusinessRuleViolation("{$type->label()} : il reste des matières en stock. Vider l’atelier avant de décocher cette production.");
        }
        if (DB::table('workshop_issues')->where('workshop_id', $row->id)->where('status', IssueStatus::Issued->value)->exists()) {
            throw new BusinessRuleViolation("{$type->label()} : un bon de sortie attend sa confirmation. Le traiter avant de décocher cette production.");
        }
        if (DB::table('material_requests')->where('workshop_id', $row->id)->where('status', RequestStatus::Requested->value)->exists()) {
            throw new BusinessRuleViolation("{$type->label()} : une demande de matières attend son bon. L’annuler avant de décocher cette production.");
        }
    }
}
