<?php

declare(strict_types=1);

namespace App\Modules\Production;

use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Infrastructure\Console\CheckConsumptionCommand;
use App\Modules\Production\Infrastructure\ProductionProductUsage;
use App\Modules\Shared\Application\Contracts\BatchAccess;
use App\Modules\Shared\Application\Contracts\CashTolerance;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class ProductionServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->tag(ProductionProductUsage::class, ProductUsage::TAG);
        $this->app->bind(CashTolerance::class, Thresholds::class);
        $this->app->bind(BatchAccess::class, Batches::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([CheckConsumptionCommand::class]);
        }

        // Fin de journée, là où les bons et les lots reçoivent leur numéro : le central.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('pain_dore.role') === 'central' || config('pain_dore.site_id') === null) {
                $schedule->command('production:check-consumption')->dailyAt('23:30')
                    ->timezone((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->withoutOverlapping();
            }
        });
    }
}
