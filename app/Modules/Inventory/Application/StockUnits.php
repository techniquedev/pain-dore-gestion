<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Quantity;

/** Conversion des quantités saisies vers l'unité de stock, et affichage dans les messages. */
final class StockUnits
{
    /** Quantité saisie en unité de stock ou d'achat, convertie exactement en unité de stock. */
    public static function toStock(string $quantity, string $unit, ProductStockInfo $info): Quantity
    {
        return $info->toStock($quantity, $unit);
    }

    /** « 15 kg », « 2,5 kg », « 12 unités ». */
    public static function display(Quantity $quantity, ProductStockInfo $info): string
    {
        return $info->display($quantity->toDecimal());
    }
}
