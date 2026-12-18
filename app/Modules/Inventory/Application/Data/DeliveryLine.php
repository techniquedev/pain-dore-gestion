<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

/**
 * Ligne d'un nouveau bon : produit, quantité demandée, lot choisi (stock_lots) pour une sortie vers un
 * atelier ou une mise en rayon, emplacement d'arrivée pour une livraison ou une mise en rayon
 * (StockLocation ; null : le principal).
 */
final class DeliveryLine
{
    public function __construct(
        public readonly string $productId,
        public readonly string $quantity,
        public readonly string $unit = MovementLine::UNIT_STOCK,
        public readonly ?string $lotId = null,
        public readonly ?string $location = null,
    ) {}
}
