<?php

declare(strict_types=1);

namespace App\Modules\Sales\Domain;

/** Explication donnée par la personne dont le comptage a bloqué la caisse. */
enum BlockReason: string
{
    case Counting = 'counting';
    case Typing = 'typing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Counting => 'Erreur de comptage',
            self::Typing => 'Montant mal saisi',
            self::Other => 'Autre',
        };
    }
}
