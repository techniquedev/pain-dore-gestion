<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Data;

/** Résultat de la cuisson d'un format : baguettes conformes et rebuts. */
final class BakingEntry
{
    /** @param list<ScrapEntry> $scraps */
    public function __construct(
        public readonly int $good,
        public readonly array $scraps = [],
    ) {}
}
