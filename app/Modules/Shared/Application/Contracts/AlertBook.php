<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Ouverture d'une alerte pour la direction (et le gérant pour opening_gap), par tout module métier.
 * Implémentée par Inventory. À appeler dans la transaction de l'Action.
 */
interface AlertBook
{
    /**
     * @param  string|null  $actorId  null : contrôle planifié
     * @param  string  $type  gap, damage, low_yield, scrap_rate, recipe_gap, consumption_gap, expiry_j2, expiry_j1, cash_gap, handover_gap, unissued_consumption, remittance_gap ou opening_gap
     * @param  array{type: string, id: string, number: string}  $subject  bon, lot de production, journée d'atelier, lot en stock, session de caisse ou versement des recettes
     */
    public function open(?string $actorId, string $type, string $severity, string $siteId, string $detail, array $subject): void;

    /** Une alerte de ce type existe déjà pour ce sujet. */
    public function exists(string $type, string $subjectNumber): bool;
}
