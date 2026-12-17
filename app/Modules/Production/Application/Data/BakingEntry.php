<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Data;

/** Résultat d'un format : pains cuits (ou pièces) conformes et rebuts ; date limite déclarée, pour un produit laitier. */
final class BakingEntry
{
    /** @param list<ScrapEntry> $scraps */
    public function __construct(
        public readonly int $good,
        public readonly array $scraps = [],
        public readonly ?string $expiresOn = null,
    ) {}
}
