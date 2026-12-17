<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Stock des points de vente, pour la Caisse. Implémentée par Inventory. */
interface SalesStock
{
    /**
     * Les trois emplacements de chaque site, par code : une caisse vend le stock d'un seul.
     *
     * @param  list<string>  $siteIds
     * @return list<array{id: string, code: string, name: string, site_id: string}>
     */
    public function locations(array $siteIds): array;

    /** @return array<string, string> produit => quantité vendable : en stock, hors lots périmés (positives seulement) */
    public function sellable(string $warehouseId): array;

    /**
     * Sort les articles d'une vente, tous ou aucun. Les dates limites les plus proches partent
     * d'abord ; un lot périmé ou un stock insuffisant est refusé, même pour un produit dont le
     * stock peut être négatif.
     *
     * @param  array<string, int>  $quantities  produit => pièces
     * @param  array{type: string, id: string}  $reference
     */
    public function sell(string $actorId, string $permission, string $warehouseId, array $quantities, string $reason, array $reference): void;

    /**
     * Contre-mouvements d'une vente : mêmes quantités, dans les mêmes lots.
     *
     * @param  array{type: string, id: string}  $reference  celle de la vente
     */
    public function restore(string $actorId, string $permission, string $reason, array $reference): void;
}
