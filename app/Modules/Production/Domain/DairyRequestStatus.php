<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

/** Demande de produits laitiers : le gérant demande, la direction décide, le producteur laitier sert. */
enum DairyRequestStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Refused = 'refused';
    case Cancelled = 'cancelled';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'À valider',
            self::Approved => 'Validée',
            self::Refused => 'Refusée',
            self::Cancelled => 'Annulée',
            self::Done => 'Terminée',
        };
    }
}
