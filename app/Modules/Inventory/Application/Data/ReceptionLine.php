<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

/** Quantité reçue d'un article, dont abîmés (inclus dans le reçu), dans la même unité. */
final class ReceptionLine
{
    public function __construct(
        public readonly string $received,
        public readonly string $damaged = '0',
        public readonly ?string $damageReason = null,
        public readonly ?string $lotNumber = null,
        public readonly ?string $expiresOn = null,   // AAAA-MM-JJ
        public readonly ?string $photoPath = null,
        public readonly string $unit = MovementLine::UNIT_STOCK,
    ) {}
}
