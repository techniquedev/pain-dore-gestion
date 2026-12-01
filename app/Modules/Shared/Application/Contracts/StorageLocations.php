<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Lecture des emplacements de stockage (entrepôts du module Inventory) par site.
 * Permet à Identity d'afficher l'écran « Sites & emplacements » sans dépendre
 * d'Inventory ni lire sa table : Inventory implémente ce contrat.
 */
interface StorageLocations
{
    /**
     * Clé : UUID du site ; valeur : ses emplacements triés par code.
     *
     * @param  list<string>  $siteIds  UUID des sites voulus
     * @return array<string, list<array{id: string, code: string, name: string, type: string, type_label: string, is_active: bool}>>
     */
    public function bySite(array $siteIds): array;

    /** @return list<array{value: string, label: string}> types d'emplacement proposés à la saisie */
    public function types(): array;
}
