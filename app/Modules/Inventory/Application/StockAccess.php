<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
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
        private readonly StockLots $lots,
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
        $withStores = $this->sitesWithStores($sites);

        return array_values(array_map(
            fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']],
            array_filter($sites, fn (array $s) => in_array($s['id'], $withStores, true)),
        ));
    }

    /**
     * Sites du tableau de bord DG : tous les sites actifs et visibles de type
     * Production ou Boutique, même sans magasin matières (has_stock = false).
     *
     * @return list<array{id: string, code: string, name: string, has_stock: bool}>
     */
    public function dashboardSites(string $userId): array
    {
        $sites = array_values(array_filter(
            $this->sites->all($this->visibleSiteIds($userId)),
            fn (array $s) => $s['is_active'] && in_array($s['type'], [SiteType::Production->value, SiteType::Shop->value], true),
        ));
        $withStores = $this->sitesWithStores($sites);

        return array_map(
            fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'has_stock' => in_array($s['id'], $withStores, true)],
            $sites,
        );
    }

    /**
     * Identifiants des sites ayant un magasin matières (central ou de site).
     *
     * @param  list<array{id: string}>  $sites
     * @return list<string>
     */
    private function sitesWithStores(array $sites): array
    {
        if ($sites === []) {
            return [];
        }

        return array_values(DB::table('warehouses')->whereIn('site_id', array_map(fn (array $s) => $s['id'], $sites))
            ->whereIn('type', ['central_store', 'raw_materials'])->whereNull('deleted_at')
            ->pluck('site_id')->map(fn ($id) => (string) $id)->unique()->all());
    }

    /**
     * Données du formulaire « Nouveau mouvement », ou null si l'utilisateur ne peut rien saisir.
     *
     * @return array{types: list<array{value: string, label: string}>, warehouses: list<array<string, string>>, products: list<array<string, mixed>>, lots: array<string, mixed>}|null
     */
    public function movementForm(string $userId): ?array
    {
        $types = [];
        foreach (self::MANUAL_TYPES as $type) {
            if ($this->authorizer->allows($userId, $type->permission())) {
                $types[] = ['value' => $type->value, 'label' => $type->label()];
                if ($type === MovementType::Out) {
                    $types[] = ['value' => 'scrap', 'label' => 'Rebut'];   // sortie avec motif, seule possible pour un lot périmé
                }
            }
        }
        if ($types === []) {
            return null;
        }

        $warehouses = $this->warehouses($userId);

        return [
            'types' => $types, 'warehouses' => $warehouses, 'products' => $this->productOptions($userId),
            'lots' => $this->authorizer->allows($userId, Permissions::MOVEMENT_OUT) ? $this->lots->available(array_column($warehouses, 'id')) : [],
        ];
    }

    /**
     * Emplacements actifs des sites visibles, par code (le code commence par celui du site).
     *
     * @return list<array{id: string, code: string, name: string, site_id: string}>
     */
    public function warehouses(string $userId): array
    {
        $sites = array_filter($this->sites->all($this->visibleSiteIds($userId)), fn (array $s) => $s['is_active']);

        return array_values(DB::table('warehouses')->whereIn('site_id', array_column($sites, 'id'))
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'site_id', 'code', 'name'])
            ->map(fn (object $w) => ['id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id])->all());
    }

    /** Produits finis et livraisons ; sinon (achats), matières premières seulement. */
    public function seesFinished(string $userId): bool
    {
        return $this->authorizer->allows($userId, Permissions::STOCK_VIEW_FINISHED);
    }

    /** @return list<array<string, mixed>> matières premières puis produits finis actifs (selon le droit), avec leurs unités */
    public function productOptions(string $userId): array
    {
        return array_map(fn (ProductStockInfo $p) => [
            'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'type' => $p->type,
            'stock_unit_short' => $p->stockUnitShort, 'stock_unit_plural' => $p->stockUnitPlural,
            'purchase_unit_label' => $p->purchaseUnitLabel, 'purchase_factor' => $p->purchaseFactor,
        ], [...$this->products->rawMaterials(), ...($this->seesFinished($userId) ? $this->products->finishedProducts() : [])]);
    }

    /**
     * Formulaire « Nouveau bon » : départ au magasin central (site de production).
     *
     * @return array{sites: list<array{id: string, code: string, name: string}>, from: list<array<string, string>>, to: list<array<string, string>>, products: list<array<string, mixed>>}
     */
    public function deliveryForm(string $userId): array
    {
        $sites = array_values(array_filter($this->sites->all($this->visibleSiteIds($userId)), fn (array $s) => $s['is_active']));
        $production = array_column(array_filter($sites, fn (array $s) => $s['type'] === SiteType::Production->value), 'id');
        $warehouses = $this->warehouses($userId);
        $withWarehouses = array_column($warehouses, 'site_id');

        return [
            'sites' => array_values(array_map(fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']],
                array_filter($sites, fn (array $s) => in_array($s['id'], $withWarehouses, true)))),
            'from' => array_values(array_filter($warehouses, fn (array $w) => in_array($w['site_id'], $production, true))),
            'to' => $warehouses,
            'products' => $this->productOptions($userId),
        ];
    }
}
