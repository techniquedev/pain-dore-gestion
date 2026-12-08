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
 * Remises des recettes. Chacun ne reçoit que le montant qu'il a lui-même donné : le remis
 * pour qui remet, le reçu pour qui confirme (à l'aveugle). La direction voit tout, avec l'écart.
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

    /** @return list<array<string, mixed>> remises à confirmer d'abord, puis les plus récentes */
    public function list(string $userId): array
    {
        $confirms = array_column($this->access->sites($userId, Permissions::HANDOVER_CONFIRM), 'id');
        $direction = array_column($this->access->sites($userId, Permissions::CASH_GAP_VIEW), 'id');
        $rows = DB::table('cash_handovers as h')->join('cash_sessions as c', 'c.id', '=', 'h.session_id')
            ->where(fn (Builder $q) => $q->whereIn('h.site_id', [...$confirms, ...$direction])->orWhere('h.declared_by', $userId))
            ->orderByRaw("CASE WHEN h.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('h.declared_at')->orderByDesc('h.number')->limit(self::LIMIT)
            ->get(['h.*', 'c.number as session_number']);
        $names = $this->accounts->names(array_values($rows->pluck('declared_by')->merge($rows->pluck('received_by'))->filter()->map(fn ($id) => (string) $id)->unique()->all()));
        $sites = $this->siteLabels();

        return array_values($rows->map(function (stdClass $h) use ($userId, $confirms, $direction, $names, $sites) {
            $all = in_array((string) $h->site_id, $direction, true);
            $mine = (string) $h->declared_by === $userId;
            $int = fn (mixed $v) => $v === null ? null : (int) $v;

            return [
                'id' => (string) $h->id, 'number' => (string) $h->number, 'session_number' => (string) $h->session_number, 'status' => (string) $h->status,
                'site' => $sites[(string) $h->site_id] ?? '',
                'declared_by' => $names[(string) $h->declared_by] ?? null, 'declared_at' => self::iso((string) $h->declared_at),
                'received_by' => $names[(string) $h->received_by] ?? null, 'received_at' => $h->received_at === null ? null : self::iso((string) $h->received_at),
                'can_confirm' => $h->status === 'pending' && ! $mine && in_array((string) $h->site_id, $confirms, true),
            ] + ($all || $mine ? ['declared_amount' => (int) $h->declared_amount, 'kept_amount' => (int) $h->kept_amount] : [])
              + ($all || (string) $h->received_by === $userId ? ['received_amount' => $int($h->received_amount)] : [])
              + ($all ? ['gap_amount' => $int($h->gap_amount)] : []);
        })->all());
    }

    /** Remises que l'utilisateur doit confirmer. */
    public function pending(string $userId): int
    {
        return DB::table('cash_handovers')->where('status', 'pending')->where('declared_by', '<>', $userId)
            ->whereIn('site_id', array_column($this->access->sites($userId, Permissions::HANDOVER_CONFIRM), 'id'))->count();
    }

    /** @return array<string, string> */
    private function siteLabels(): array
    {
        return array_map(fn (array $s) => "{$s['code']} · {$s['name']}", array_column($this->sites->all(), null, 'id'));
    }

    private static function iso(string $date): string
    {
        return CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();
    }
}
