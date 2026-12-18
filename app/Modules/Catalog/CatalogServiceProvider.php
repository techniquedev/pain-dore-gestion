<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\Modules\Catalog\Application\ProductUsages;
use App\Modules\Catalog\Infrastructure\DatabaseProductLookup;
use App\Modules\Catalog\Infrastructure\DatabaseProductPrices;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use App\Modules\Shared\Infrastructure\ModuleServiceProvider;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function register(): void
    {
        $this->app->singleton(ProductLookup::class, DatabaseProductLookup::class);
        $this->app->singleton(ProductPrices::class, DatabaseProductPrices::class);
        $this->app->when(ProductUsages::class)->needs('$modules')->giveTagged(ProductUsage::TAG);
    }
}
