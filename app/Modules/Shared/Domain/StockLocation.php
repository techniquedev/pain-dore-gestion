<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

/**
 * Les trois emplacements de chaque site, avec les mêmes noms partout (décision du 17/12/2026).
 * Une fiche produit autorise un ou plusieurs de ces emplacements, dont un principal.
 * Le magasin général et les ateliers n'en font pas partie : ils acceptent tout produit.
 */
enum StockLocation: string
{
    case BakeryPastry = 'bakery_pastry';
    case Grocery = 'grocery';
    case Dairy = 'dairy';

    public function label(): string
    {
        return match ($this) {
            self::BakeryPastry => 'Boulangerie-Pâtisserie',
            self::Grocery => 'Alimentation générale',
            self::Dairy => 'Produits laitiers',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $l) => ['value' => $l->value, 'label' => $l->label()], self::cases());
    }
}
