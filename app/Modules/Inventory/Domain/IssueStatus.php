<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Bon de sortie de matières vers un atelier : Émis, puis Confirmé ou Refusé (définitifs). */
enum IssueStatus: string
{
    case Issued = 'issued';
    case Confirmed = 'confirmed';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Émis',
            self::Confirmed => 'Confirmé',
            self::Refused => 'Refusé',
        };
    }
}
