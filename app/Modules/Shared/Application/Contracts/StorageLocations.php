<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Lieux de stock des sites (table warehouses, module Inventory) pour les autres modules.
 * Identity les affiche et les crée avec le site, Catalog vérifie qu'un emplacement est vide
 * avant de le retirer d'une fiche produit ; aucun des deux ne lit la table d'Inventory.
 */
interface StorageLocations
{
    /**
     * Clé : UUID du site ; valeur : ses lieux de stock triés par code, sans ceux de l'ancienne organisation.
     *
     * @param  list<string>  $siteIds  UUID des sites voulus
     * @return array<string, list<array{id: string, code: string, name: string, type: string, type_label: string, is_active: bool}>>
     */
    public function bySite(array $siteIds): array;

    /**
     * Met les lieux de stock d'un site en accord avec sa fiche : trois emplacements, magasin général
     * sur le site principal, un atelier par ligne de production cochée. À appeler dans la transaction de l'Action.
     *
     * @param  bool  $main  site principal : il porte le magasin général
     * @param  bool  $stocked  faux : bureau sans stock ni production, aucun lieu n'est créé
     * @param  list<string>  $lines  bakery, pastry, dairy
     */
    public function arrange(?string $actorId, string $siteId, string $siteCode, bool $main, bool $stocked, array $lines): void;

    /**
     * Emplacements où ce produit a encore du stock, ou vers lesquels une livraison est en cours.
     *
     * @param  list<string>  $locations  valeurs de StockLocation
     * @return list<string>
     */
    public function inUse(string $productId, array $locations): array;
}
