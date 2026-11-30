<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

use App\Modules\Inventory\Domain\MovementType;

/**
 * Une ligne de mouvement. Pour In/Out/Transfer, $quantity est positive et le
 * signe vient du type. Pour Adjustment/Count, $quantity est signée.
 * Quantité exprimée dans l'unité de stock du produit, en chaîne décimale.
 */
final class MovementLine
{
    public function __construct(
        public readonly string $warehouseId,
        public readonly string $productId,
        public readonly MovementType $type,
        public readonly string $quantity,
        public readonly ?string $reason = null,
    ) {
    }
}
