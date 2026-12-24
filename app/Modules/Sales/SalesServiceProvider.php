<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Modules\Sales\Infrastructure\Console\VerifySalesCommand;
use App\Modules\Sales\Infrastructure\SalesProductUsage;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class SalesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->tag(SalesProductUsage::class, ProductUsage::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([VerifySalesCommand::class]);
        }

        // Sur le central comme sur les sites : chaque serveur contrôle les données qu'il porte.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('sales:verify')->dailyAt('02:40')->withoutOverlapping();
        });
    }
}
