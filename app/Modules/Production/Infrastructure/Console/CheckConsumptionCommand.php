<?php

declare(strict_types=1);

namespace App\Modules\Production\Infrastructure\Console;

use App\Modules\Production\Application\ConsumptionControl;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** US-20 critère 3 : contrôle de fin de journée, rejouable sans créer d'alerte en double. */
final class CheckConsumptionCommand extends Command
{
    protected $signature = 'production:check-consumption {--date= : jour à contrôler (AAAA-MM-JJ), aujourd’hui par défaut}';

    protected $description = 'Compare, par atelier, les matières sorties du magasin et les matières déclarées consommées';

    public function handle(ConsumptionControl $control): int
    {
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
        $date = $this->option('date');
        $day = is_string($date) && $date !== '' ? CarbonImmutable::parse($date, $tz) : CarbonImmutable::now($tz);
        $alerts = $control->run($day);
        $this->info("Contrôle du {$day->format('d/m/Y')} : {$alerts} alerte(s) ouverte(s).");

        return self::SUCCESS;
    }
}
