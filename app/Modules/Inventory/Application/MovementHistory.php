<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Journal des mouvements de stock, avec le solde après chaque mouvement.
 * Les dates des filtres sont des jours de Porto-Novo, converties en UTC.
 */
final class MovementHistory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ProductLookup $products,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
    ) {}

    /**
     * @param  list<string>|null  $siteIds  sites visibles, null = tous
     * @param  array{site?: string|null, warehouse?: string|null, product?: string|null, type?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{rows: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function search(?array $siteIds, array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $query = DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id');
        if ($siteIds !== null) {
            $query->whereIn('m.site_id', array_map(fn (string $id) => Id::toBytes($id), $siteIds === [] ? [Id::generate()] : $siteIds));
        }
        if (! empty($filters['site'])) {
            $query->where('m.site_id', Id::toBytes($filters['site']));
        }
        if (! empty($filters['warehouse'])) {
            $query->where('m.warehouse_id', Id::toBytes($filters['warehouse']));
        }
        if (! empty($filters['product'])) {
            $query->where('m.product_id', Id::toBytes($filters['product']));
        }
        if (! empty($filters['type'])) {
            $query->where('m.type', $filters['type']);
        }
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
        if (! empty($filters['from'])) {
            $query->where('m.occurred_at', '>=', CarbonImmutable::parse($filters['from'], $tz)->startOfDay()->utc()->format('Y-m-d H:i:s.u'));
        }
        if (! empty($filters['to'])) {
            $query->where('m.occurred_at', '<', CarbonImmutable::parse($filters['to'], $tz)->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s.u'));
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $rows = $query->orderByDesc('m.occurred_at')->orderByDesc('m.id')->forPage($page, $perPage)
            ->get(['m.id', 'm.site_id', 'm.product_id', 'm.type', 'm.quantity', 'm.balance_after', 'm.reason', 'm.occurred_at', 'm.created_by', 'w.code as warehouse_code', 'w.name as warehouse_name']);

        $products = $this->products->stockInfos(array_values(array_unique($rows->map(fn ($r) => (string) Id::fromBytes($r->product_id))->all())));
        $authors = $this->accounts->names(array_values(array_unique($rows->pluck('created_by')->filter()->map(fn ($id) => (string) Id::fromBytes((string) $id))->all())));
        $sites = array_column($this->sites->all(), 'code', 'id');

        return [
            'rows' => array_values($rows->map(function (object $r) use ($products, $authors, $sites) {
                $productId = (string) Id::fromBytes($r->product_id);
                $product = $products[$productId] ?? null;
                $type = MovementType::tryFrom((string) $r->type);

                return [
                    'id' => (string) Id::fromBytes($r->id),
                    'occurred_at' => CarbonImmutable::parse((string) $r->occurred_at, 'UTC')->toIso8601ZuluString(),
                    'site_code' => $sites[(string) Id::fromBytes($r->site_id)] ?? '',
                    'warehouse' => (string) $r->warehouse_code,
                    'warehouse_name' => (string) $r->warehouse_name,
                    'sku' => $product->sku ?? '',
                    'product' => $product->name ?? 'Produit inconnu',
                    'unit_short' => $product->stockUnitShort ?? '',
                    'unit_plural' => $product->stockUnitPlural ?? '',
                    'type' => (string) $r->type,
                    'type_label' => $type?->label() ?? (string) $r->type,
                    'quantity' => Decimal::trim((string) $r->quantity),
                    // Équivalent en unité d'achat (« -2 » sacs pour -100 kg), null sans unité d'achat.
                    'quantity_purchase' => $product?->purchaseFactor === null || $product->purchaseUnitShort === null
                        ? null
                        : Decimal::trim(Decimal::round(Decimal::div((string) $r->quantity, $product->purchaseFactor), 2)),
                    'purchase_unit_short' => $product?->purchaseUnitShort,
                    'purchase_unit_plural' => $product?->purchaseUnitPlural,
                    'balance_after' => Decimal::trim((string) $r->balance_after),
                    'reason' => $r->reason === null ? null : (string) $r->reason,
                    'author' => $r->created_by === null ? null : ($authors[(string) Id::fromBytes((string) $r->created_by)] ?? null),
                ];
            })->all()),
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
        ];
    }
}
