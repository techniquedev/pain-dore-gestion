<?php

declare(strict_types=1);

namespace App\Modules\Sales\Domain;

/** Opérateurs Mobile Money (US-29). */
enum MobileOperator: string
{
    case Mtn = 'mtn';
    case Moov = 'moov';
    case Celtiis = 'celtiis';

    public function label(): string
    {
        return match ($this) {
            self::Mtn => 'MTN MoMo',
            self::Moov => 'Moov Money',
            self::Celtiis => 'Celtiis Cash',
        };
    }
}
