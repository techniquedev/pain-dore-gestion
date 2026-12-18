<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\Gap;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Application\Contracts\BatchAccess;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lecture des lots. Aucun montant. Les dépassements de seuil (« low_yield »,
 * « high_scrap ») ne sont envoyés qu'à qui lit les alertes de production du site : direction, responsable de production.
 */
final class Batches implements BatchAccess
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly ProductionBook $book,
        private readonly Dispatches $dispatches,
    ) {}

    /** @return list<array<string, mixed>> pâtons à confirmer ou lots à déclarer cuits, sur les sites de l'enfourneur */
    public function forOven(string $userId): array
    {
        return $this->rows($userId, DB::table('production_batches as b')->where('b.line', ProductionLine::Bakery->value)
            ->whereIn('b.site_id', $this->book->sitesWith($userId, Permissions::OVEN_OPERATE))
            ->whereIn('b.status', [BatchStatus::Handed->value, BatchStatus::InOven->value]));
    }

    /** Lots de pâtons pas encore remis à l'enfourneur, sur les sites du boulanger. */
    public function toHand(string $userId): int
    {
        return DB::table('production_batches')->where('line', ProductionLine::Bakery->value)->where('status', BatchStatus::Created->value)
            ->whereIn('site_id', $this->book->sitesWith($userId, Permissions::BAKERY_OPERATE))->count();
    }

    /** @return list<array<string, mixed>> lots à répartir, avec le reste de chaque ligne, sur les sites de l'opérateur */
    public function toDispatch(string $userId): array
    {
        $batches = $this->rows($userId, $this->dispatchable($userId));

        return array_map(function (array $b) {
            $remaining = $this->dispatches->remaining((string) $b['id']);
            $b['lines'] = array_map(fn (array $l) => $l + ['remaining' => $remaining[$l['id']] ?? 0], (array) $b['lines']);

            return $b;
        }, $batches);
    }

    public function toDispatchCount(string $userId): int
    {
        return $this->dispatchable($userId)->count();
    }

    private function dispatchable(string $userId): Builder
    {
        return DB::table('production_batches as b')->where('b.status', BatchStatus::Baked->value)->where(function (Builder $q) use ($userId) {
            foreach (ProductionLine::cases() as $line) {
                $q->orWhere(fn (Builder $l) => $l->where('b.line', $line->value)->whereIn('b.site_id', $this->book->sitesWith($userId, $line->dispatchPermission())));
            }
        });
    }

    /** @return list<array<string, mixed>> lots que l'utilisateur a pétris, cuits ou fabriqués */
    public function mine(string $userId, bool $bakery): array
    {
        return $this->rows($userId, DB::table('production_batches as b')->where('b.line', $bakery ? '=' : '<>', ProductionLine::Bakery->value)
            ->where(fn (Builder $q) => $this->touched($q, $userId)
                // Pâtons d'un collègue absent : tout boulanger du site peut les remettre.
                ->when($bakery, fn (Builder $w) => $w->orWhere(fn (Builder $o) => $o->where('b.status', BatchStatus::Created->value)
                    ->whereIn('b.site_id', $this->book->sitesWith($userId, Permissions::BAKERY_OPERATE))))));
    }

    /** Pétri, reçu au four ou cuit par cette personne. */
    private function touched(Builder $query, string $userId): Builder
    {
        return $query->where('b.kneaded_by', $userId)->orWhere('b.oven_by', $userId)->orWhere('b.baked_by', $userId);
    }

    /**
     * @param  array{site: string|null, from: string, to: string, baker: string|null}  $filters  jours de Porto-Novo
     * @return list<array<string, mixed>>
     */
    public function search(string $userId, array $filters): array
    {
        return $this->rows($userId, $this->filtered($this->visibleSites($userId, $filters['site']), $filters['from'], $filters['to'], $filters['baker']), 500);
    }

    /**
     * Totaux de la période par site, par jour ou par boulanger (auteur de la pétrissée).
     *
     * @param  'site'|'day'|'baker'  $by
     * @param  list<string>  $siteIds
     * @return list<array<string, mixed>>
     */
    public function totals(string $by, array $siteIds, string $from, string $to, ?string $baker = null): array
    {
        $group = ['site' => 'b.site_id', 'day' => 'b.manufactured_on', 'baker' => 'b.kneaded_by'][$by];
        $rows = $this->filtered($siteIds, $from, $to, $baker)->where('b.line', ProductionLine::Bakery->value)
            ->join('production_runs as r', 'r.id', '=', 'b.run_id')->groupByRaw($group)
            ->selectRaw("{$group} AS key, COUNT(*) AS kneadings, SUM(r.eps) AS eps, SUM(r.dough_grams) AS dough, SUM(r.flour_bags) AS bags,
                SUM(r.flour_bags) FILTER (WHERE r.dough_grams IS NOT NULL) AS measured_bags,
                SUM(b.shaped_total) FILTER (WHERE r.dough_grams IS NOT NULL) AS shaped,
                COALESCE(SUM(b.good_total), 0) AS good, COALESCE(SUM(b.scrap_total), 0) AS scrap")->get()->keyBy(fn (stdClass $r) => (string) $r->key);
        $others = [];
        if ($by !== 'baker') {
            foreach ($this->filtered($siteIds, $from, $to, $baker)->where('b.line', '<>', ProductionLine::Bakery->value)
                ->groupByRaw("{$group}, b.category")->orderBy('b.category')->selectRaw("{$group} AS key, b.category, COALESCE(SUM(b.good_total), 0) AS good")->get() as $o) {
                $others[(string) $o->key][] = ['category' => (string) $o->category, 'quantity' => (int) $o->good];
            }
        }

        $labels = match ($by) {
            'site' => array_map(fn (array $s) => "{$s['code']} · {$s['name']}", array_column($this->sites->all(), null, 'id')),
            'baker' => $this->accounts->names(array_map(fn ($k) => (string) $k, array_keys($rows->all()))),
            'day' => [],
        };
        $keys = $by === 'site' ? $siteIds : array_map(fn ($k) => (string) $k, array_keys($rows->all() + $others));
        $by === 'day' ? rsort($keys) : null;

        return array_map(function (string $key) use ($rows, $others, $labels) {
            $r = $rows->get($key);
            $good = (int) ($r->good ?? 0);
            $scrap = (int) ($r->scrap ?? 0);

            return [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
                'kneadings' => (int) ($r->kneadings ?? 0),
                'shaped' => (int) ($r->shaped ?? 0),
                'bags' => $r === null ? '0' : Decimal::trim((string) $r->bags),
                'yield' => self::perBag($r?->dough, $r?->measured_bags),
                'good' => $good,
                'scrap' => $scrap,
                'scrap_percent' => $good + $scrap === 0 ? null : Decimal::trim(Gap::percent($scrap, $good + $scrap)),
                'others' => $others[$key] ?? [],
            ];
        }, array_values($keys));
    }

    /**
     * Rendement de toute la période, pour la carte du tableau de bord.
     *
     * @param  list<string>  $siteIds
     * @return array{yield: string|null, bags: string}
     */
    public function yield(array $siteIds, string $from, string $to): array
    {
        $row = $this->filtered($siteIds, $from, $to, null)->where('b.line', ProductionLine::Bakery->value)->join('production_runs as r', 'r.id', '=', 'b.run_id')
            ->selectRaw('SUM(r.dough_grams) AS dough, SUM(r.flour_bags) AS bags,
                SUM(r.flour_bags) FILTER (WHERE r.dough_grams IS NOT NULL) AS measured_bags')->first();

        return $row === null || $row->bags === null ? ['yield' => null, 'bags' => '0']
            : ['yield' => self::perBag($row->dough, $row->measured_bags), 'bags' => Decimal::trim((string) $row->bags)];
    }

    /**
     * Rebuts des lots de l'utilisateur, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public function myScraps(string $userId): array
    {
        $rows = DB::table('production_scraps as s')->join('production_batch_lines as l', 'l.id', '=', 's.batch_line_id')->join('production_batches as b', 'b.id', '=', 'l.batch_id')
            ->where(fn (Builder $q) => $this->touched($q, $userId))
            ->orderByDesc('s.created_at')->orderBy('l.position')->limit(300)
            ->get(['s.*', 'l.product_id', 'b.id as batch_id', 'b.number as batch_number']);
        $infos = $this->products->stockInfos(array_values($rows->map(fn (stdClass $r) => (string) $r->product_id)->unique()->all()));

        return array_values($rows->map(fn (stdClass $s) => $this->scrap($s) + [
            'batch_id' => (string) $s->batch_id, 'batch_number' => (string) $s->batch_number, 'created_at' => self::iso($s->created_at),
            'product' => isset($infos[(string) $s->product_id]) ? $infos[(string) $s->product_id]->title() : 'Produit inconnu',
        ])->all());
    }

    /** @return array<string, mixed>|null lot avec matières et rebuts, null s'il est hors de portée */
    public function show(string $userId, string $batchId): ?array
    {
        $batch = $this->visible($userId, $batchId);
        if ($batch === null) {
            return null;
        }
        $row = $this->rows($userId, DB::table('production_batches as b')->where('b.id', $batchId))[0];
        $run = DB::table('production_runs')->where('id', $batch->run_id)->first();
        $inputs = DB::table('production_run_inputs')->where('run_id', $batch->run_id)->orderBy('id')->get();
        $infos = $this->products->stockInfos(array_values($inputs->map(fn (stdClass $i) => (string) $i->product_id)->all()));
        $director = $this->readsAlerts($userId, (string) $batch->site_id);
        $scraps = DB::table('production_scraps as s')->join('production_batch_lines as l', 'l.id', '=', 's.batch_line_id')
            ->where('l.batch_id', $batchId)->orderBy('s.id')->get(['s.*']);

        return $row + [
            'comment' => $run?->comment,
            'other_batches' => array_values(DB::table('production_batches')->where('run_id', $batch->run_id)->where('id', '<>', $batchId)->orderBy('number')
                ->get(['id', 'number'])->map(fn (stdClass $b) => ['id' => (string) $b->id, 'number' => (string) $b->number])->all()),
            'materials' => array_values($inputs->map(function (stdClass $i) use ($infos, $director) {
                $info = $infos[(string) $i->product_id] ?? null;

                return ['name' => $info->name ?? 'Matière inconnue', 'quantity' => $info?->display((string) $i->quantity) ?? (string) $i->quantity]
                    + (Decimal::compare((string) $i->unissued_quantity, '0') > 0 ? ['unissued' => $info?->display((string) $i->unissued_quantity) ?? (string) $i->unissued_quantity] : [])
                    + ($director && $i->expected_quantity !== null ? ['expected' => $info?->display((string) $i->expected_quantity)] : []);
            })->all()),
            'scraps' => array_values($scraps->map(fn (stdClass $s) => ['line_id' => (string) $s->batch_line_id] + $this->scrap($s))->all()),
            // La quantité envoyée reste cachée au gérant du site : il la compte à l'aveugle.
            'dispatches' => $this->dispatches->ofBatch($batchId, $director || $this->operates($userId, $batch)),
            'can' => [
                'hand' => $batch->status === BatchStatus::Created->value && $this->authorizer->allows($userId, Permissions::BAKERY_OPERATE, (string) $batch->site_id),
                'receive' => $batch->status === BatchStatus::Handed->value && $this->authorizer->allows($userId, Permissions::OVEN_OPERATE, (string) $batch->site_id),
                'bake' => $batch->status === BatchStatus::InOven->value && $this->authorizer->allows($userId, Permissions::OVEN_OPERATE, (string) $batch->site_id),
                'dispatch' => $batch->status === BatchStatus::Baked->value
                    && $this->authorizer->allows($userId, ProductionLine::from((string) $batch->line)->dispatchPermission(), (string) $batch->site_id),
            ],
        ];
    }

    /** Seuils dépassés et théorique : direction et responsable de production du site. */
    private function readsAlerts(string $userId, string $siteId): bool
    {
        return $this->authorizer->allows($userId, Permissions::ALERT_MANAGE, $siteId) || $this->authorizer->allows($userId, Permissions::PRODUCTION_ALERT_VIEW, $siteId);
    }

    public function photoPath(string $userId, string $batchId, string $scrapId): ?string
    {
        if ($this->visible($userId, $batchId) === null) {
            return null;
        }
        $path = DB::table('production_scraps as s')->join('production_batch_lines as l', 'l.id', '=', 's.batch_line_id')
            ->where('l.batch_id', $batchId)->where('s.id', $scrapId)->value('s.photo_path');

        return $path === null ? null : (string) $path;
    }

    /** @return list<array{id: string, name: string}> boulangers ayant pétri sur ces sites */
    public function bakers(string $userId): array
    {
        $ids = DB::table('production_batches')->where('line', ProductionLine::Bakery->value)->whereIn('site_id', $this->visibleSites($userId, null))->distinct()->pluck('kneaded_by');
        $names = $this->accounts->names(array_values($ids->map(fn ($id) => (string) $id)->all()));
        asort($names);

        return array_map(fn (string $id, string $name) => ['id' => $id, 'name' => $name], array_keys($names), array_values($names));
    }

    /** @return list<string> sites dont l'utilisateur lit la production */
    public function visibleSites(string $userId, ?string $only): array
    {
        $sites = $this->book->sitesWith($userId, Permissions::PRODUCTION_VIEW);

        return $only === null ? $sites : array_values(array_intersect($sites, [$only]));
    }

    /** {@inheritDoc} */
    public function readable(string $userId, array $batchIds): array
    {
        return array_values(array_filter($batchIds, fn (string $id) => $this->visible($userId, $id) !== null));
    }

    private function visible(string $userId, string $batchId): ?stdClass
    {
        $batch = DB::table('production_batches')->where('id', $batchId)->first();

        return $batch !== null && ($this->authorizer->allows($userId, Permissions::PRODUCTION_VIEW, (string) $batch->site_id) || $this->operates($userId, $batch)) ? $batch : null;
    }

    private function operates(string $userId, stdClass $batch): bool
    {
        $line = ProductionLine::from((string) $batch->line);

        return $this->authorizer->allows($userId, $line->permission(), (string) $batch->site_id)
            || $this->authorizer->allows($userId, $line->dispatchPermission(), (string) $batch->site_id);
    }

    /** @param list<string> $siteIds */
    private function filtered(array $siteIds, string $from, string $to, ?string $baker): Builder
    {
        return DB::table('production_batches as b')->whereIn('b.site_id', $siteIds)->whereBetween('b.manufactured_on', [$from, $to])
            ->when($baker !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $this->touched($w, (string) $baker)));
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $userId, Builder $query, int $limit = 200): array
    {
        $rows = $query->join('production_runs as pr', 'pr.id', '=', 'b.run_id')->orderByDesc('b.created_at')->orderByDesc('b.number')->limit($limit)
            ->get(['b.*', 'pr.eps', 'pr.flour_bags', 'pr.yield_per_bag', 'pr.min_yield', 'pr.produced_at', 'pr.expected_pieces']);
        $lines = DB::table('production_batch_lines')->whereIn('batch_id', $rows->pluck('id')->all())->orderBy('position')->get()->groupBy('batch_id');
        $infos = $this->products->stockInfos(array_values($lines->flatten(1)->map(fn (stdClass $l) => (string) $l->product_id)->unique()->all()));
        $names = $this->accounts->names(array_values($rows->pluck('kneaded_by')->merge($rows->pluck('baked_by'))->merge($rows->pluck('oven_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = array_column($this->sites->all(), 'code', 'id');

        return array_values($rows->map(function (stdClass $b) use ($userId, $lines, $infos, $names, $sites) {
            $number = fn ($v) => $v === null ? null : Decimal::trim((string) $v);
            $percent = $b->scrap_total === null ? null : Gap::percent((int) $b->scrap_total, (int) $b->good_total + (int) $b->scrap_total);

            return [
                'id' => (string) $b->id,
                'number' => (string) $b->number,
                'line' => (string) $b->line,
                'category' => (string) $b->category,
                'status' => (string) $b->status,
                'status_label' => BatchStatus::from((string) $b->status)->label(),
                'site' => $sites[(string) $b->site_id] ?? '',
                'produced_at' => self::iso($b->produced_at),
                'handed_at' => self::iso($b->handed_at),
                'oven_at' => self::iso($b->oven_at),
                'oven_by' => $names[(string) $b->oven_by] ?? null,
                'baked_at' => self::iso($b->baked_at),
                'manufactured_on' => (string) $b->manufactured_on,
                'expires_on' => $b->expires_on,
                'kneaded_by' => $names[(string) $b->kneaded_by] ?? null,
                'baked_by' => $names[(string) $b->baked_by] ?? null,
                'shaped' => (int) $b->shaped_total,
                'received' => $b->received_total === null ? null : (int) $b->received_total,
                'expected_pieces' => $b->expected_pieces === null ? null : (int) $b->expected_pieces,
                'good' => $b->good_total === null ? null : (int) $b->good_total,
                'scrap' => $b->scrap_total === null ? null : (int) $b->scrap_total,
                'scrap_percent' => $number($percent),
                'eps' => $number($b->eps),
                'bags' => $number($b->flour_bags),
                'yield' => $number($b->yield_per_bag),
                'lines' => array_values(collect($lines->get($b->id))->map(fn (stdClass $l) => [
                    'id' => (string) $l->id, 'product_id' => (string) $l->product_id,
                    'product' => isset($infos[(string) $l->product_id]) ? $infos[(string) $l->product_id]->title() : 'Produit inconnu',
                    'shaped' => (int) $l->shaped_quantity,
                    'received' => $l->received_quantity === null ? null : (int) $l->received_quantity,
                    'good' => $l->good_quantity === null ? null : (int) $l->good_quantity,
                ])->all()),
            ] + ($this->readsAlerts($userId, (string) $b->site_id) ? [
                'low_yield' => $b->yield_per_bag !== null && Decimal::compare((string) $b->yield_per_bag, (string) $b->min_yield) < 0,
                'high_scrap' => $percent !== null && $b->max_scrap_percent !== null && Decimal::compare($percent, (string) $b->max_scrap_percent) > 0,
            ] : []);
        })->all());
    }

    /** @return array<string, mixed> */
    private function scrap(stdClass $s): array
    {
        return [
            'id' => (string) $s->id, 'quantity' => (int) $s->quantity, 'reason' => (string) $s->reason,
            'reason_label' => ScrapReason::from((string) $s->reason)->label(), 'note' => $s->note,
        ];
    }

    private static function perBag(?string $dough, ?string $bags): ?string
    {
        if ($dough === null || $bags === null || Decimal::compare($bags, '0') === 0) {
            return null;
        }

        return Decimal::trim(Decimal::round(Decimal::div($dough, Decimal::mul('146', $bags)), 1));
    }

    private static function iso(mixed $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->toIso8601ZuluString();
    }
}
