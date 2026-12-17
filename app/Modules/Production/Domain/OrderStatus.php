<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

/** Commande d'un client : prête quand l'atelier a marqué toutes ses lignes. */
enum OrderStatus: string
{
    case Open = 'open';
    case Ready = 'ready';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'À préparer',
            self::Ready => 'Prête',
            self::Cancelled => 'Annulée',
        };
    }
}
