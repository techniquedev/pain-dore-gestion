<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Demande de matières : À préparer, Bon envoyé, Reçue ; un bon refusé par l'atelier la remet « À préparer ». */
enum RequestStatus: string
{
    case Requested = 'requested';
    case Prepared = 'prepared';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'À préparer',
            self::Prepared => 'Bon envoyé',
            self::Received => 'Reçue',
            self::Cancelled => 'Annulée',
        };
    }
}
