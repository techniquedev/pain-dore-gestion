<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

use App\Modules\Inventory\Domain\MovementType;

/**
 * Une ligne de mouvement. Pour In/Out/Transfer, $quantity est positive et le
 * signe vient du type. Pour Adjustment/Count, $quantity est signée.
 * Quantité en chaîne décimale, dans l'unité de stock du produit ($unit = 'stock')
 * ou dans son unité d'achat ($unit = 'purchase', convertie par l'Action).
 *
 * Lots (US-23) : une entrée peut donner ses lots datés ; une sortie peut désigner le lot
 * à prendre en premier, sinon la date limite la plus proche part d'abord.
 * Toute sortie (livraison, atelier, production, vente) refuse les lots périmés, sauf un
 * rebut ($scrap), qui exige un motif.
 * $withoutLot (abîmés d'un article reçu sans lot) : la sortie ne touche aucun lot daté.
 * $neverNegative (vente) : refuse un stock négatif même si le produit l'autorise.
 */
final class MovementLine
{
    public const UNIT_STOCK = 'stock';

    public const UNIT_PURCHASE = 'purchase';

    /**
     * @param  list<array{lot_number: string, expires_on: string, quantity: string}>  $lots  entrée seulement, en unité de stock
     * @param  array{lot_number: string, expires_on: string}|null  $firstLot  sortie seulement
     */
    public function __construct(
        public readonly string $warehouseId,
        public readonly string $productId,
        public readonly MovementType $type,
        public readonly string $quantity,
        public readonly ?string $reason = null,
        public readonly string $unit = self::UNIT_STOCK,
        public readonly array $lots = [],
        public readonly ?array $firstLot = null,
        public readonly bool $scrap = false,
        public readonly bool $neverNegative = false,
        public readonly bool $withoutLot = false,
    ) {}
}
