<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/** Lots de production qu'un utilisateur peut ouvrir. Implémenté par Production, lu par les alertes d'Inventory. */
interface BatchAccess
{
    /**
     * @param  list<string>  $batchIds
     * @return list<string> ceux dont l'utilisateur voit la fiche
     */
    public function readable(string $userId, array $batchIds): array;
}
