<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

/** Grilles tarifaires (US-15). Les prix négociés par client arriveront avec le module commercial (S5). */
enum PriceType: string
{
    case Retail = 'retail';
    case Wholesale = 'wholesale';

    public function label(): string
    {
        return match ($this) {
            self::Retail => 'Prix détail',
            self::Wholesale => 'Prix gros',
        };
    }
}
