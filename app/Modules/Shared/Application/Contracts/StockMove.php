<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Entrée ou sortie de stock demandée par un autre module, quantité positive en unité de stock. */
final class StockMove
{
    public function __construct(
        public readonly string $warehouseId,
        public readonly string $productId,
        public readonly bool $incoming,
        public readonly string $quantity,
        public readonly string $reason,
    ) {}
}
