<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

use App\Modules\Inventory\Domain\MovementType;

/**
 * Une ligne de mouvement. Pour In/Out/Transfer, $quantity est positive et le
 * signe vient du type. Pour Adjustment/Count, $quantity est signée.
 * Quantité en chaîne décimale, dans l'unité de stock du produit ($unit = 'stock')
 * ou dans son unité d'achat ($unit = 'purchase', convertie par l'Action).
 */
final class MovementLine
{
    public const UNIT_STOCK = 'stock';

    public const UNIT_PURCHASE = 'purchase';

    public function __construct(
        public readonly string $warehouseId,
        public readonly string $productId,
        public readonly MovementType $type,
        public readonly string $quantity,
        public readonly ?string $reason = null,
        public readonly string $unit = self::UNIT_STOCK,
    ) {}
}
