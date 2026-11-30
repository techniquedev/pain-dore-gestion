<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Inventory\Infrastructure\Console\VerifyInventoryCommand;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyInventoryCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('pain_dore.role') === 'site') {
                $schedule->command('inventory:verify')->dailyAt('02:30')->withoutOverlapping();
            }
        });
    }
}
