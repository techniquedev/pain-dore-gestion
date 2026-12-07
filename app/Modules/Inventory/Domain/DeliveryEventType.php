<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Historique d'un bon (table stock_transfer_events, en ajout seul). */
enum DeliveryEventType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case ChangeRequested = 'change_requested';
    case ChangeAccepted = 'change_accepted';
    case ChangeRefused = 'change_refused';
    case Sent = 'sent';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Bon créé',
            self::Updated => 'Bon modifié par la direction',
            self::ChangeRequested => 'Modification demandée',
            self::ChangeAccepted => 'Modification acceptée',
            self::ChangeRefused => 'Modification refusée, bon annulé',
            self::Sent => 'Bon envoyé',
            self::Received => 'Bon réceptionné',
            self::Cancelled => 'Bon annulé',
        };
    }
}
