<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Remises des recettes, en deux étapes : vendeur → gérant du site (remise), gérant → direction
 * (versement). Chaque confirmation se fait à l'aveugle. L'historique dit qui a remis, qui a reçu
 * et quand ; les montants et les écarts n'y figurent que pour la direction (sales.session.view_gaps).
 * Le gérant ne connaît que le total qu'il verse, au moment de le verser.
 */
final class Handovers
{
    private const LIMIT = 100;

    /** @var array<string, bool> site => a un gérant actif */
    private array $managed = [];

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /** @return list<array<string, mixed>> caisses comptées par l'utilisateur, dont la recette reste à remettre */
    public function toDeclare(string $userId): array
    {
        $sites = $this->siteLabels();

        return array_values(DB::table('cash_sessions as c')->leftJoin('cash_handovers as h', 'h.session_id', '=', 'c.id')
            ->where('c.closed_by', $userId)->where('c.status', 'closed')->whereNull('h.id')->orderBy('c.closed_at')
            ->get(['c.id', 'c.number', 'c.site_id', 'c.closed_at', 'c.opening_amount', 'c.counted_amount'])
            ->map(fn (stdClass $s) => [
                'id' => (string) $s->id, 'number' => (string) $s->number, 'site' => $sites[(string) $s->site_id] ?? '', 'closed_at' => self::iso((string) $s->closed_at),
                'opening_amount' => (int) $s->opening_amount, 'counted_amount' => (int) $s->counted_amount,
            ])->all());
    }

    /** @return list<array<string, mixed>> par site : remises reçues par le gérant, pas encore versées à la direction */
    public function toRemit(string $userId): array
    {
        $rows = $this->toRemitQuery($userId)->join('cash_sessions as c', 'c.id', '=', 'h.session_id')->orderBy('h.number')
            ->get(['h.site_id', 'h.number', 'h.declared_by', 'h.received_at', 'h.received_amount', 'c.number as session_number']);
        $names = $this->names($rows->pluck('declared_by')->all());
        $sites = $this->siteLabels();

        return array_values($rows->groupBy('site_id')->map(fn ($group, $siteId) => [
            'site_id' => (string) $siteId, 'site' => $sites[(string) $siteId] ?? '',
            'remit_amount' => (int) $group->sum('received_amount'),
            'handovers' => array_values($group->map(fn (stdClass $h) => [
                'number' => (string) $h->number, 'session_number' => (string) $h->session_number,
                'declared_by' => $names[(string) $h->declared_by] ?? null, 'received_at' => self::iso((string) $h->received_at),
            ])->all()),
        ])->all());
    }

    /** @return list<array<string, mixed>> remises à confirmer d'abord, puis les plus récentes */
    public function list(string $userId): array
    {
        $managerOf = $this->siteIds($userId, Permissions::HANDOVER_CONFIRM);
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);
        $gaps = $this->siteIds($userId, Permissions::CASH_GAP_VIEW);
        $rows = DB::table('cash_handovers as h')->join('cash_sessions as c', 'c.id', '=', 'h.session_id')
            ->leftJoin('cash_remittances as r', 'r.id', '=', 'h.remittance_id')
            ->where(fn (Builder $q) => $q->whereIn('h.site_id', [...$managerOf, ...$direction, ...$gaps])->orWhere('h.declared_by', $userId))
            ->orderByRaw("CASE WHEN h.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('h.declared_at')->orderByDesc('h.number')->limit(self::LIMIT)
            ->get([
                'h.*', 'c.number as session_number', 'r.number as r_number', 'r.status as r_status', 'r.declared_by as r_declared_by', 'r.declared_at as r_declared_at',
                'r.declared_amount as r_declared_amount', 'r.received_by as r_received_by', 'r.received_at as r_received_at',
                'r.received_amount as r_received_amount', 'r.gap_amount as r_gap_amount',
            ]);
        $names = $this->names([...$rows->pluck('declared_by')->all(), ...$rows->pluck('received_by')->all(), ...$rows->pluck('r_declared_by')->all(), ...$rows->pluck('r_received_by')->all()]);
        $sites = $this->siteLabels();

        return array_values($rows->map(function (stdClass $h) use ($userId, $managerOf, $direction, $gaps, $names, $sites) {
            $siteId = (string) $h->site_id;
            $int = fn (mixed $v) => $v === null ? null : (int) $v;
            $confirmer = in_array($siteId, $managerOf, true) || (in_array($siteId, $direction, true) && ! $this->hasManager($siteId));

            return [
                'id' => (string) $h->id, 'number' => (string) $h->number, 'session_number' => (string) $h->session_number, 'status' => (string) $h->status,
                'site' => $sites[$siteId] ?? '',
                'declared_by' => $names[(string) $h->declared_by] ?? null, 'declared_at' => self::iso((string) $h->declared_at),
                'received_by' => $names[(string) $h->received_by] ?? null, 'received_at' => self::date($h->received_at),
                'can_confirm' => $h->status === 'pending' && (string) $h->declared_by !== $userId && $confirmer,
                // Étape 2 : direct (reçue par la direction), to_remit (chez le gérant), pending ou confirmed (versement).
                'remittance' => self::stage2($h, $names),
            ] + (in_array($siteId, $gaps, true) ? [
                'declared_amount' => (int) $h->declared_amount, 'kept_amount' => (int) $h->kept_amount,
                'received_amount' => $int($h->received_amount), 'gap_amount' => $int($h->gap_amount),
            ] : []);
        })->all());
    }

    /** @return list<array<string, mixed>> versements à confirmer d'abord, puis les plus récents : ceux de l'utilisateur, tous pour la direction */
    public function remittances(string $userId): array
    {
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);
        $gaps = $this->siteIds($userId, Permissions::CASH_GAP_VIEW);
        $rows = DB::table('cash_remittances as r')
            ->where(fn (Builder $q) => $q->whereIn('r.site_id', [...$direction, ...$gaps])->orWhere('r.declared_by', $userId))
            ->orderByRaw("CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('r.declared_at')->orderByDesc('r.number')->limit(self::LIMIT)->get();
        $handovers = DB::table('cash_handovers')->whereIn('remittance_id', $rows->pluck('id')->all())->orderBy('number')->get(['remittance_id', 'number'])->groupBy('remittance_id');
        $names = $this->names([...$rows->pluck('declared_by')->all(), ...$rows->pluck('received_by')->all()]);
        $sites = $this->siteLabels();

        return array_values($rows->map(function (stdClass $r) use ($userId, $direction, $gaps, $handovers, $names, $sites) {
            $siteId = (string) $r->site_id;

            return [
                'id' => (string) $r->id, 'number' => (string) $r->number, 'status' => (string) $r->status, 'site' => $sites[$siteId] ?? '',
                'handovers' => array_values(($handovers[(string) $r->id] ?? collect())->pluck('number')->map(fn ($n) => (string) $n)->all()),
                'declared_by' => $names[(string) $r->declared_by] ?? null, 'declared_at' => self::iso((string) $r->declared_at),
                'received_by' => $names[(string) $r->received_by] ?? null, 'received_at' => self::date($r->received_at),
                'can_confirm' => $r->status === 'pending' && (string) $r->declared_by !== $userId && in_array($siteId, $direction, true),
            ] + (in_array($siteId, $gaps, true) ? [
                'declared_amount' => (int) $r->declared_amount,
                'received_amount' => $r->received_amount === null ? null : (int) $r->received_amount,
                'gap_amount' => $r->gap_amount === null ? null : (int) $r->gap_amount,
            ] : []);
        })->all());
    }

    /** Ce qui attend l'utilisateur : remises à confirmer, remises à verser, versements à confirmer. */
    public function pending(string $userId): int
    {
        $managerOf = $this->siteIds($userId, Permissions::HANDOVER_CONFIRM);
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);
        $confirmable = [...$managerOf, ...array_filter($direction, fn (string $id) => ! $this->hasManager($id))];

        return DB::table('cash_handovers')->where('status', 'pending')->where('declared_by', '<>', $userId)->whereIn('site_id', $confirmable)->count()
            + $this->toRemitQuery($userId)->count()
            + DB::table('cash_remittances')->where('status', 'pending')->where('declared_by', '<>', $userId)->whereIn('site_id', $direction)->count();
    }

    private function toRemitQuery(string $userId): Builder
    {
        return DB::table('cash_handovers as h')->where('h.status', 'confirmed')->where('h.needs_remittance', true)
            ->where('h.received_by', $userId)->whereNull('h.remittance_id')
            ->whereIn('h.site_id', $this->siteIds($userId, Permissions::HANDOVER_CONFIRM));
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>|null
     */
    private static function stage2(stdClass $h, array $names): ?array
    {
        if ($h->status !== 'confirmed') {
            return null;
        }
        if (! $h->needs_remittance) {
            return ['status' => 'direct'];
        }
        if ($h->r_number === null) {
            return ['status' => 'to_remit'];
        }

        return [
            'status' => (string) $h->r_status, 'number' => (string) $h->r_number,
            'declared_by' => $names[(string) $h->r_declared_by] ?? null, 'declared_at' => self::iso((string) $h->r_declared_at),
            'received_by' => $names[(string) $h->r_received_by] ?? null, 'received_at' => self::date($h->r_received_at),
        ];
    }

    private function hasManager(string $siteId): bool
    {
        return $this->managed[$siteId] ??= $this->accounts->holders(Permissions::HANDOVER_CONFIRM, $siteId) !== [];
    }

    /** @return list<string> */
    private function siteIds(string $userId, string $permission): array
    {
        return array_column($this->access->sites($userId, $permission), 'id');
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<string, string>
     */
    private function names(array $ids): array
    {
        return $this->accounts->names(array_values(array_unique(array_map(fn ($id) => (string) $id, array_filter($ids, fn ($id) => $id !== null)))));
    }

    /** @return array<string, string> */
    private function siteLabels(): array
    {
        return array_map(fn (array $s) => "{$s['code']} · {$s['name']}", array_column($this->sites->all(), null, 'id'));
    }

    private static function date(mixed $date): ?string
    {
        return $date === null ? null : self::iso((string) $date);
    }

    private static function iso(string $date): string
    {
        return CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();
    }
}
