<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Modules\Shared\Infrastructure\ModuleServiceProvider;

final class SalesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }
}
