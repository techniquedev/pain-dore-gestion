<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum SiteType: string
{
    case Headquarters = 'headquarters';
    case Production = 'production';
    case Shop = 'shop';

    public function label(): string
    {
        return match ($this) {
            self::Headquarters => 'Direction Générale',
            self::Production => 'Unité de production et magasin central',
            self::Shop => 'Boutique',
        };
    }

    /** Libellé court (badge de l'écran Sites & emplacements). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Headquarters => 'Direction',
            self::Production => 'Production',
            self::Shop => 'Boutique',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
