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

    /** @return list<ProductStockInfo> produits finis actifs, par code */
    public function finishedProducts(): array;

    /**
     * Coût actuel d'une unité de stock, en FCFA : coût de référence d'une matière,
     * coût de la recette d'un produit fini. Les produits sans coût sont absents.
     *
     * @param  list<string>  $productIds
     * @return array<string, string> id => montant décimal
     */
    public function unitCosts(array $productIds): array;
}
