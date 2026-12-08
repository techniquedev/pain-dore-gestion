<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Shared\Application\Contracts\CashTolerance;
use App\Modules\Shared\Domain\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Seuils de contrôle de la production, et tolérance d'écart de caisse (réglée au même endroit). Ordre : valeur du site, valeur globale,
 * valeur par défaut (config/pain_dore.php).
 */
final class Thresholds implements CashTolerance
{
    public const KEYS = ['min_eps_per_bag', 'max_scrap_percent', 'max_recipe_gap_percent', 'max_consumption_gap_percent', 'max_cash_gap'];

    /** @return array{min_eps_per_bag: string, max_scrap_percent: string, max_recipe_gap_percent: string, max_consumption_gap_percent: string, max_cash_gap: string} */
    public function for(?string $siteId): array
    {
        $own = $siteId === null ? [] : $this->row($siteId);
        $global = $this->row(null);
        $default = (array) config('pain_dore.production');
        $value = fn (string $key) => Decimal::trim((string) ($own[$key] ?? $global[$key] ?? $default[$key === 'min_eps_per_bag' ? 'min_eps_per_batch' : $key]));

        return [
            'min_eps_per_bag' => $value('min_eps_per_bag'),
            'max_scrap_percent' => $value('max_scrap_percent'),
            'max_recipe_gap_percent' => $value('max_recipe_gap_percent'),
            'max_consumption_gap_percent' => $value('max_consumption_gap_percent'),
            'max_cash_gap' => $value('max_cash_gap'),
        ];
    }

    public function maxCashGap(string $siteId): int
    {
        return (int) $this->for($siteId)['max_cash_gap'];
    }

    /** @return array<string, string|null> valeurs propres à un site, ou globales (null) */
    public function row(?string $siteId): array
    {
        $row = DB::table('production_thresholds')->when($siteId === null, fn ($q) => $q->whereNull('site_id'), fn ($q) => $q->where('site_id', $siteId))->first(self::KEYS);

        return array_map(fn ($v) => $v === null ? null : Decimal::trim((string) $v), $row === null ? array_fill_keys(self::KEYS, null) : (array) $row);
    }
}
