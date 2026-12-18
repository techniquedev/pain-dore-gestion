<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application\Contracts;

/**
 * Ce qu'un module sait de l'utilisation d'un article. Chaque module dont les tables citent un
 * article l'implémente et l'étiquette (TAG) ; Catalog les interroge tous avant de supprimer ou
 * d'archiver, sans lire leurs tables.
 */
interface ProductUsage
{
    public const TAG = 'product-usage';

    /** Vrai si l'article a déjà servi : il ne peut plus être supprimé. */
    public function isUsed(string $productId): bool;

    /**
     * Ce qui est encore en cours et resterait bloqué si l'article était archivé.
     *
     * @return list<string> libellés en français : « du stock », « un bon de livraison »
     */
    public function pending(string $productId): array;

    /** Retire les réglages sans historique d'un article jamais utilisé, avant sa suppression. Dans la transaction de l'Action. */
    public function forget(string $productId): void;
}
