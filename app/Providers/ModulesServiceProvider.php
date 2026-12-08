<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/** Enregistre les modules métier. Ajouter ici Orders... */
final class ModulesServiceProvider extends ServiceProvider
{
    /** @var list<class-string<ServiceProvider>> */
    private array $modules = [
        \App\Modules\Shared\SharedServiceProvider::class,
        \App\Modules\Identity\IdentityServiceProvider::class,
        \App\Modules\Catalog\CatalogServiceProvider::class,
        \App\Modules\Inventory\InventoryServiceProvider::class,
        \App\Modules\Production\ProductionServiceProvider::class,
        \App\Modules\Sales\SalesServiceProvider::class,
        \App\Modules\Sync\SyncServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->modules as $module) {
            $this->app->register($module);
        }
    }
}
