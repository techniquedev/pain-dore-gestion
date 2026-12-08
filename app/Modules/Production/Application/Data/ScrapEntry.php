<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Data;

use App\Modules\Production\Domain\ScrapReason;

/** Rebut d'un format : quantité, motif, photo (obligatoire). */
final class ScrapEntry
{
    public function __construct(
        public readonly int $quantity,
        public readonly ScrapReason $reason,
        public readonly ?string $photoPath,
        public readonly ?string $note = null,
    ) {}
}
