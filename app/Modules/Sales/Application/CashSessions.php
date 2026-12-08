<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Sessions de caisse. La direction reçoit les clôtures complètes (ventes, attendu, écart) ;
 * qui tient une caisse ne reçoit que son fond et le total qu'il a compté (RG-10).
 */
final class CashSessions
{
    private const LIMIT = 100;

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /** @return list<array<string, mixed>> sessions des sites dont l'utilisateur voit les écarts */
    public function all(string $userId): array
    {
        $rows = DB::table('cash_sessions')->whereIn('site_id', array_column($this->access->sites($userId, Permissions::CASH_GAP_VIEW), 'id'))
            ->orderByDesc('opened_at')->orderByDesc('number')->limit(self::LIMIT)->get();
        $names = $this->accounts->names(array_values(array_unique($rows->map(fn (stdClass $s) => (string) $s->cashier_id)->all())));
        $int = fn (mixed $v) => $v === null ? null : (int) $v;

        return array_values($rows->map(fn (stdClass $s) => $this->base($s) + [
            'cashier' => $names[(string) $s->cashier_id] ?? null,
            'sales_count' => $int($s->sales_count), 'cancelled_count' => $int($s->cancelled_count),
            'cash_total' => $int($s->cash_total), 'mobile_total' => $int($s->mobile_total),
            'expected_amount' => $int($s->expected_amount), 'gap_amount' => $int($s->gap_amount),
        ])->all());
    }

    /** @return list<array<string, mixed>> ses propres sessions, sans aucun total de vente */
    public function mine(string $userId): array
    {
        return array_values(DB::table('cash_sessions')->where('cashier_id', $userId)->orderByDesc('opened_at')->orderByDesc('number')
            ->limit(self::LIMIT)->get()->map(fn (stdClass $s) => $this->base($s))->all());
    }

    /** @return array<string, mixed> */
    private function base(stdClass $s): array
    {
        $iso = fn (?string $date) => $date === null ? null : CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();
        $site = $this->sites->find((string) $s->site_id);

        return [
            'id' => (string) $s->id, 'number' => (string) $s->number, 'status' => (string) $s->status,
            'site' => $site === null ? '' : "{$site['code']} · {$site['name']}",
            'opened_at' => $iso((string) $s->opened_at), 'closed_at' => $iso($s->closed_at),
            'opening_amount' => (int) $s->opening_amount, 'counted_amount' => $s->counted_amount === null ? null : (int) $s->counted_amount,
        ];
    }
}
