<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Data;

use App\Modules\Shared\Domain\Money;

final class ProductData
{
    public function __construct(
        public readonly string $sku,
        public readonly string $name,
        public readonly string $type,               // finished|raw
        public readonly string $stockUnitId,
        public readonly ?string $categoryId = null,
        public readonly string $alertThreshold = '0',
        public readonly bool $allowNegativeStock = false,
        public readonly ?Money $price = null,       // prix enseigne, produits finis
    ) {
    }

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        return new self(
            sku: (string) $input['sku'],
            name: (string) $input['name'],
            type: (string) $input['type'],
            stockUnitId: (string) $input['stock_unit_id'],
            categoryId: $input['category_id'] ?? null,
            alertThreshold: (string) ($input['alert_threshold'] ?? '0'),
            allowNegativeStock: (bool) ($input['allow_negative_stock'] ?? false),
            price: isset($input['price']) ? Money::fcfa((int) $input['price']) : null,
        );
    }
}
