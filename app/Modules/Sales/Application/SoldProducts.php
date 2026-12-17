<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Sales\Domain\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * « Mes ventes » : une ligne par produit vendu, sur une période. Même visibilité et mêmes
 * montants (prix de la ligne) que les tickets. Les totaux par produit sont des quantités
 * seulement : le chiffre d'affaires reste dans SalesFigures.
 */
final class SoldProducts
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /**
     * Lignes du plus récent au plus ancien, annulations comprises.
     *
     * @param  array{from: string, to: string, product: string|null, seller: string|null}  $filters  jours de Porto-Novo, inclus
     * @return array{rows: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function search(string $userId, array $filters, int $page): array
    {
        $query = $this->filtered($userId, $filters);
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $lines = array_values($query->orderByDesc('s.number')->orderBy('l.position')->forPage($page, self::PER_PAGE)->get([
            'l.id', 'l.name', 'l.quantity', 'l.line_total', 's.id as sale_id', 's.number', 's.status', 's.sold_at', 's.site_id',
            's.payment_method', 's.mobile_operator', 's.cancel_reason', 'c.cashier_id',
        ])->all());
        $names = $this->accounts->names(array_values(array_unique(array_map(fn (stdClass $l) => (string) $l->cashier_id, $lines))));
        $sites = array_column($this->sites->all(), 'code', 'id');

        return [
            'rows' => array_map(fn (stdClass $l) => [
                'id' => (string) $l->id,
                'sale_id' => (string) $l->sale_id,
                'number' => (string) $l->number,
                'sold_at' => CarbonImmutable::parse((string) $l->sold_at, 'UTC')->toIso8601ZuluString(),
                'product' => (string) $l->name,
                'quantity' => (int) $l->quantity,
                'line_total' => (int) $l->line_total,
                'payment' => $l->mobile_operator === null
                    ? PaymentMethod::from((string) $l->payment_method)->label()
                    : MobileOperator::from((string) $l->mobile_operator)->label(),
                'cashier' => $names[(string) $l->cashier_id] ?? null,
                'site_code' => $sites[(string) $l->site_id] ?? '',
                'cancelled' => $l->status === 'cancelled',
                'cancel_reason' => $l->cancel_reason,
            ], $lines),
            'page' => $page, 'last_page' => $lastPage, 'total' => $total,
        ];
    }

    /**
     * Quantités par produit sur toute la période filtrée, sans les tickets annulés.
     *
     * @param  array{from: string, to: string, product: string|null, seller: string|null}  $filters
     * @return list<array{id: string, name: string, quantity: int}>
     */
    public function totals(string $userId, array $filters): array
    {
        return array_values($this->byProduct($this->filtered($userId, $filters)->where('s.status', 'completed'))
            ->map(fn (object $p) => ['id' => (string) $p->product_id, 'name' => (string) $p->name, 'quantity' => (int) $p->quantity])->all());
    }

    /**
     * Produits vendus dans la période, pour le filtre, et le produit déjà choisi même s'il n'y figure pas.
     *
     * @param  array{from: string, to: string, product: string|null, seller: string|null}  $filters
     * @return list<array{id: string, name: string}>
     */
    public function products(string $userId, array $filters): array
    {
        $products = $this->byProduct($this->during($userId, $filters));
        if ($filters['product'] !== null && ! $products->contains('product_id', $filters['product'])) {
            $products = $products->concat($this->byProduct($this->lines($userId)->where('l.product_id', $filters['product'])));
        }

        return array_values($products->map(fn (object $p) => ['id' => (string) $p->product_id, 'name' => (string) $p->name])->all());
    }

    /**
     * Vendeurs de la période, pour le filtre du gérant et de la direction, et le vendeur déjà choisi.
     *
     * @param  array{from: string, to: string, product: string|null, seller: string|null}  $filters
     * @return list<array{id: string, name: string}>
     */
    public function sellers(string $userId, array $filters): array
    {
        $ids = $this->during($userId, $filters)->distinct()->pluck('c.cashier_id')->map(fn ($id) => (string) $id)->all();
        if ($filters['seller'] !== null && ! in_array($filters['seller'], $ids, true)
            && $this->access->visibleSales($userId)->where('c.cashier_id', $filters['seller'])->exists()) {
            $ids[] = $filters['seller'];
        }
        $names = $this->accounts->names(array_values($ids));
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_map(fn (string $id, string $name) => ['id' => $id, 'name' => $name], array_keys($names), array_values($names));
    }

    /**
     * Un produit renommé garde une seule ligne, sous son nom de vente le plus récent.
     *
     * @return Collection<int, stdClass>
     */
    private function byProduct(Builder $lines): Collection
    {
        return $lines->groupBy('l.product_id')->orderBy('name')
            ->selectRaw('l.product_id, (ARRAY_AGG(l.name ORDER BY s.sold_at DESC))[1] AS name, SUM(l.quantity) AS quantity')->get();
    }

    /** @param array{from: string, to: string, product: string|null, seller: string|null} $filters */
    private function filtered(string $userId, array $filters): Builder
    {
        return $this->during($userId, $filters)
            ->when($filters['product'] !== null, fn (Builder $q) => $q->where('l.product_id', $filters['product']))
            ->when($filters['seller'] !== null, fn (Builder $q) => $q->where('c.cashier_id', $filters['seller']));
    }

    /** @param array{from: string, to: string, product: string|null, seller: string|null} $filters */
    private function during(string $userId, array $filters): Builder
    {
        [$start, $end] = SalesFigures::bounds($filters['from'], $filters['to']);

        return $this->lines($userId)->where('s.sold_at', '>=', $start)->where('s.sold_at', '<', $end);
    }

    private function lines(string $userId): Builder
    {
        return $this->access->visibleSales($userId)->join('sale_lines as l', 'l.sale_id', '=', 's.id');
    }
}
