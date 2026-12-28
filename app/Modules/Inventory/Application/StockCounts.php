<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Domain\StockLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lectures de l'inventaire : lieux et articles à compter, inventaires récents. Aucun montant.
 * Le comptage est à l'aveugle : le stock théorique et les écarts ne vont qu'à qui valide.
 */
final class StockCounts
{
    private const RECENT = 20;

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
    ) {}

    public function canOpen(string $userId): bool
    {
        return $this->siteIds($userId, Permissions::COUNT_MANAGE) !== [] || $this->siteIds($userId, Permissions::MOVEMENT_ADJUST) !== [];
    }

    /** @return array<string, mixed> lieux que la personne peut compter et tous les articles actifs */
    public function form(string $userId): array
    {
        $types = [WarehouseType::CentralStore->value, ...StockLocation::values()];
        $warehouses = DB::table('warehouses')->whereIn('site_id', $this->siteIds($userId, Permissions::COUNT_MANAGE))
            ->whereIn('type', $types)->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'code', 'name', 'type']);

        return [
            'warehouses' => array_values($warehouses->map(fn (stdClass $w) => [
                'id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'type' => (string) $w->type,
            ])->all()),
            'products' => array_map(fn (ProductStockInfo $p) => [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->title(), 'type' => $p->type,
                'unit' => $p->stockUnitShort, 'locations' => $p->locations,
            ], [...$this->products->finishedProducts(), ...$this->products->rawMaterials()]),
        ];
    }

    /** @return list<array<string, mixed>> les inventaires à valider d'abord, puis les plus récents */
    public function recent(string $userId): array
    {
        $deciding = $this->siteIds($userId, Permissions::MOVEMENT_ADJUST);
        $counts = DB::table('stock_counts as c')->join('warehouses as w', 'w.id', '=', 'c.warehouse_id')
            ->whereIn('c.site_id', [...$deciding, ...$this->siteIds($userId, Permissions::COUNT_MANAGE)])
            ->orderByRaw("CASE WHEN c.status = 'open' THEN 0 ELSE 1 END")->orderByDesc('c.started_at')->limit(self::RECENT)
            ->get(['c.*', 'w.code as warehouse_code', 'w.name as warehouse_name']);
        $lines = DB::table('stock_count_lines')->whereIn('stock_count_id', $counts->pluck('id')->all())->get()->groupBy('stock_count_id');
        $infos = $this->products->stockInfos(array_values($lines->flatten(1)->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($counts->map(fn (stdClass $c) => (string) $c->created_by)->unique()->all()));

        return array_values($counts->map(function (stdClass $c) use ($userId, $deciding, $lines, $infos, $names) {
            $decides = in_array((string) $c->site_id, $deciding, true);

            return [
                'id' => (string) $c->id,
                'at' => CarbonImmutable::parse((string) $c->started_at, 'UTC')->toIso8601ZuluString(),
                'warehouse' => "{$c->warehouse_code} · {$c->warehouse_name}",
                'status' => (string) $c->status,
                'author' => $names[(string) $c->created_by] ?? null,
                'can_validate' => $decides && $c->status === 'open',
                'can_cancel' => $c->status === 'open' && ($decides || (string) $c->created_by === $userId),
                'lines' => array_values(($lines[$c->id] ?? collect())->map(function (stdClass $l) use ($decides, $infos) {
                    $info = $infos[(string) $l->product_id] ?? null;
                    $line = [
                        'product' => $info?->title() ?? 'Produit inconnu',
                        'unit' => $info->stockUnitShort ?? '',
                        'counted' => Decimal::trim((string) $l->counted_quantity),
                    ];

                    return $decides ? $line + [
                        'expected' => Decimal::trim((string) $l->expected_quantity),
                        'gap' => Decimal::trim(Quantity::of((string) $l->counted_quantity, 'stock')->subtract(Quantity::of((string) $l->expected_quantity, 'stock'))->toDecimal()),
                    ] : $line;
                })->sortBy('product')->all()),
            ];
        })->all());
    }

    /** @return list<string> */
    private function siteIds(string $userId, string $permission): array
    {
        return array_values(array_column(array_filter($this->sites->all(),
            fn (array $s) => $s['is_active'] && $this->authorizer->allows($userId, $permission, $s['id'])), 'id'));
    }
}
