<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Modules\Sales\Infrastructure\SalesProductUsage;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;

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
}
