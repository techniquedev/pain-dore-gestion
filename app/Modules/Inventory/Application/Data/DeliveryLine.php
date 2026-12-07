<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

/** Ligne d'un nouveau bon de livraison : produit et quantité demandée. */
final class DeliveryLine
{
    public function __construct(
        public readonly string $productId,
        public readonly string $quantity,
        public readonly string $unit = MovementLine::UNIT_STOCK,
    ) {}
}
