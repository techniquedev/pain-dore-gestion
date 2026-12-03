<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Eloquent;

use App\Modules\Shared\Domain\Id;

/**
 * Clé primaire UUIDv7 (type natif uuid de PostgreSQL), générée par l'application.
 * PostgreSQL lit et rend les UUID en texte : aucune conversion ni cast n'est nécessaire.
 *
 * @property string $id
 */
trait UsesUuid
{
    public function initializeUsesUuid(): void
    {
        $this->usesUniqueIds = true;
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return [$this->getKeyName()];
    }

    public function newUniqueId(): string
    {
        return Id::generate();
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    public function getIncrementing(): bool
    {
        return false;
    }
}
