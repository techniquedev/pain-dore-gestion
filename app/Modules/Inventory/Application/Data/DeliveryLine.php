<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

/** Ligne d'un nouveau bon : produit, quantité demandée et, pour une sortie vers un atelier, lot choisi (stock_lots). */
final class DeliveryLine
{
    public function __construct(
        public readonly string $productId,
        public readonly string $quantity,
        public readonly string $unit = MovementLine::UNIT_STOCK,
        public readonly ?string $lotId = null,
    ) {}
}
