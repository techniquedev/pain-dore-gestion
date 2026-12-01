<?php

declare(strict_types=1);

namespace App\Modules\Shared;

use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentSite::class, fn () => new CurrentSite(
            (string) config('pain_dore.role', 'site'),
            config('pain_dore.site_id') ?: null,
        ));
    }

    public function boot(): void
    {
        $this->registerBlueprintMacros();

        // Écran Inertia ou formulaire : retour à la page avec le message (clé « action ») ;
        // API JSON : 422 avec le message.
        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)
            ->renderable(fn (BusinessRuleViolation $e, Request $request) => $request->expectsJson() && ! $request->hasHeader('X-Inertia')
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput($request->except(['password', 'password_confirmation', 'pin']))->withErrors(['action' => $e->getMessage()]));
    }

    /**
     * Conventions communes à toutes les tables (document d'architecture) :
     *   $table->uuidPrimary();                       id BINARY(16)
     *   $table->uuidRef('product_id');               BINARY(16) NOT NULL
     *   $table->commonColumns(siteScoped: true);     site_id, version, created_at, updated_at, created_by
     */
    private function registerBlueprintMacros(): void
    {
        Blueprint::macro('uuidPrimary', function (string $column = 'id') {
            /** @var Blueprint $this */
            $this->binary($column, 16, fixed: true)->primary();
        });

        Blueprint::macro('uuidRef', function (string $column) {
            /** @var Blueprint $this */
            return $this->binary($column, 16, fixed: true);
        });

        Blueprint::macro('commonColumns', function (bool $siteScoped = true, bool $softDeletes = false, bool $nullableSite = false) {
            /** @var Blueprint $this */
            if ($siteScoped) {
                $site = $this->binary('site_id', 16, fixed: true);
                if ($nullableSite) {
                    $site->nullable();
                }
                $this->index('site_id');
            }
            $this->unsignedInteger('version')->default(1);
            $this->dateTime('created_at', 6)->nullable();
            $this->dateTime('updated_at', 6)->nullable();
            $this->binary('created_by', 16, fixed: true)->nullable();
            if ($softDeletes) {
                $this->dateTime('deleted_at', 6)->nullable();
            }
        });
    }
}
