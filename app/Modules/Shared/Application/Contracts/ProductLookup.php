<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

use DateTimeInterface;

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

    /** @return list<string> toutes les matières premières, inactives comprises (historiques) */
    public function rawMaterialIds(): array;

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

    /**
     * Coût d'une unité de stock à plusieurs instants, d'après l'historique des coûts de
     * référence. Produit fini : recette actuelle, aux coûts des matières à cet instant.
     *
     * @param  array<string, DateTimeInterface>  $instants  clé => instant (le coût en vigueur juste avant)
     * @return array<string, string> clé => montant décimal ; un instant sans coût connu est absent
     */
    public function unitCostsAt(string $productId, array $instants): array;

    /**
     * Matières théoriques d'une production d'après les recettes actuelles, en unité de
     * stock. Null si un des produits n'a pas de recette.
     *
     * @param  array<string, int>  $pieces  produit => pièces
     * @return array<string, string>|null matière => quantité
     */
    public function recipeNeeds(array $pieces): ?array;
}
