<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

/** Type d'un site. Ce qu'un site produit ne dépend pas de son type : voir les cases de SiteData. */
enum SiteType: string
{
    case Headquarters = 'headquarters';
    /** Site principal : le seul à porter le magasin général (décision du 17/12/2026). */
    case Main = 'production';
    case Shop = 'shop';

    public function label(): string
    {
        return match ($this) {
            self::Headquarters => 'Direction Générale',
            self::Main => 'Site principal (magasin général)',
            self::Shop => 'Boutique',
        };
    }

    /** Libellé court (badge de l'écran Sites & emplacements). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Headquarters => 'Direction',
            self::Main => 'Principal',
            self::Shop => 'Boutique',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['value' => $t->value, 'label' => $t->label()], self::cases());
    }
}
