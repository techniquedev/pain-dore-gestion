<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DatabaseProductLookup implements ProductLookup
{
    public function __construct(private readonly CatalogQueries $catalog) {}

    public function stockInfo(string $productId): ?ProductStockInfo
    {
        return $this->stockInfos([$productId])[$productId] ?? null;
    }

    public function stockInfos(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->load($this->query()->whereIn('p.id', $productIds));
    }

    public function rawMaterials(): array
    {
        return array_values($this->load($this->query()->where('p.type', 'raw')->where('p.is_active', true)));
    }

    public function finishedProducts(): array
    {
        return array_values($this->load($this->query()->where('p.type', 'finished')->where('p.is_active', true)));
    }

    public function unitCosts(array $productIds): array
    {
        $infos = $this->stockInfos($productIds);
        $recipes = [];
        if (array_filter($infos, fn (ProductStockInfo $i) => $i->type === 'finished') !== []) {
            $recipes = array_column($this->catalog->finishedProducts(), 'cost', 'id');
        }
        $costs = [];
        foreach ($infos as $id => $info) {
            if ($info->type === 'finished' && isset($recipes[$id])) {
                $costs[$id] = Decimal::normalize((string) $recipes[$id]);
            } elseif ($info->type === 'raw' && $info->referenceCost !== null) {
                $costs[$id] = Decimal::div($info->referenceCost, $info->purchaseFactor ?? '1');
            }
        }

        return $costs;
    }

    public function rawMaterialIds(): array
    {
        return array_values(DB::table('products')->where('type', 'raw')->pluck('id')->map(fn ($id) => (string) $id)->all());
    }

    public function unitCostsAt(string $productId, array $instants): array
    {
        $info = $this->stockInfo($productId);
        if ($info === null) {
            return [];
        }
        $result = [];
        foreach ($instants as $key => $instant) {
            $at = CarbonImmutable::instance($instant)->utc()->format('Y-m-d H:i:s.u');
            /** @var array<string, int> $costs */
            $costs = DB::table('product_costs')->where('valid_from', '<', $at)
                ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $at))
                ->pluck('amount', 'product_id')->map(fn ($amount) => (int) $amount)->all();
            if ($info->type === 'finished') {
                $cost = $this->catalog->costWith($productId, $costs);
                if ($cost !== null) {
                    $result[$key] = Decimal::normalize((string) $cost);
                }
            } elseif (isset($costs[$productId])) {
                $result[$key] = Decimal::div($costs[$productId], $info->purchaseFactor ?? '1');
            }
        }

        return $result;
    }

    public function recipeNeeds(array $pieces): ?array
    {
        return $this->catalog->recipeNeeds($pieces);
    }

    private function query(): Builder
    {
        return DB::table('products as p')
            ->join('units as u', 'u.id', '=', 'p.stock_unit_id')
            ->leftJoin('units as pu', 'pu.id', '=', 'p.purchase_unit_id')
            ->leftJoin('product_categories as cat', 'cat.id', '=', 'p.category_id')
            ->leftJoin('product_costs as c', fn ($j) => $j->on('c.product_id', '=', 'p.id')->whereNull('c.valid_to'))
            ->whereNull('p.deleted_at')
            ->orderBy('p.sku');
    }

    /** @return array<string, ProductStockInfo> */
    private function load(Builder $query): array
    {
        $rows = $query->get([
            'p.id', 'p.sku', 'p.name', 'p.type', 'p.is_active', 'p.allow_negative_stock', 'p.alert_threshold', 'p.is_perishable',
            'p.category_id', 'cat.name as category', 'cat.production_line', 'p.format', 'p.unit_weight_grams', 'p.shelf_life_days', 'p.is_flour', 'p.locations', 'p.main_location',
            'u.code as unit_code', 'u.short_label as unit_short', 'u.short_plural as unit_plural', 'u.factor_to_base as unit_factor',
            'pu.label as purchase_label', 'pu.short_label as purchase_short', 'pu.short_plural as purchase_plural', 'pu.factor_to_base as purchase_factor',
            'c.amount as reference_cost',
        ]);

        $result = [];
        foreach ($rows as $row) {
            $id = (string) $row->id;
            $result[$id] = new ProductStockInfo(
                id: $id,
                name: (string) $row->name,
                type: (string) $row->type,
                isActive: (bool) $row->is_active,
                allowNegativeStock: (bool) $row->allow_negative_stock,
                alertThreshold: (string) $row->alert_threshold,
                stockUnitCode: (string) $row->unit_code,
                sku: (string) $row->sku,
                stockUnitShort: (string) ($row->unit_short ?? $row->unit_code),
                stockUnitPlural: (string) ($row->unit_plural ?? $row->unit_short ?? $row->unit_code),
                purchaseUnitLabel: $row->purchase_label === null ? null : (string) $row->purchase_label,
                purchaseUnitShort: $row->purchase_short === null ? null : (string) $row->purchase_short,
                purchaseUnitPlural: $row->purchase_plural === null ? null : (string) $row->purchase_plural,
                purchaseFactor: $row->purchase_factor === null ? null
                    : Decimal::trim(Decimal::div((string) $row->purchase_factor, (string) $row->unit_factor)),
                referenceCost: $row->reference_cost === null ? null : (int) $row->reference_cost,
                isPerishable: (bool) $row->is_perishable,
                categoryId: $row->category_id === null ? null : (string) $row->category_id,
                category: $row->category === null ? null : (string) $row->category,
                productionLine: $row->type !== 'finished' || $row->production_line === null ? null : (string) $row->production_line,
                format: $row->format === null ? null : (string) $row->format,
                unitWeightGrams: $row->unit_weight_grams === null ? null : (string) $row->unit_weight_grams,
                shelfLifeDays: $row->shelf_life_days === null ? null : (int) $row->shelf_life_days,
                isFlour: (bool) $row->is_flour,
                locations: json_decode((string) $row->locations, true, 4, JSON_THROW_ON_ERROR),
                mainLocation: (string) $row->main_location,
            );
        }

        return $result;
    }
}
