<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\OrderStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Ce qu'il faut produire : objectifs du jour comparés au réel, commandes, et liste de l'atelier. Aucun montant. */
final class Plans
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly ProductionBook $book,
    ) {}

    /** @return list<array<string, mixed>> objectifs des sites que l'utilisateur pilote */
    public function targets(string $userId, string $day): array
    {
        return $this->day($day, array_map(fn (array $s) => $s['lines'], $this->sites($userId, Permissions::TARGET_MANAGE)));
    }

    /**
     * Par site de production et par produit : objectif, réel (pièces conformes du jour), écart, en cours, commandé.
     *
     * @param  array<string, list<string>>  $only  site => lignes
     * @return list<array<string, mixed>>
     */
    private function day(string $day, array $only): array
    {
        $finished = $this->products->finishedProducts();
        $targets = $this->sums(DB::table('production_targets')->where('target_on', $day), 'site_id', 'quantity');
        $batches = DB::table('production_batch_lines as l')->join('production_batches as b', 'b.id', '=', 'l.batch_id')->where('b.manufactured_on', $day);
        $actual = $this->sums(clone $batches, 'b.site_id', 'l.good_quantity');
        $started = $this->sums($batches->whereIn('b.status', [BatchStatus::Created->value, BatchStatus::Handed->value, BatchStatus::InOven->value]), 'b.site_id', 'l.shaped_quantity');
        $ordered = $this->sums(DB::table('production_order_lines as l')->join('production_orders as o', 'o.id', '=', 'l.order_id')
            ->where('o.deliver_on', $day)->where('o.status', '<>', OrderStatus::Cancelled->value), 'o.site_id', 'l.quantity');

        $result = [];
        foreach ($this->book->productionSites() as $site) {
            $lines = array_values(array_intersect($site['lines'], $only[$site['id']] ?? []));
            if ($lines === []) {
                continue;
            }
            $rows = [];
            foreach ($finished as $p) {
                if (! in_array($p->productionLine, $lines, true)) {
                    continue;
                }
                $target = $targets[$site['id']][$p->id] ?? 0;
                $real = $actual[$site['id']][$p->id] ?? 0;
                $rows[] = [
                    'product_id' => $p->id, 'product' => $p->title(), 'line' => (string) $p->productionLine, 'line_label' => ProductionLine::from((string) $p->productionLine)->label(),
                    'target' => $target, 'actual' => $real, 'gap' => $target === 0 ? null : $real - $target,
                    'in_progress' => $started[$site['id']][$p->id] ?? 0, 'ordered' => $ordered[$site['id']][$p->id] ?? 0,
                ];
            }
            $result[] = ['id' => $site['id'], 'label' => $site['label'], 'rows' => $rows];
        }

        return $result;
    }

    /** @return list<array<string, mixed>> commandes des sites que l'utilisateur gère, et, pour une caissière, celles qu'elle a saisies */
    public function orders(string $userId): array
    {
        $managed = $this->book->sitesWith($userId, Permissions::ORDER_MANAGE);
        $creates = $this->authorizer->holdsAnywhere($userId, Permissions::ORDER_CREATE);

        return $this->rows(DB::table('production_orders as o')
            ->when(! $this->authorizer->allows($userId, Permissions::ALL_SITES), fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereIn('o.site_id', $managed)
                ->when($creates, fn (Builder $c) => $c->orWhere('o.created_by', $userId))))
            ->orderByRaw("CASE WHEN o.status = 'open' THEN 0 WHEN o.status = 'ready' THEN 1 ELSE 2 END")->orderBy('o.deliver_on'));
    }

    /** @return array{sites: list<array{id: string, label: string, lines: list<string>}>, products: list<array{id: string, title: string, line: string}>} */
    public function orderForm(string $userId): array
    {
        $lines = array_column(ProductionLine::planned(), 'value');

        return [
            // La caissière choisit tout site de production ; le responsable, le sien.
            'sites' => array_values($this->authorizer->holdsAnywhere($userId, Permissions::ORDER_CREATE) ? $this->book->productionSites() : $this->sites($userId, Permissions::ORDER_MANAGE)),
            'products' => array_values(array_map(fn (ProductStockInfo $p) => ['id' => $p->id, 'title' => $p->title(), 'line' => (string) $p->productionLine],
                array_filter($this->products->finishedProducts(), fn (ProductStockInfo $p) => in_array($p->productionLine, $lines, true)))),
        ];
    }

    /**
     * « À produire » d'un boulanger ou d'un pâtissier : objectifs du jour de son site, commandes à préparer pour sa ligne.
     *
     * @return array{day: string, sites: list<array<string, mixed>>, orders: list<array<string, mixed>>}
     */
    public function todo(string $userId): array
    {
        $today = $this->book->today();
        $scope = $this->scope($userId);

        return [
            'day' => $today,
            'sites' => $scope === [] ? [] : array_map(function (array $site) {
                $site['rows'] = array_values(array_filter((array) $site['rows'], fn (array $r) => $r['target'] > 0 || $r['ordered'] > 0));

                return $site;
            }, $this->day($today, $scope)),
            'orders' => $this->rows($this->openOrders($scope)->orderBy('o.deliver_on'), $scope),
        ];
    }

    /** Commandes à préparer pour cet atelier. */
    public function openOrderCount(string $userId): int
    {
        return $this->openOrders($this->scope($userId))->count();
    }

    /** @return array<string, array{id: string, label: string, lines: list<string>}> sites de production où l'utilisateur a ce droit */
    private function sites(string $userId, string $permission): array
    {
        return array_intersect_key($this->book->productionSites(), array_flip($this->book->sitesWith($userId, $permission)));
    }

    /** @return array<string, list<string>> site => lignes opérées par l'utilisateur */
    private function scope(string $userId): array
    {
        $scope = [];
        foreach (ProductionLine::planned() as $line) {
            foreach ($this->book->sitesWith($userId, $line->permission()) as $siteId) {
                $scope[$siteId][] = $line->value;
            }
        }

        return $scope;
    }

    /** @param array<string, list<string>> $scope */
    private function openOrders(array $scope): Builder
    {
        return DB::table('production_orders as o')->where('o.status', OrderStatus::Open->value)->whereExists(function (Builder $q) use ($scope) {
            $q->from('production_order_lines as l')->whereColumn('l.order_id', 'o.id')->whereNull('l.ready_at')->where(function (Builder $w) use ($scope) {
                $w->whereRaw('1 = 0');
                foreach ($scope as $siteId => $lines) {
                    $w->orWhere(fn (Builder $s) => $s->where('o.site_id', $siteId)->whereIn('l.line', $lines));
                }
            });
        });
    }

    /**
     * @param  array<string, list<string>>|null  $scope  lignes visibles par site ; null : toutes
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query, ?array $scope = null): array
    {
        $rows = $query->orderBy('o.number')->limit(200)->get(['o.*']);
        $lines = DB::table('production_order_lines')->whereIn('order_id', $rows->pluck('id')->all())->orderBy('position')->get();
        $infos = $this->products->stockInfos(array_values($lines->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('created_by')->merge($lines->pluck('ready_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = $this->book->productionSites();

        return array_values($rows->map(fn (stdClass $o) => [
            'id' => (string) $o->id, 'number' => (string) $o->number, 'customer' => (string) $o->customer,
            'site_id' => (string) $o->site_id, 'site' => $sites[(string) $o->site_id]['label'] ?? 'Site fermé à la production',
            'deliver_on' => (string) $o->deliver_on, 'status' => (string) $o->status, 'status_label' => OrderStatus::from((string) $o->status)->label(),
            'comment' => $o->comment, 'cancel_reason' => $o->cancel_reason, 'manager_absent' => (bool) $o->manager_absent,
            'created_by' => $names[(string) $o->created_by] ?? null,
            'created_at' => CarbonImmutable::parse((string) $o->created_at, 'UTC')->toIso8601ZuluString(),
            'lines' => array_values($lines->where('order_id', $o->id)
                ->filter(fn (stdClass $l) => $scope === null || in_array((string) $l->line, $scope[(string) $o->site_id] ?? [], true))->map(fn (stdClass $l) => [
                    'id' => (string) $l->id, 'product_id' => (string) $l->product_id,
                    'product' => isset($infos[(string) $l->product_id]) ? $infos[(string) $l->product_id]->title() : 'Produit inconnu',
                    'line' => (string) $l->line, 'quantity' => (int) $l->quantity, 'ready' => $l->ready_at !== null, 'ready_by' => $names[(string) $l->ready_by] ?? null,
                ])->all()),
        ])->all());
    }

    /** @return array<string, array<string, int>> site => produit => total */
    private function sums(Builder $query, string $site, string $quantity): array
    {
        $result = [];
        foreach ($query->groupBy($site, 'product_id')->selectRaw("{$site} AS site, product_id, COALESCE(SUM({$quantity}), 0) AS total")->get() as $row) {
            $result[(string) $row->site][(string) $row->product_id] = (int) $row->total;
        }

        return $result;
    }
}
