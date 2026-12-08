<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

/** Motif obligatoire d'un rebut (RG-02). */
enum ScrapReason: string
{
    case Burnt = 'burnt';
    case Deformed = 'deformed';
    case Dropped = 'dropped';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Burnt => 'Brûlé',
            self::Deformed => 'Déformé',
            self::Dropped => 'Tombé',
            self::Other => 'Autre',
        };
    }
}
