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
 * Remises des recettes : le vendeur remet ; le gérant du site et la direction confirment chacun ce qu'ils
 * reçoivent, dans n'importe quel ordre. Le gérant verse ensuite à la direction ce qu'elle n'a pas déjà reçu.
 * Le gérant et la direction voient le montant annoncé. Les écarts et les montants
 * effectivement reçus dans l’historique relèvent de sales.session.view_gaps.
 */
final class Handovers
{
    private const LIMIT = 100;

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
    public function list(string $userId, ?string $site = null): array
    {
        $confirmer = $this->siteIds($userId, Permissions::HANDOVER_CONFIRM);
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);
        $gaps = $this->siteIds($userId, Permissions::CASH_GAP_VIEW);
        $rows = DB::table('cash_handovers as h')->join('cash_sessions as c', 'c.id', '=', 'h.session_id')
            ->leftJoin('cash_remittances as r', 'r.id', '=', 'h.remittance_id')
            ->where(fn (Builder $q) => $q->whereIn('h.site_id', [...$confirmer, ...$direction, ...$gaps])->orWhere('h.declared_by', $userId))
            ->when($site, fn (Builder $query) => $query->where('h.site_id', $site))
            ->orderByRaw("CASE WHEN h.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('h.declared_at')->orderByDesc('h.number')->limit(self::LIMIT)
            ->get([
                'h.*', 'c.number as session_number', 'r.number as r_number', 'r.status as r_status', 'r.declared_by as r_declared_by', 'r.declared_at as r_declared_at',
                'r.declared_amount as r_declared_amount', 'r.received_by as r_received_by', 'r.received_at as r_received_at',
                'r.received_amount as r_received_amount', 'r.gap_amount as r_gap_amount',
            ]);
        $names = $this->names([
            ...$rows->pluck('declared_by')->all(), ...$rows->pluck('received_by')->all(), ...$rows->pluck('direction_by')->all(),
            ...$rows->pluck('r_declared_by')->all(), ...$rows->pluck('r_received_by')->all(),
        ]);
        $sites = $this->siteLabels();

        return array_values($rows->map(function (stdClass $h) use ($userId, $confirmer, $direction, $gaps, $names, $sites) {
            $siteId = (string) $h->site_id;
            $int = fn (mixed $v) => $v === null ? null : (int) $v;
            $asDirection = in_array($siteId, $direction, true);
            $open = $asDirection ? $h->direction_by === null && $h->remittance_id === null : $h->received_by === null;

            return [
                'id' => (string) $h->id, 'number' => (string) $h->number, 'session_number' => (string) $h->session_number, 'status' => (string) $h->status,
                'site' => $sites[$siteId] ?? '',
                'declared_by' => $names[(string) $h->declared_by] ?? null, 'declared_at' => self::iso((string) $h->declared_at),
                // Confirmation du gérant du site, puis celle de la direction : indépendantes.
                'received_by' => $names[(string) $h->received_by] ?? null, 'received_at' => self::date($h->received_at),
                'direction_by' => $names[(string) $h->direction_by] ?? null, 'direction_at' => self::date($h->direction_at),
                'can_confirm' => $open && (string) $h->declared_by !== $userId && in_array($siteId, $confirmer, true),
                // Versement du gérant : to_remit (chez le gérant), pending ou confirmed ; null si rien à verser.
                'remittance' => self::stage2($h, $names),
            ] + (in_array($siteId, [...$confirmer, ...$direction, ...$gaps], true) ? [
                'declared_amount' => (int) $h->declared_amount,
            ] : []) + (in_array($siteId, $gaps, true) ? [
                'kept_amount' => (int) $h->kept_amount,
                'received_amount' => $int($h->received_amount), 'gap_amount' => $int($h->gap_amount),
                'direction_amount' => $int($h->direction_amount), 'direction_gap' => $int($h->direction_gap),
            ] : []);
        })->all());
    }

    /** @return list<array<string, mixed>> versements à confirmer d'abord, puis les plus récents : ceux de l'utilisateur, tous pour la direction */
    public function remittances(string $userId, ?string $site = null): array
    {
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);
        $gaps = $this->siteIds($userId, Permissions::CASH_GAP_VIEW);
        $rows = DB::table('cash_remittances as r')
            ->where(fn (Builder $q) => $q->whereIn('r.site_id', [...$direction, ...$gaps])->orWhere('r.declared_by', $userId))
            ->when($site, fn (Builder $query) => $query->where('r.site_id', $site))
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

    /**
     * Remises à confirmer ou à verser par l'utilisateur et versements à confirmer.
     */
    public function pending(string $userId): int
    {
        $direction = $this->siteIds($userId, Permissions::REMITTANCE_CONFIRM);

        $confirmers = $this->siteIds($userId, Permissions::HANDOVER_CONFIRM);

        return DB::table('cash_handovers')->where('declared_by', '<>', $userId)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereIn('site_id', array_diff($confirmers, $direction))->whereNull('received_by'))
                ->orWhere(fn (Builder $q) => $q->whereIn('site_id', array_intersect($confirmers, $direction))->whereNull('direction_by')->whereNull('remittance_id')))
            ->count()
            + $this->toRemitQuery($userId)->count()
            + DB::table('cash_remittances')->where('status', 'pending')->where('declared_by', '<>', $userId)->whereIn('site_id', $direction)->count();
    }

    private function toRemitQuery(string $userId): Builder
    {
        return DB::table('cash_handovers as h')->where('h.received_by', $userId)->whereNull('h.direction_by')->whereNull('h.remittance_id')
            ->whereIn('h.site_id', $this->siteIds($userId, Permissions::HANDOVER_CONFIRM));
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>|null
     */
    private static function stage2(stdClass $h, array $names): ?array
    {
        if ($h->received_by === null || $h->direction_by !== null) {
            return null;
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
