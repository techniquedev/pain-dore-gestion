<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Lecture du stock des matières premières (écran Magasin & stocks, accueil des
 * magasiniers, tableau de bord DG). Aucune écriture.
 *
 * - Magasin central : emplacements de type central_store (MAG-MP), affichés en
 *   unités d'achat ; minimum = minimum global de la matière.
 * - Magasins de site : emplacements de type raw_materials (MAG-S1…), stock en
 *   unité de stock ; minimum = surcharge du site, sinon minimum global.
 * - Valeur = stock ÷ facteur d'achat × coût de référence (FCFA par unité d'achat),
 *   en attendant le prix moyen pondéré des achats (S6).
 * Noms et unités des matières via ProductLookup (pas de jointure sur le Catalogue).
 */
final class StockOverview
{
    public const OK = 'ok';

    public const BELOW = 'below';

    public const OUT = 'out';

    public function __construct(
        private readonly ProductLookup $products,
        private readonly Sites $sites,
    ) {}

    /**
     * @param  list<string>|null  $siteIds  sites à inclure, null = tous les sites actifs
     * @return array<string, mixed>
     */
    public function build(?array $siteIds): array
    {
        $sites = array_values(array_filter($this->sites->all($siteIds), fn (array $s) => $s['is_active']));
        $siteById = array_column($sites, null, 'id');
        $materials = $this->products->rawMaterials();

        $warehouses = $sites === [] ? collect() : DB::table('warehouses')
            ->whereIn('site_id', array_map(fn (array $s) => Id::toBytes($s['id']), $sites))
            ->whereIn('type', [WarehouseType::CentralStore->value, WarehouseType::RawMaterials->value])
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')
            ->get(['id', 'site_id', 'code', 'name', 'type']);

        $levels = [];
        if ($warehouses->isNotEmpty()) {
            foreach (DB::table('stock_levels')->whereIn('warehouse_id', $warehouses->pluck('id')->all())->get(['warehouse_id', 'product_id', 'quantity']) as $l) {
                $levels[(string) Id::fromBytes($l->warehouse_id)][(string) Id::fromBytes($l->product_id)] = (string) $l->quantity;
            }
        }
        $overrides = $this->overrides(array_keys($siteById));

        $value = '0';
        $below = [];

        // Magasin central
        $central = [];
        foreach ($warehouses->where('type', WarehouseType::CentralStore->value) as $w) {
            $wid = (string) Id::fromBytes($w->id);
            $rows = [];
            foreach ($materials as $m) {
                $stock = $levels[$wid][$m->id] ?? null;
                $row = $this->cell($m, $stock ?? '0', Decimal::normalize($m->alertThreshold));
                $value = Decimal::add($value, (string) $row['value']);
                // Pas d'alerte pour une matière jamais stockée dans cet emplacement.
                if ($stock !== null && $row['state'] !== self::OK) {
                    $below[] = $this->alert($m, (string) $w->code, 'central', $row);
                }
                $rows[] = $this->identity($m) + $row;
            }
            $central[] = [
                'id' => $wid, 'code' => (string) $w->code, 'name' => (string) $w->name,
                'site_code' => $siteById[(string) Id::fromBytes($w->site_id)]['code'] ?? '', 'rows' => $rows,
            ];
        }

        // Magasins de site : somme des emplacements raw_materials de chaque site.
        $siteStocks = [];
        foreach ($warehouses->where('type', WarehouseType::RawMaterials->value) as $w) {
            $sid = (string) Id::fromBytes($w->site_id);
            $siteStocks[$sid] ??= [];
            foreach ($levels[(string) Id::fromBytes($w->id)] ?? [] as $productId => $qty) {
                $siteStocks[$sid][$productId] = Decimal::add($siteStocks[$sid][$productId] ?? '0', $qty);
            }
        }
        $siteColumns = array_values(array_filter($sites, fn (array $s) => isset($siteStocks[$s['id']])));

        $siteRows = [];
        foreach ($materials as $m) {
            $cells = [];
            $tracked = false;
            foreach ($siteColumns as $s) {
                $override = $overrides[$s['id']][$m->id] ?? null;
                $minimum = $override ?? Decimal::normalize($m->alertThreshold);
                $stock = $siteStocks[$s['id']][$m->id] ?? null;
                $tracked = $tracked || $stock !== null;
                $cell = $this->cell($m, $stock ?? '0', $minimum) + ['overridden' => $override !== null];
                $value = Decimal::add($value, (string) $cell['value']);
                if ($stock !== null && $cell['state'] !== self::OK) {
                    $below[] = $this->alert($m, $s['code'], 'site', $cell);
                }
                $cells[$s['id']] = $cell;
            }
            if ($tracked) {
                $siteRows[] = $this->identity($m) + ['cells' => $cells];
            }
        }

        return [
            'central' => $central,
            'sites' => array_map(fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']], $siteColumns),
            'site_rows' => $siteRows,
            'value' => Decimal::toInt($value),
            'below' => $below,
            'below_count' => count(array_unique(array_column($below, 'product_id'))),
        ];
    }

    /** @return array<string, mixed> identité et unités d'une matière */
    private function identity(ProductStockInfo $m): array
    {
        return [
            'product_id' => $m->id, 'sku' => $m->sku, 'name' => $m->name,
            'stock_unit' => $m->stockUnitCode, 'stock_unit_short' => $m->stockUnitShort, 'stock_unit_plural' => $m->stockUnitPlural,
            'purchase_unit_label' => $m->purchaseUnitLabel, 'purchase_unit_short' => $m->purchaseUnitShort,
            'purchase_unit_plural' => $m->purchaseUnitPlural, 'purchase_factor' => $m->purchaseFactor,
            'reference_cost' => $m->referenceCost,
        ];
    }

    /** @return array{stock: string, stock_purchase: string|null, minimum: string, minimum_purchase: string|null, value: int, state: string} */
    private function cell(ProductStockInfo $m, string $stock, string $minimum): array
    {
        $state = Decimal::compare($stock, '0') <= 0 ? self::OUT : (Decimal::compare($stock, $minimum) < 0 ? self::BELOW : self::OK);
        $purchaseUnits = Decimal::div($stock, $m->purchaseFactor ?? '1');

        return [
            'stock' => Decimal::trim(Decimal::round($stock, 3)),
            'stock_purchase' => $this->inPurchase($stock, $m),
            'minimum' => Decimal::trim(Decimal::round($minimum, 3)),
            'minimum_purchase' => $this->inPurchase($minimum, $m),
            'value' => $m->referenceCost === null ? 0 : Decimal::toInt(Decimal::mul($purchaseUnits, $m->referenceCost)),
            'state' => $state,
        ];
    }

    private function inPurchase(string $quantity, ProductStockInfo $m): ?string
    {
        return $m->purchaseFactor === null ? null : Decimal::trim(Decimal::round(Decimal::div($quantity, $m->purchaseFactor), 2));
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function alert(ProductStockInfo $m, string $location, string $scope, array $cell): array
    {
        return $this->identity($m) + ['location' => $location, 'scope' => $scope] + $cell;
    }

    /**
     * @param  list<string>  $siteIds
     * @return array<string, array<string, string>> site => produit => minimum surchargé
     */
    private function overrides(array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }
        $result = [];
        foreach (DB::table('stock_minimums')->whereIn('site_id', array_map(fn (string $id) => Id::toBytes($id), $siteIds))
            ->whereNotNull('quantity')->get(['site_id', 'product_id', 'quantity']) as $row) {
            $result[(string) Id::fromBytes($row->site_id)][(string) Id::fromBytes($row->product_id)] = (string) $row->quantity;
        }

        return $result;
    }
}
