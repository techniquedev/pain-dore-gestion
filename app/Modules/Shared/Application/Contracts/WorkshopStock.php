<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

use DateTimeInterface;

/** Ateliers et mouvements de stock pour la Production. Implémentée par Inventory. */
interface WorkshopStock
{
    /**
     * Ateliers actifs, par code.
     *
     * @param  list<string>  $siteIds
     * @param  list<string>  $lines  bakery, pastry, dairy
     * @return list<array{id: string, code: string, name: string, site_id: string, line: string}>
     */
    public function workshops(array $siteIds, array $lines): array;

    /** Où entre un produit fabriqué sur ce site : l'emplacement principal de sa fiche. */
    public function arrival(string $siteId, ProductStockInfo $product): string;

    /** @return array<string, string> produit => quantité dans les trois emplacements du site (positives seulement) */
    public function siteLevels(string $siteId): array;

    /**
     * @param  list<string>  $workshopIds
     * @return list<array{id: string, number: string, workshop_id: string}>
     */
    public function confirmedIssues(array $workshopIds): array;

    /** @return array<string, string> matière => quantité en unité de stock */
    public function issueQuantities(string $issueId): array;

    /** Verrouille le bon confirmé pendant son utilisation. */
    public function lockConfirmedIssue(string $issueId): ?string;

    /** @return array<string, string> produit => quantité en stock (positives seulement) */
    public function levels(string $warehouseId): array;

    /**
     * Enregistre les mouvements au journal, tous ou aucun.
     *
     * @param  list<StockMove>  $moves
     * @param  array{type: string, id: string}  $reference
     */
    public function move(string $actorId, string $permission, array $moves, array $reference): void;

    /**
     * Matières reçues par l'atelier sur bons de sortie confirmés, dans [$from, $to[.
     *
     * @return array<string, string> matière => quantité
     */
    public function issued(string $workshopId, DateTimeInterface $from, DateTimeInterface $to): array;
}
