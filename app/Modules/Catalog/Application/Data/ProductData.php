<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Data;

/** Nouveau produit. Son code est attribué par le système, son stock commence à 0. */
final class ProductData
{
    public function __construct(
        public readonly string $type,                // finished|raw
        public readonly string $stockUnitId,
        public readonly ProductSheet $sheet,
        // Direction seulement (catalog.price.update), montants en FCFA.
        public readonly ?int $retailPrice = null,    // produit fini
        public readonly ?int $wholesalePrice = null, // produit fini
        public readonly ?int $referenceCost = null,  // matière, par unité d'achat
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input, ?string $photoPath = null): self
    {
        $amount = fn (string $key) => isset($input[$key]) ? (int) $input[$key] : null;

        return new self(
            type: (string) $input['type'],
            stockUnitId: (string) $input['stock_unit_id'],
            sheet: ProductSheet::fromArray($input, $photoPath),
            retailPrice: $amount('retail_price'),
            wholesalePrice: $amount('wholesale_price'),
            referenceCost: $amount('reference_cost'),
        );
    }

    public function hasPrices(): bool
    {
        return $this->retailPrice !== null || $this->wholesalePrice !== null || $this->referenceCost !== null;
    }
}
