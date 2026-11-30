<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Interface publique du Catalogue pour les autres modules (Inventory,
 * Production, Caisse...). Implémentée par le module Catalog.
 */
interface ProductLookup
{
    public function stockInfo(string $productId): ?ProductStockInfo;
}
