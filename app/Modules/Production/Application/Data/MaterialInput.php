<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Data;

/** Matière consommée, saisie en unité de stock ou d'achat (stock|purchase). */
final class MaterialInput
{
    public function __construct(
        public readonly string $productId,
        public readonly string $quantity,
        public readonly string $unit = 'stock',
    ) {}
}
