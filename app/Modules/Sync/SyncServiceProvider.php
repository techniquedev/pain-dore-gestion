<?php

declare(strict_types=1);

namespace App\Modules\Sync;

use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;
use App\Modules\Sync\Infrastructure\DatabaseOutbox;

/**
 * Lot actuel : outbox transactionnelle + tables.
 * Lot suivant (voir README) : push par lots de 500 signés HMAC, inbox
 * idempotente sur le central, pull par curseur, écran des conflits.
 */
final class SyncServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->singleton(Outbox::class, DatabaseOutbox::class);
    }
}
