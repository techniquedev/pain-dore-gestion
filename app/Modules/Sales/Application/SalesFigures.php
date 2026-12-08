<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Chiffre d'affaires : total des tickets non annulés, au jour de la vente (heure de
 * Porto-Novo). Réservé à la direction : l'appelant vérifie le droit.
 */
final class SalesFigures
{
    /**
     * @param  list<string>  $siteIds
     * @param  string  $from  premier jour inclus, Y-m-d
     * @param  string  $to  dernier jour inclus, Y-m-d
     * @return array<string, array{turnover: int, tickets: int, cancelled: int}> par site, zéros compris
     */
    public function bySite(array $siteIds, string $from, string $to): array
    {
        [$start, $end] = self::bounds($from, $to);
        $result = array_fill_keys($siteIds, ['turnover' => 0, 'tickets' => 0, 'cancelled' => 0]);
        $rows = DB::table('sales')->whereIn('site_id', $siteIds)->where('sold_at', '>=', $start)->where('sold_at', '<', $end)
            ->groupBy('site_id')->selectRaw("site_id, COALESCE(SUM(total_amount) FILTER (WHERE status = 'completed'), 0) AS turnover,
                COUNT(*) FILTER (WHERE status = 'completed') AS tickets, COUNT(*) FILTER (WHERE status = 'cancelled') AS cancelled")->get();
        foreach ($rows as $r) {
            $result[(string) $r->site_id] = ['turnover' => (int) $r->turnover, 'tickets' => (int) $r->tickets, 'cancelled' => (int) $r->cancelled];
        }

        return $result;
    }

    /** @return array{0: string, 1: string} jours de Porto-Novo en instants UTC : [début, fin[ */
    public static function bounds(string $from, string $to): array
    {
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');

        return [
            CarbonImmutable::parse($from, $tz)->startOfDay()->utc()->format('Y-m-d H:i:s.u'),
            CarbonImmutable::parse($to, $tz)->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s.u'),
        ];
    }
}
