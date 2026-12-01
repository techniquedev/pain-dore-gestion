<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

use App\Modules\Identity\Domain\Permissions;

enum MovementType: string
{
    case In = 'in';
    case Out = 'out';
    case Adjustment = 'adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Count = 'count';

    /** +1 : entrée, -1 : sortie, 0 : signe libre (ajustement, inventaire). */
    public function sign(): int
    {
        return match ($this) {
            self::In, self::TransferIn => 1,
            self::Out, self::TransferOut => -1,
            self::Adjustment, self::Count => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::In => 'Entrée',
            self::Out => 'Sortie',
            self::Adjustment => 'Ajustement',
            self::TransferOut => 'Transfert sortant',
            self::TransferIn => 'Transfert entrant',
            self::Count => 'Inventaire',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::In => Permissions::MOVEMENT_IN,
            self::Out => Permissions::MOVEMENT_OUT,
            self::Adjustment => Permissions::MOVEMENT_ADJUST,
            self::TransferOut, self::TransferIn => Permissions::TRANSFER_MANAGE,
            self::Count => Permissions::COUNT_MANAGE,
        };
    }
}
