<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

use App\Modules\Identity\Domain\Permissions;

/** Ligne de production : un type d'atelier et les catégories qu'il fabrique. */
enum ProductionLine: string
{
    case Bakery = 'bakery';
    case Pastry = 'pastry';
    case Dairy = 'dairy';

    public function label(): string
    {
        return match ($this) {
            self::Bakery => 'Boulangerie',
            self::Pastry => 'Pâtisserie',
            self::Dairy => 'Yaourts et glaces',
        };
    }

    /** Droit de saisie. */
    public function permission(): string
    {
        return $this === self::Bakery ? Permissions::BAKERY_OPERATE : Permissions::PASTRY_OPERATE;
    }
}
