<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Ce qu'un utilisateur voit et peut faire sur les stocks : la Direction (vue tous
 * sites) voit tout, les autres rôles seulement leurs sites d'affectation.
 */
final class StockAccess
{
    /** Types proposés dans « Nouveau mouvement » (semaine 2). */
    private const MANUAL_TYPES = [MovementType::In, MovementType::Out, MovementType::Adjustment];

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
    ) {}

    /** @return list<string>|null null = tous les sites */
    public function visibleSiteIds(string $userId): ?array
    {
        if ($this->authorizer->allows($userId, Permissions::ALL_SITES) || $this->authorizer->allows($userId, Permissions::STOCK_VIEW_ALL_SITES)) {
            return null;
        }

        return $this->sites->idsAssignedTo($userId);
    }

    /**
     * Sites proposés dans le filtre (actifs, visibles, avec un magasin matières).
     *
     * @return list<array{id: string, code: string, name: string}>
     */
    public function filterSites(string $userId): array
    {
        $sites = array_values(array_filter($this->sites->all($this->visibleSiteIds($userId)), fn (array $s) => $s['is_active']));
        if ($sites === []) {
            return [];
        }
        $withStores = DB::table('warehouses')->whereIn('site_id', array_map(fn (array $s) => Id::toBytes($s['id']), $sites))
            ->whereIn('type', ['central_store', 'raw_materials'])->whereNull('deleted_at')
            ->pluck('site_id')->map(fn ($id) => (string) Id::fromBytes((string) $id))->unique()->all();

        return array_values(array_map(
            fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']],
            array_filter($sites, fn (array $s) => in_array($s['id'], $withStores, true)),
        ));
    }

    /**
     * Données du formulaire « Nouveau mouvement », ou null si l'utilisateur ne peut rien saisir.
     *
     * @return array{types: list<array{value: string, label: string}>, warehouses: list<array<string, string>>, materials: list<array<string, mixed>>}|null
     */
    public function movementForm(string $userId): ?array
    {
        $types = [];
        foreach (self::MANUAL_TYPES as $type) {
            if ($this->authorizer->allows($userId, $type->permission())) {
                $types[] = ['value' => $type->value, 'label' => $type->label()];
            }
        }
        if ($types === []) {
            return null;
        }

        $sites = array_column(array_filter($this->sites->all($this->visibleSiteIds($userId)), fn (array $s) => $s['is_active']), null, 'id');
        $warehouses = DB::table('warehouses')
            ->whereIn('site_id', array_map(fn (string $id) => Id::toBytes($id), array_keys($sites)))
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'site_id', 'code', 'name']);

        return [
            'types' => $types,
            'warehouses' => array_values($warehouses->map(function (object $w) use ($sites) {
                $site = $sites[(string) Id::fromBytes($w->site_id)];

                return ['id' => (string) Id::fromBytes($w->id), 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_code' => $site['code']];
            })->sortBy(fn (array $w) => $w['site_code'].' '.$w['code'])->values()->all()),
            'materials' => array_map(fn ($m) => [
                'id' => $m->id, 'sku' => $m->sku, 'name' => $m->name,
                'stock_unit_short' => $m->stockUnitShort, 'stock_unit_plural' => $m->stockUnitPlural,
                'purchase_unit_label' => $m->purchaseUnitLabel, 'purchase_factor' => $m->purchaseFactor,
            ], $this->products->rawMaterials()),
        ];
    }
}
