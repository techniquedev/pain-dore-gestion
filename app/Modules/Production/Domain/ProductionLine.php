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

    /** Droit de saisie : matières utilisées et production. */
    public function permission(): string
    {
        return match ($this) {
            self::Bakery => Permissions::BAKERY_OPERATE,
            self::Pastry => Permissions::PASTRY_OPERATE,
            self::Dairy => Permissions::DAIRY_OPERATE,
        };
    }

    /** Droit de répartir la production par site : l'enfourneur pour les pains, l'atelier pour le reste. */
    public function dispatchPermission(): string
    {
        return $this === self::Bakery ? Permissions::OVEN_OPERATE : $this->permission();
    }

    /**
     * Lignes suivies par les objectifs et les commandes ; yaourts et glaces ont leur propre circuit.
     *
     * @return list<self>
     */
    public static function planned(): array
    {
        return [self::Bakery, self::Pastry];
    }
}
