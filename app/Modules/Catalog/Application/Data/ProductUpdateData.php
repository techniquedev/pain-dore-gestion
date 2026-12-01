<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Data;

final class ProductUpdateData
{
    public function __construct(
        public readonly int $expectedVersion,           // version lue par l'écran (verrouillage optimiste)
        public readonly string $name,
        public readonly ?string $categoryId,
        public readonly ?string $format = null,          // produit fini : 150 g, pot 125 ml
        public readonly ?string $unitWeightGrams = null, // produit fini : grammage (recette EPS)
        public readonly ?string $recipeCode = null,      // produit fini : fiche technique
        public readonly ?string $purchaseUnitId = null,  // matière : unité d'achat
        public readonly string $minimum = '0',           // matière : stock minimum, en unité de stock
        public readonly bool $isActive = true,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        $optional = fn (string $key) => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;

        return new self(
            expectedVersion: (int) $input['version'],
            name: (string) $input['name'],
            categoryId: $optional('category_id'),
            format: $optional('format'),
            unitWeightGrams: $optional('unit_weight_grams'),
            recipeCode: $optional('recipe_code'),
            purchaseUnitId: $optional('purchase_unit_id'),
            minimum: $optional('minimum') ?? '0',
            isActive: (bool) ($input['is_active'] ?? true),
        );
    }
}
