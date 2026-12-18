<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Domain\BlockReason;
use App\Modules\Sales\Domain\CashCount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Caisses bloquées et leur historique. Le contrôleur voit tout de son site, la direction de tous les sites.
 * Un vendeur sait seulement que la caisse de son site est bloquée, et ce qu'il doit encore expliquer.
 */
final class CashBlocks
{
    private const LIMIT = 200;

    public function __construct(
        private readonly SalesAccess $access,
        private readonly Accounts $accounts,
        private readonly Sites $sites,
    ) {}

    /** @return list<array<string, mixed>> caisses bloquées d'abord, puis les déblocages les plus récents */
    public function list(string $userId, ?string $site = null): array
    {
        $releases = $this->siteIds($userId, Permissions::CASH_BLOCK_RELEASE);
        $rows = $this->query()->whereIn('b.site_id', $this->siteIds($userId, Permissions::CASH_BLOCK_VIEW))
            ->when($site, fn (Builder $q) => $q->where('b.site_id', $site))
            ->orderByRaw('CASE WHEN b.released_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('b.blocked_at')->orderByDesc('c.number')->limit(self::LIMIT)
            ->get(['b.*', 'c.number', 'c.cashier_id', 'c.close_reason']);
        $names = $this->accounts->names(array_values(array_unique(array_map(strval(...), array_filter(
            [...$rows->pluck('cashier_id')->all(), ...$rows->pluck('counted_by')->all(), ...$rows->pluck('released_by')->all()],
        )))));

        return array_values($rows->map(function (stdClass $b) use ($userId, $releases, $names) {
            /** @var array<int|string, int> $pieces */
            $pieces = json_decode((string) $b->counted_detail, true, 512, JSON_THROW_ON_ERROR);
            $mine = in_array($userId, [(string) $b->cashier_id, (string) $b->counted_by], true);
            $explained = $b->explanation_kind !== null;

            return [
                'id' => (string) $b->session_id, 'number' => (string) $b->number, 'site' => $this->site((string) $b->site_id),
                'cashier' => $names[(string) $b->cashier_id] ?? null,
                'counted_by' => $names[(string) $b->counted_by] ?? null, 'close_reason' => $b->close_reason,
                'blocked_at' => self::iso((string) $b->blocked_at),
                'expected_amount' => (int) $b->expected_amount, 'counted_amount' => (int) $b->counted_amount, 'gap_amount' => (int) $b->gap_amount,
                'counted' => CashCount::rows($pieces),
                'explanation' => $explained ? [
                    'kind' => BlockReason::from((string) $b->explanation_kind)->label(), 'text' => (string) $b->explanation, 'at' => self::iso((string) $b->explained_at),
                ] : null,
                'report' => $b->released_at === null ? null : [
                    'cause' => (string) $b->report_cause, 'resolution' => (string) $b->report_resolution,
                    'final_amount' => (int) $b->final_amount, 'gap_amount' => (int) $b->final_amount - (int) $b->expected_amount,
                    'by' => $names[(string) $b->released_by] ?? null, 'at' => self::iso((string) $b->released_at),
                ],
                'can_release' => $b->released_at === null && ! $mine && in_array((string) $b->site_id, $releases, true)
                    && ($explained || ! $this->accounts->isActive((string) $b->counted_by)),
            ];
        })->all());
    }

    /** Caisses à débloquer par le contrôleur, pour l'accueil. */
    public function toRelease(string $userId): int
    {
        return DB::table('cash_blocks')->whereNull('released_at')->whereIn('site_id', $this->siteIds($userId, Permissions::CASH_BLOCK_RELEASE))->count();
    }

    /**
     * Pour l'écran Caisse : caisses bloquées des sites où l'utilisateur vend.
     *
     * @return list<array{id: string, number: string, site_id: string, site: string, blocked_at: string, mine: bool, to_explain: bool, counted_amount?: int}>
     */
    public function forSeller(string $userId): array
    {
        return $this->notices($userId, $this->query()->whereIn('b.site_id', $this->siteIds($userId, Permissions::SALE_CREATE)));
    }

    /**
     * Comptages de l'utilisateur qui ont bloqué une caisse et qu'il n'a pas encore expliqués.
     *
     * @return list<array{id: string, number: string, site_id: string, site: string, blocked_at: string, mine: bool, to_explain: bool, counted_amount?: int}>
     */
    public function toExplain(string $userId): array
    {
        return $this->notices($userId, $this->query()->where('b.counted_by', $userId)->whereNull('b.explanation_kind'));
    }

    /** @return list<array{id: string, number: string, site_id: string, site: string, blocked_at: string, mine: bool, to_explain: bool, counted_amount?: int}> sans attendu ni écart ; le comptage pour son auteur seulement */
    private function notices(string $userId, Builder $query): array
    {
        return array_values($query->whereNull('b.released_at')->orderBy('b.blocked_at')->get(['b.*', 'c.number'])->map(function (stdClass $b) use ($userId) {
            $mine = (string) $b->counted_by === $userId;

            return [
                'id' => (string) $b->session_id, 'number' => (string) $b->number,
                'site_id' => (string) $b->site_id, 'site' => $this->site((string) $b->site_id), 'blocked_at' => self::iso((string) $b->blocked_at),
                'mine' => $mine, 'to_explain' => $mine && $b->explanation_kind === null,
            ] + ($mine ? ['counted_amount' => (int) $b->counted_amount] : []);
        })->all());
    }

    private function query(): Builder
    {
        return DB::table('cash_blocks as b')->join('cash_sessions as c', 'c.id', '=', 'b.session_id');
    }

    /** @return list<string> */
    private function siteIds(string $userId, string $permission): array
    {
        return array_column($this->access->sites($userId, $permission), 'id');
    }

    private function site(string $id): string
    {
        $site = $this->sites->find($id);

        return $site === null ? '' : "{$site['code']} · {$site['name']}";
    }

    private static function iso(string $date): string
    {
        return CarbonImmutable::parse($date, 'UTC')->toIso8601ZuluString();
    }
}
