<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Domain\StockLocation;
use InvalidArgumentException;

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
        public readonly ?string $categoryId = null,
        public readonly ?string $category = null,
        public readonly ?string $productionLine = null,   // produit fini : bakery, pastry ou dairy
        public readonly ?string $format = null,
        public readonly ?string $unitWeightGrams = null,
        public readonly ?int $shelfLifeDays = null,
        public readonly bool $isFlour = false,            // comptée en sacs dans le rendement (RG-01)
        /** @var list<string> emplacements autorisés (StockLocation) */
        public readonly array $locations = [StockLocation::BakeryPastry->value],
        public readonly string $mainLocation = StockLocation::BakeryPastry->value,
    ) {}

    /** Refuse un emplacement que la fiche produit n'autorise pas. */
    public function ensureAllowedIn(StockLocation $location): void
    {
        if (! in_array($location->value, $this->locations, true)) {
            $allowed = array_map(fn (string $l) => StockLocation::from($l)->label(), $this->locations);
            throw new BusinessRuleViolation(sprintf('%s n’est pas autorisé dans l’emplacement « %s ». Autorisé : %s (voir la fiche produit).',
                $this->title(), $location->label(), implode(', ', $allowed)));
        }
    }

    /** « Pain standard 150 g ». */
    public function title(): string
    {
        return $this->format === null ? $this->name : "{$this->name} {$this->format}";
    }

    /** Quantité saisie en unité de stock ou d'achat (stock|purchase), convertie exactement en unité de stock. */
    public function toStock(string $quantity, string $unit): Quantity
    {
        try {
            $value = Decimal::normalize($quantity);
            if ($unit !== 'stock') {
                if ($unit !== 'purchase' || $this->purchaseFactor === null) {
                    throw new BusinessRuleViolation("{$this->name} n’a pas d’unité d’achat : saisir la quantité en {$this->stockUnitCode}.");
                }
                $value = Decimal::round(Decimal::mul($value, $this->purchaseFactor), 3);
            }

            return Quantity::of($value, 'stock');
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation("Quantité invalide pour {$this->name} (3 décimales au plus).");
        }
    }

    /** Quantité en unité de stock : « 15 kg », « 2,5 kg », « 12 unités ». */
    public function display(string $quantity): string
    {
        $value = Decimal::trim(Decimal::round($quantity, 3));
        $unit = Decimal::compare(ltrim($value, '-'), '2') >= 0 ? $this->stockUnitPlural : $this->stockUnitShort;

        return str_replace('.', ',', $value).' '.($unit !== '' ? $unit : $this->stockUnitCode);
    }
}
