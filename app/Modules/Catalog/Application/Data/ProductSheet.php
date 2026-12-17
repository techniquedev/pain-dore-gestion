<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Data;

use App\Modules\Shared\Domain\StockLocation;

/** Champs d'une fiche produit, communs à la création et à la modification (aucun prix). */
final class ProductSheet
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $categoryId = null,
        public readonly ?string $description = null,
        public readonly ?string $purchaseUnitId = null,    // unité d'achat existante…
        public readonly ?string $packagingName = null,     // …ou nouveau conditionnement : « carton »
        public readonly ?string $packagingQuantity = null, // unités de stock par conditionnement
        public readonly string $minimum = '0',             // stock minimum, en unité de stock
        public readonly bool $isPerishable = false,
        public readonly ?string $photoPath = null,         // null : photo inchangée
        public readonly ?string $format = null,            // produit fini : 150 g, pot 125 ml
        public readonly ?string $unitWeightGrams = null,   // produit fini : grammage (recette EPS)
        public readonly ?string $recipeCode = null,        // produit fini : fiche technique
        public readonly ?int $shelfLifeDays = null,        // périssable : durée de conservation
        public readonly bool $isFlour = false,             // matière : comptée en sacs dans le rendement (RG-01)
        /** @var list<string> emplacements autorisés (StockLocation) */
        public readonly array $locations = [StockLocation::BakeryPastry->value],
        public readonly string $mainLocation = StockLocation::BakeryPastry->value,   // proposé par défaut partout
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input, ?string $photoPath = null): self
    {
        $optional = fn (string $key) => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;

        return new self(
            name: (string) $input['name'],
            categoryId: $optional('category_id'),
            description: $optional('description'),
            purchaseUnitId: $optional('purchase_unit_id'),
            packagingName: $optional('packaging_name'),
            packagingQuantity: $optional('packaging_quantity'),
            minimum: $optional('minimum') ?? '0',
            isPerishable: (bool) ($input['is_perishable'] ?? false),
            photoPath: $photoPath,
            format: $optional('format'),
            unitWeightGrams: $optional('unit_weight_grams'),
            recipeCode: $optional('recipe_code'),
            shelfLifeDays: $optional('shelf_life_days') === null ? null : (int) $input['shelf_life_days'],
            isFlour: (bool) ($input['is_flour'] ?? false),
            locations: array_values(array_map(strval(...), (array) $input['locations'])),
            mainLocation: (string) $input['main_location'],
        );
    }
}
