<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Prix de vente du Catalogue, pour la Caisse. Implémentée par Catalog. */
interface ProductPrices
{
    /** @return array<string, int> produit => prix détail en vigueur, en FCFA ; un produit sans prix est absent */
    public function retail(): array;
}
