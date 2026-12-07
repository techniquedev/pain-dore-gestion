<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Journal des mouvements de stock, avec le solde après chaque mouvement.
 * Aucun montant. Les quantités d'un bon de livraison sont masquées (null) à qui n'a
 * pas le droit de les voir : envoi et annulation réservés à inventory.delivery.view_sent,
 * réception aux agents du site et à inventory.delivery.view_received.
 * Les lignes d'un bon en cours de livraison n'existent que pour view_sent ; sans
 * inventory.level.view_finished (achats), ni bons ni produits finis.
 * Les dates des filtres sont des jours de Porto-Novo, converties en UTC.
 */
final class MovementHistory
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly ProductLookup $products,
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly Authorizer $authorizer,
    ) {}

    /**
     * @param  list<string>|null  $siteIds  sites visibles, null = tous
     * @param  array{site?: string|null, warehouse?: string|null, product?: string|null, type?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{rows: list<array<string, mixed>>, page: int, last_page: int, total: int}
     */
    public function search(string $viewerId, ?array $siteIds, array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $query = DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('stock_transfers as t', fn (JoinClause $j) => $j->on('t.id', '=', 'm.reference_id')->where('m.reference_type', 'transfer'));
        $viewSent = $this->authorizer->allows($viewerId, Permissions::DELIVERY_VIEW_SENT);
        $viewReceived = $this->authorizer->allows($viewerId, Permissions::DELIVERY_VIEW_RECEIVED);
        if (! $viewSent) {
            $query->where(fn (Builder $q) => $q->whereNull('t.id')->orWhere('t.status', '<>', DeliveryStatus::Sent->value));
        }
        if (! $this->authorizer->allows($viewerId, Permissions::STOCK_VIEW_FINISHED)) {
            $query->whereNull('t.id')->whereIn('m.product_id', $this->products->rawMaterialIds());
        }
        if ($siteIds !== null) {
            $query->whereIn('m.site_id', $siteIds === [] ? [Id::generate()] : $siteIds);
        }
        if (! empty($filters['site'])) {
            $query->where('m.site_id', $filters['site']);
        }
        if (! empty($filters['warehouse'])) {
            $query->where('m.warehouse_id', $filters['warehouse']);
        }
        if (! empty($filters['product'])) {
            $query->where('m.product_id', $filters['product']);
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
            ->get(['m.id', 'm.site_id', 'm.product_id', 'm.type', 'm.quantity', 'm.balance_after', 'm.reason', 'm.reference_type', 'm.occurred_at', 'm.created_by', 'm.warehouse_id', 't.from_warehouse_id', 'w.code as warehouse_code', 'w.name as warehouse_name']);

        $products = $this->products->stockInfos(array_values(array_unique($rows->map(fn ($r) => (string) $r->product_id)->all())));
        $authors = $this->accounts->names(array_values(array_unique($rows->pluck('created_by')->filter()->map(fn ($id) => (string) $id)->all())));
        $sites = array_column($this->sites->all(), 'code', 'id');

        $receives = [];
        foreach ($rows->pluck('site_id')->unique() as $siteId) {
            $receives[(string) $siteId] = $viewReceived || $this->authorizer->allows($viewerId, Permissions::DELIVERY_RECEIVE, (string) $siteId);
        }

        return [
            'rows' => array_values($rows->map(function (object $r) use ($products, $authors, $sites, $viewSent, $receives) {
                $productId = (string) $r->product_id;
                $product = $products[$productId] ?? null;
                $type = MovementType::tryFrom((string) $r->type);
                $hidden = $r->reference_type === 'transfer' && ! ($r->warehouse_id === $r->from_warehouse_id
                    ? $viewSent
                    : $receives[(string) $r->site_id]);

                return [
                    'id' => (string) $r->id,
                    'occurred_at' => CarbonImmutable::parse((string) $r->occurred_at, 'UTC')->toIso8601ZuluString(),
                    'site_code' => $sites[(string) $r->site_id] ?? '',
                    'warehouse' => (string) $r->warehouse_code,
                    'warehouse_name' => (string) $r->warehouse_name,
                    'sku' => $product->sku ?? '',
                    'product' => $product->name ?? 'Produit inconnu',
                    'unit_short' => $product->stockUnitShort ?? '',
                    'unit_plural' => $product->stockUnitPlural ?? '',
                    'type' => (string) $r->type,
                    'type_label' => $type?->label() ?? (string) $r->type,
                    'quantity' => $hidden ? null : Decimal::trim((string) $r->quantity),
                    // Équivalent en unité d'achat (« -2 » sacs pour -100 kg), null sans unité d'achat.
                    'quantity_purchase' => $hidden || $product?->purchaseFactor === null || $product->purchaseUnitShort === null
                        ? null
                        : Decimal::trim(Decimal::round(Decimal::div((string) $r->quantity, $product->purchaseFactor), 2)),
                    'purchase_unit_short' => $product?->purchaseUnitShort,
                    'purchase_unit_plural' => $product?->purchaseUnitPlural,
                    'balance_after' => $hidden ? null : Decimal::trim((string) $r->balance_after),
                    // « Perte à réception : motif » : le motif suit la quantité.
                    'reason' => $r->reason === null ? null : ($hidden ? explode(' : ', (string) $r->reason)[0] : (string) $r->reason),
                    'author' => $r->created_by === null ? null : ($authors[(string) $r->created_by] ?? null),
                ];
            })->all()),
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
        ];
    }
}
