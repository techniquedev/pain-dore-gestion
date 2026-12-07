<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Évolution mensuelle du stock d'un produit, calculée depuis le journal
 * stock_movements : stock début, entrées, sorties, stock fin. Mois de Porto-Novo.
 * Les valeurs en FCFA sont au coût actuel du produit ; le contrôleur les retire
 * pour qui n'est pas de la direction (MoneyGuard).
 */
final class StockEvolution
{
    public const MONTHS = 12;

    public function __construct(private readonly ProductLookup $products) {}

    /**
     * @param  list<string>|null  $siteIds  sites à inclure, null = tous
     * @return list<array{month: string, opening: string, entries: string, exits: string, closing: string, values: array<string, int>|null}>
     */
    public function build(?array $siteIds, string $productId, ?string $warehouseId = null): array
    {
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
        $current = CarbonImmutable::now($tz)->startOfMonth();
        $first = DB::table('stock_movements')->where($this->scope($siteIds, $productId, $warehouseId))->min('occurred_at');
        if ($first === null) {
            return [];
        }
        $firstMonth = CarbonImmutable::parse((string) $first, 'UTC')->setTimezone($tz)->startOfMonth();
        $start = $current->subMonths(self::MONTHS - 1)->max($firstMonth);

        $stock = Decimal::normalize((string) (DB::table('stock_movements')->where($this->scope($siteIds, $productId, $warehouseId))
            ->where('occurred_at', '<', $start->utc()->format('Y-m-d H:i:s.u'))->sum('quantity')));
        $rows = DB::table('stock_movements')->where($this->scope($siteIds, $productId, $warehouseId))
            ->where('occurred_at', '>=', $start->utc()->format('Y-m-d H:i:s.u'))
            ->selectRaw("to_char(occurred_at AT TIME ZONE 'UTC' AT TIME ZONE ?, 'YYYY-MM') AS month,
                COALESCE(SUM(quantity) FILTER (WHERE quantity > 0), 0) AS entries,
                COALESCE(-SUM(quantity) FILTER (WHERE quantity < 0), 0) AS exits", [$tz])
            ->groupByRaw('1')->get()->keyBy('month');
        $cost = $this->products->unitCosts([$productId])[$productId] ?? null;

        $result = [];
        for ($month = $start; $month->lessThanOrEqualTo($current); $month = $month->addMonth()) {
            $row = $rows->get($month->format('Y-m'));
            $opening = $stock;
            $entries = (string) ($row->entries ?? '0');
            $exits = (string) ($row->exits ?? '0');
            $stock = Decimal::sub(Decimal::add($opening, $entries), $exits);
            $quantities = ['opening' => $opening, 'entries' => $entries, 'exits' => $exits, 'closing' => $stock];
            $result[] = ['month' => $month->format('Y-m')]
                + array_map(fn (string $q) => Decimal::trim(Decimal::round($q, 3)), $quantities)
                + ['values' => $cost === null ? null : array_map(fn (string $q) => Decimal::toInt(Decimal::mul($q, $cost)), $quantities)];
        }

        return $result;
    }

    /**
     * @param  list<string>|null  $siteIds
     * @return Closure(Builder): void
     */
    private function scope(?array $siteIds, string $productId, ?string $warehouseId): Closure
    {
        return function (Builder $q) use ($siteIds, $productId, $warehouseId) {
            $q->where('product_id', $productId);
            if ($siteIds !== null) {
                $q->whereIn('site_id', $siteIds);
            }
            if ($warehouseId !== null) {
                $q->where('warehouse_id', $warehouseId);
            }
        };
    }
}
