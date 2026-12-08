<?php

declare(strict_types=1);

namespace App\Modules\Production\Infrastructure\Console;

use App\Modules\Production\Application\ConsumptionControl;
use App\Modules\Shared\Application\Contracts\ExpiryAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Contrôles de fin de journée, rejouables sans créer d'alerte en double : consommation (US-20 critère 3) et péremptions à J-2 et J-1. */
final class CheckConsumptionCommand extends Command
{
    protected $signature = 'production:check-consumption {--date= : jour à contrôler (AAAA-MM-JJ), aujourd’hui par défaut}';

    protected $description = 'Compare, par atelier, les matières sorties du magasin et les matières déclarées consommées, et signale les lots proches de leur date limite';

    public function handle(ConsumptionControl $control, ExpiryAlerts $expiries): int
    {
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
        $date = $this->option('date');
        $day = is_string($date) && $date !== '' ? CarbonImmutable::parse($date, $tz) : CarbonImmutable::now($tz);
        $alerts = $control->run($day);
        $this->info("Contrôle du {$day->format('d/m/Y')} : {$alerts} alerte(s) ouverte(s).");
        $this->info("Péremptions à J-2 et J-1 : {$expiries->open($day)} alerte(s) ouverte(s).");

        return self::SUCCESS;
    }
}
