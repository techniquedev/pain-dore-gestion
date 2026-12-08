<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

final class MovementResult
{
    /**
     * @param  list<string>  $movementIds
     * @param  array<string, string>  $balances  "warehouseId:productId" => solde décimal
     * @param  list<string>  $belowThreshold  ids produits passés sous leur seuil d'alerte
     * @param  array<int, list<array{lot_number: string, expires_on: string, quantity: string}>>  $lots  lots touchés, par rang de la ligne demandée
     */
    public function __construct(
        public readonly array $movementIds,
        public readonly array $balances,
        public readonly array $belowThreshold,
        public readonly array $lots = [],
    ) {}
}
