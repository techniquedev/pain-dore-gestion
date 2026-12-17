<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Évolution mensuelle du stock d'un produit, calculée depuis le journal
 * stock_movements : stock début, entrées, sorties, stock fin. Mois de Porto-Novo.
 *
 * Livraisons entre sites :
 * - départ et arrivée tous deux dans le périmètre (vue consolidée) : neutralisées.
 *   La marchandise en route reste comptée dans le stock ; à la réception, seul un
 *   écart compte, en sortie (manque) ou en entrée (surplus) ;
 * - sinon (vue d'un site) : « reçu d'un autre site » et « envoyé aux autres sites »
 *   (net des annulations), à part si demandé, sinon dans les entrées et sorties.
 *
 * Les valeurs en FCFA d'un mois sont au coût de référence en vigueur à la fin du
 * mois ; le contrôleur les retire pour qui n'est pas de la direction (MoneyGuard).
 */
final class StockEvolution
{
    public const MONTHS = 12;

    public function __construct(private readonly ProductLookup $products) {}

    /**
     * @param  list<string>|null  $siteIds  sites à inclure, null = tous
     * @param  bool  $splitReceived  ajoute « received » au lieu de le compter dans les entrées
     * @param  bool  $splitSent  ajoute « sent » au lieu de le compter dans les sorties
     * @return list<array<string, mixed>> month, opening, entries, received?, exits, sent?, closing, values
     */
    public function build(?array $siteIds, string $productId, ?string $warehouseId = null, bool $splitReceived = false, bool $splitSent = false): array
    {
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
        $current = CarbonImmutable::now($tz)->startOfMonth();
        $first = DB::query()->fromSub($this->movements($siteIds, $productId, $warehouseId), 'x')->min('at');
        if ($first === null) {
            return [];
        }
        $firstMonth = CarbonImmutable::parse((string) $first, 'UTC')->setTimezone($tz)->startOfMonth();
        $start = $current->subMonths(self::MONTHS - 1)->max($firstMonth);
        $startUtc = $start->utc()->format('Y-m-d H:i:s.u');

        $stock = Decimal::normalize((string) DB::query()->fromSub($this->movements($siteIds, $productId, $warehouseId), 'x')
            ->where('at', '<', $startUtc)->sum('quantity'));
        // Une livraison neutralisée est sommée par bon : il n'en reste que l'écart.
        $grouped = DB::query()->fromSub($this->movements($siteIds, $productId, $warehouseId), 'x')->where('at', '>=', $startUtc)
            ->selectRaw("to_char(at AT TIME ZONE 'UTC' AT TIME ZONE ?, 'YYYY-MM') AS month, kind,
                COALESCE(SUM(quantity) FILTER (WHERE quantity > 0), 0) AS plus, COALESCE(-SUM(quantity) FILTER (WHERE quantity < 0), 0) AS minus", [$tz])
            ->groupByRaw('1, kind, internal_id')->get();

        $totals = [];
        foreach ($grouped as $row) {
            $month = (string) $row->month;
            $totals[$month] ??= ['entries' => '0', 'received' => '0', 'exits' => '0', 'sent' => '0'];
            $net = Decimal::sub((string) $row->plus, (string) $row->minus);
            $negated = Decimal::sub((string) $row->minus, (string) $row->plus);
            $added = match ((string) $row->kind) {
                'internal' => Decimal::compare($net, '0') < 0 ? ['exits' => $negated] : ['entries' => $net],
                'received' => [$splitReceived ? 'received' : 'entries' => $net],
                'sent' => [$splitSent ? 'sent' : 'exits' => $negated],
                default => ['entries' => (string) $row->plus, 'exits' => (string) $row->minus],
            };
            foreach ($added as $key => $quantity) {
                $totals[$month][$key] = Decimal::add($totals[$month][$key], $quantity);
            }
        }

        $ends = [];
        for ($month = $start; $month->lessThanOrEqualTo($current); $month = $month->addMonth()) {
            $ends[$month->format('Y-m')] = $month->addMonth();
        }
        $costs = $this->products->unitCostsAt($productId, $ends);

        $result = [];
        foreach (array_keys($ends) as $month) {
            $t = $totals[$month] ?? ['entries' => '0', 'received' => '0', 'exits' => '0', 'sent' => '0'];
            $opening = $stock;
            $stock = Decimal::sub(Decimal::add(Decimal::add($opening, $t['entries']), $t['received']), Decimal::add($t['exits'], $t['sent']));
            $quantities = ['opening' => $opening, 'entries' => $t['entries']] + ($splitReceived ? ['received' => $t['received']] : [])
                + ['exits' => $t['exits']] + ($splitSent ? ['sent' => $t['sent']] : []) + ['closing' => $stock];
            $cost = $costs[$month] ?? null;
            $result[] = ['month' => $month]
                + array_map(fn (string $q) => Decimal::trim(Decimal::round($q, 3)), $quantities)
                + ['values' => $cost === null ? null : array_map(fn (string $q) => Decimal::toInt(Decimal::mul($q, $cost)), $quantities)];
        }

        return $result;
    }

    /**
     * Mouvements du périmètre : quantity, at, kind (other, internal, received, sent) et
     * internal_id (bon neutralisé). Un bon neutralisé compte à sa réception ; en route
     * ou annulé, il ne compte pas.
     *
     * @param  list<string>|null  $siteIds
     */
    private function movements(?array $siteIds, string $productId, ?string $warehouseId): Builder
    {
        [$internal, $bindings] = match (true) {
            $warehouseId !== null => ['FALSE', []],
            $siteIds === null => ['t.id IS NOT NULL', []],
            $siteIds === [] => ['FALSE', []],
            default => [
                sprintf('(t.id IS NOT NULL AND t.site_id IN (%1$s) AND t.to_site_id IN (%1$s))', implode(', ', array_fill(0, count($siteIds), '?'))),
                [...$siteIds, ...$siteIds],
            ],
        };

        return DB::table('stock_movements as m')
            // Une perte à réception (type out) reste une vraie sortie.
            ->leftJoin('stock_transfers as t', fn (JoinClause $j) => $j->on('t.id', '=', 'm.reference_id')
                ->where('m.reference_type', 'transfer')->whereIn('m.type', ['transfer_out', 'transfer_in']))
            ->where('m.product_id', $productId)
            ->when($siteIds !== null, fn (Builder $q) => $q->whereIn('m.site_id', $siteIds ?? []))
            ->when($warehouseId !== null, fn (Builder $q) => $q->where('m.warehouse_id', $warehouseId))
            // Sortie vers un atelier ou mise en rayon, à l'intérieur du périmètre : ni entrée ni sortie, sauf pour un emplacement choisi.
            ->when($warehouseId === null, fn (Builder $q) => $q->whereRaw("COALESCE(m.reference_type, '') <> ?", [Shelving::REFERENCE])
                ->whereNotExists(fn (Builder $e) => $e->from('workshop_issues as i')->join('warehouses as iw', 'iw.id', '=', 'i.workshop_id')
                    ->whereColumn('i.id', 'm.reference_id')->where('m.reference_type', WorkshopIssues::REFERENCE)
                    // Magasin général vers l'atelier d'un autre site : une vraie sortie pour l'un, une entrée pour l'autre.
                    ->when($siteIds !== null, fn (Builder $s) => $s->whereIn('i.site_id', $siteIds ?? [])->whereIn('iw.site_id', $siteIds ?? []))))
            ->whereRaw("(NOT COALESCE({$internal}, FALSE) OR t.status = ?)", [...$bindings, DeliveryStatus::Received->value])
            ->select('m.quantity')
            ->selectRaw("CASE WHEN {$internal} THEN t.received_at ELSE m.occurred_at END AS at", $bindings)
            ->selectRaw("CASE WHEN {$internal} THEN 'internal' WHEN t.id IS NULL THEN 'other'
                WHEN m.site_id = t.site_id THEN 'sent' ELSE 'received' END AS kind", $bindings)
            ->selectRaw("CASE WHEN {$internal} THEN t.id END AS internal_id", $bindings);
    }
}
