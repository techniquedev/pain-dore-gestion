<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Étapes d'un bon de livraison (table stock_transfers). */
enum DeliveryStatus: string
{
    case ToPrepare = 'to_prepare';
    case ChangeRequested = 'change_requested';
    case Sent = 'sent';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ToPrepare => 'À préparer',
            self::ChangeRequested => 'Modification demandée',
            self::Sent => 'En cours de livraison',
            self::Received => 'Réceptionné',
            self::Cancelled => 'Annulé',
        };
    }
}
