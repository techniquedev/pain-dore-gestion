<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Inventory\Application\DatabaseAlertBook;
use App\Modules\Inventory\Application\DatabaseExpiryAlerts;
use App\Modules\Inventory\Infrastructure\Console\VerifyInventoryCommand;
use App\Modules\Inventory\Infrastructure\DatabaseSalesStock;
use App\Modules\Inventory\Infrastructure\DatabaseStorageLocations;
use App\Modules\Inventory\Infrastructure\DatabaseWorkshopStock;
use App\Modules\Inventory\Infrastructure\InventoryProductUsage;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ExpiryAlerts;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use App\Modules\Shared\Application\Contracts\SalesStock;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

final class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->tag(InventoryProductUsage::class, ProductUsage::TAG);
        $this->app->singleton(StorageLocations::class, DatabaseStorageLocations::class);
        $this->app->bind(WorkshopStock::class, DatabaseWorkshopStock::class);
        $this->app->bind(SalesStock::class, DatabaseSalesStock::class);
        $this->app->bind(AlertBook::class, DatabaseAlertBook::class);
        $this->app->bind(ExpiryAlerts::class, DatabaseExpiryAlerts::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyInventoryCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // Sur le central comme sur les sites : le central porte le stock de tous les sites.
            $schedule->command('inventory:verify')->dailyAt('02:30')->withoutOverlapping();
        });
    }
}
