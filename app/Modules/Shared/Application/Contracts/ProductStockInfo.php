<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Ce qu'un autre module (Inventory…) peut savoir d'un produit, sans lire les tables du Catalogue.
 * Quantités et facteurs en chaînes décimales, montants en FCFA entiers.
 */
final class ProductStockInfo
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $type,
        public readonly bool $isActive,
        public readonly bool $allowNegativeStock,
        public readonly string $alertThreshold,           // minimum, en unité de stock
        public readonly string $stockUnitCode,
        public readonly string $sku = '',
        public readonly string $stockUnitShort = '',      // « kg », « unité »
        public readonly string $stockUnitPlural = '',     // « kg », « unités »
        public readonly ?string $purchaseUnitLabel = null, // « Sac de 50 kg »
        public readonly ?string $purchaseUnitShort = null, // « sac »
        public readonly ?string $purchaseUnitPlural = null, // « sacs »
        public readonly ?string $purchaseFactor = null,   // unités de stock par unité d'achat : « 50 »
        public readonly ?int $referenceCost = null,       // FCFA par unité d'achat (ou de stock sans unité d'achat)
        public readonly bool $isPerishable = false,       // lot et DLC demandés à la réception
    ) {}
}
