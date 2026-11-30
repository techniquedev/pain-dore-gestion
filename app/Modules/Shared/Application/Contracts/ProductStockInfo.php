<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

final class ProductStockInfo
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $type,
        public readonly bool $isActive,
        public readonly bool $allowNegativeStock,
        public readonly string $alertThreshold,
        public readonly string $stockUnitCode,
    ) {
    }
}
