<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Domain\CashCount;
use App\Modules\Sales\Domain\MobileOperator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Sessions de caisse. La direction reçoit tout, avec l'attendu et l'écart (RG-10). Un vendeur
 * voit ses sessions, le gérant celles de son site pour clôturer une caisse oubliée ; le
 * comptage et le rapport de clôture ne vont qu'à la personne qui a compté.
 */
final class CashSessions
{
    private const LIMIT = 100;

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /** @return list<array<string, mixed>> caisses ouvertes d'abord, puis les plus récentes */
    public function list(string $userId, ?string $site = null): array
    {
        $gaps = array_column($this->access->sites($userId, Permissions::CASH_GAP_VIEW), 'id');
        $closes = array_column($this->access->sites($userId, Permissions::SESSION_CLOSE), 'id');
        $rows = array_values(DB::table('cash_sessions')->when($site, fn (Builder $query) => $query->where('site_id', $site))
            ->where(fn (Builder $q) => $q->whereIn('site_id', [...$gaps, ...$closes])->orWhere('cashier_id', $userId)->orWhere('closed_by', $userId))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderByDesc('opened_at')->orderByDesc('number')->limit(self::LIMIT)->get()->all());
        $names = $this->names($rows);
        $int = fn (mixed $v) => $v === null ? null : (int) $v;

        return array_map(function (stdClass $s) use ($userId, $gaps, $closes, $names, $int) {
            $direction = in_array((string) $s->site_id, $gaps, true);
            $counted = $direction || (string) $s->closed_by === $userId;

            return $this->base($s, $names) + [
                'can_close' => $s->status === 'open' && (string) $s->cashier_id !== $userId && in_array((string) $s->site_id, $closes, true),
                'can_print' => $s->status === 'closed' && $counted,
            ] + ($counted ? ['counted_amount' => $int($s->counted_amount)] : []) + ($direction ? [
                'sales_count' => $int($s->sales_count), 'cancelled_count' => $int($s->cancelled_count),
                'cash_total' => $int($s->cash_total), 'mobile_total' => $int($s->mobile_total),
                'expected_amount' => $int($s->expected_amount), 'gap_amount' => $int($s->gap_amount),
            ] : []);
        }, $rows);
    }

    /**
     * Rapport de clôture, pour la direction et la personne qui a compté. L'attendu et
     * l'écart ne vont qu'à la direction.
     *
     * @return array<string, mixed>|null
     */
    public function report(string $userId, string $sessionId): ?array
    {
        $s = DB::table('cash_sessions')->where('id', $sessionId)->where('status', 'closed')->first();
        if ($s === null) {
            return null;
        }
        $direction = in_array((string) $s->site_id, array_column($this->access->sites($userId, Permissions::CASH_GAP_VIEW), 'id'), true);
        if (! $direction && (string) $s->closed_by !== $userId) {
            return null;
        }
        $operators = DB::table('sales')->where('session_id', $sessionId)->where('status', 'completed')->whereNotNull('mobile_operator')
            ->groupBy('mobile_operator')->orderBy('mobile_operator')->selectRaw('mobile_operator, SUM(total_amount) AS total')->get();
        /** @var array<int|string, int> $pieces */
        $pieces = json_decode((string) ($s->counted_detail ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        return $this->base($s, $this->names([$s])) + [
            'sales_count' => (int) $s->sales_count, 'cancelled_count' => (int) $s->cancelled_count,
            'sales_amount' => (int) $s->cash_total + (int) $s->mobile_total, 'cash_sales' => (int) $s->cash_total, 'mobile_sales' => (int) $s->mobile_total,
            'operators' => array_values($operators->map(fn (stdClass $o) => ['label' => MobileOperator::from((string) $o->mobile_operator)->label(), 'total' => (int) $o->total])->all()),
            'counted_amount' => (int) $s->counted_amount,
            'counted' => array_values(array_map(
                fn (int $d) => ['denomination' => $d, 'count' => (int) $pieces[$d]], array_filter(CashCount::DENOMINATIONS, fn (int $d) => isset($pieces[$d])),
            )),
        ] + ($direction ? ['expected_amount' => (int) $s->expected_amount, 'gap_amount' => (int) $s->gap_amount] : []);
    }

    /**
     * @param  list<stdClass>  $sessions
     * @return array<string, string>
     */
    private function names(array $sessions): array
    {
        return $this->accounts->names(array_values(array_unique(array_filter([...array_column($sessions, 'cashier_id'), ...array_column($sessions, 'closed_by')]))));
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function base(stdClass $s, array $names): array
    {
        $iso = fn (?string $date) => $date === null ? null : CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();
        $site = $this->sites->find((string) $s->site_id);

        return [
            'id' => (string) $s->id, 'number' => (string) $s->number, 'status' => (string) $s->status,
            'site' => $site === null ? '' : "{$site['code']} · {$site['name']}",
            'cashier' => $names[(string) $s->cashier_id] ?? null,
            'opened_at' => $iso((string) $s->opened_at), 'closed_at' => $iso($s->closed_at),
            'opening_amount' => (int) $s->opening_amount,
            // Seulement si une autre personne a clôturé.
            'closed_by' => $s->close_reason === null ? null : ($names[(string) $s->closed_by] ?? null), 'close_reason' => $s->close_reason,
        ];
    }
}
