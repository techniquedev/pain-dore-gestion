<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure;

use Illuminate\Support\ServiceProvider;

/** Base des providers de module : charge migrations et routes du module. */
abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract protected function modulePath(): string;

    public function boot(): void
    {
        $this->loadMigrationsFrom($this->modulePath().'/Database/migrations');

        $routes = $this->modulePath().'/Http/routes.php';
        if (is_file($routes)) {
            $this->loadRoutesFrom($routes);
        }
    }
}
