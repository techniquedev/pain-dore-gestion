<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

/**
 * Cycle de vie d'un lot (décision du 17/12/2026).
 * Boulangerie : le boulanger fait les pâtons et les remet, l'enfourneur les reçoit, les cuit et répartit les
 * pains ; le lot est clôturé quand tous les sites destinataires ont confirmé. Pâtisserie : mêmes étapes à
 * partir de « À répartir », sans enfourneur.
 */
enum BatchStatus: string
{
    case Created = 'created';
    case Handed = 'handed';
    case InOven = 'in_oven';
    case Baked = 'baked';
    case Dispatched = 'dispatched';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Pâtons faits',
            self::Handed => 'Remis à l’enfourneur',
            self::InOven => 'Au four',
            self::Baked => 'À répartir',
            self::Dispatched => 'Envoyé aux sites',
            self::Closed => 'Clôturé',
        };
    }
}
