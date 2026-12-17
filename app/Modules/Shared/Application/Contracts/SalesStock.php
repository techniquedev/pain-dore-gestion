<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Stock des points de vente, pour la Caisse. Implémentée par Inventory. */
interface SalesStock
{
    /**
     * Parmi ces sites, ceux qui ont au moins un des trois emplacements : une caisse peut y ouvrir.
     *
     * @param  list<string>  $siteIds
     * @return list<string>
     */
    public function sellingSites(array $siteIds): array;

    /**
     * Stock vendable d'un site : somme des emplacements autorisés par la fiche de chaque produit, hors lots périmés.
     *
     * @return array<string, string> produit => quantité (positives seulement)
     */
    public function sellable(string $siteId): array;

    /**
     * Sort les articles d'une vente, tous ou aucun : de l'emplacement principal de chaque produit d'abord,
     * puis de ses autres emplacements autorisés sur ce site. Dans chaque emplacement, les dates limites les plus proches partent
     * d'abord ; un lot périmé ou un stock insuffisant est refusé, même pour un produit dont le
     * stock peut être négatif.
     *
     * @param  array<string, int>  $quantities  produit => pièces
     * @param  array{type: string, id: string}  $reference
     */
    public function sell(string $actorId, string $permission, string $siteId, array $quantities, string $reason, array $reference): void;

    /**
     * Contre-mouvements d'une vente : mêmes quantités, dans les mêmes lots.
     *
     * @param  array{type: string, id: string}  $reference  celle de la vente
     */
    public function restore(string $actorId, string $permission, string $reason, array $reference): void;
}
