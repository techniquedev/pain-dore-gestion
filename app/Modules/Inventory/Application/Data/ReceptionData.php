<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

use DateTimeInterface;

/** Réception à l'aveugle d'un bon de livraison. */
final class ReceptionData
{
    /** @param array<string, ReceptionLine> $lines par identifiant de ligne du bon */
    public function __construct(
        public readonly string $driverName,
        public readonly DateTimeInterface $receivedAt,
        public readonly array $lines,
        public readonly ?string $vehiclePlate = null,
        public readonly ?string $comment = null,
    ) {}
}
