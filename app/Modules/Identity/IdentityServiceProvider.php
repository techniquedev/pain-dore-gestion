<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Identity\Infrastructure\Console\CreateAdminCommand;
use App\Modules\Identity\Infrastructure\Console\PilotSiteCommand;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->scoped(PermissionResolver::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdminCommand::class, PilotSiteCommand::class]);
        }

        // Toute permission déclarée est une ability Gate : $this->authorize('inventory.movement.in').
        // Les Policies restent possibles pour des règles liées à un objet précis.
        Gate::before(function (Authenticatable $user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null;
            }

            return $this->app->make(PermissionResolver::class)->has((string) $user->getAuthIdentifier(), $ability) ?: null;
        });
    }
}
