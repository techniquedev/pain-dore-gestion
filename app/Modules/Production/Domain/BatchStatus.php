<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

/**
 * Cycle de vie d'un lot (B.4). Boulangerie : Créé, Au four, Cuit, Mis en stock,
 * Clôturé. Autres lignes, sans cuisson suivie : Créé, Mis en stock, Clôturé.
 */
enum BatchStatus: string
{
    case Created = 'created';
    case InOven = 'in_oven';
    case Baked = 'baked';
    case Stocked = 'stocked';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Créé',
            self::InOven => 'Au four',
            self::Baked => 'Cuit',
            self::Stocked => 'Mis en stock',
            self::Closed => 'Clôturé',
        };
    }
}
