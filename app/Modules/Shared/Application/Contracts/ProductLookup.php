<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Interface publique du Catalogue pour les autres modules (Inventory,
 * Production, Caisse...). Implémentée par le module Catalog.
 * Les autres modules n'écrivent jamais de jointure sur les tables du Catalogue.
 */
interface ProductLookup
{
    public function stockInfo(string $productId): ?ProductStockInfo;

    /**
     * @param  list<string>  $productIds
     * @return array<string, ProductStockInfo> par id (les produits inconnus sont absents)
     */
    public function stockInfos(array $productIds): array;

    /** @return list<ProductStockInfo> matières premières actives, par code */
    public function rawMaterials(): array;
}
