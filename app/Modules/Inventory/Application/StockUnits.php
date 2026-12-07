<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Quantity;
use InvalidArgumentException;

/** Conversion des quantités saisies vers l'unité de stock, et affichage dans les messages. */
final class StockUnits
{
    /** Quantité saisie en unité de stock ou d'achat, convertie exactement en unité de stock. */
    public static function toStock(string $quantity, string $unit, ProductStockInfo $info): Quantity
    {
        try {
            $value = Decimal::normalize($quantity);
            if ($unit !== MovementLine::UNIT_STOCK) {
                if ($unit !== MovementLine::UNIT_PURCHASE || $info->purchaseFactor === null) {
                    throw new BusinessRuleViolation("{$info->name} n’a pas d’unité d’achat : saisir la quantité en {$info->stockUnitCode}.");
                }
                $value = Decimal::round(Decimal::mul($value, $info->purchaseFactor), 3);
            }

            return Quantity::of($value, 'stock');
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation("Quantité invalide pour {$info->name} (3 décimales au plus).");
        }
    }

    /** « 15 kg », « 2,5 kg », « 12 unités ». */
    public static function display(Quantity $quantity, ProductStockInfo $info): string
    {
        $value = Decimal::trim($quantity->toDecimal());
        $unit = Decimal::compare(ltrim($value, '-'), '2') >= 0 ? $info->stockUnitPlural : $info->stockUnitShort;

        return str_replace('.', ',', $value).' '.($unit !== '' ? $unit : $info->stockUnitCode);
    }
}
