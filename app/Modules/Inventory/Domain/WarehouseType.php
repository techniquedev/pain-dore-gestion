<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\StockLocation;

/**
 * Type d'un lieu de stock (table warehouses) : le magasin général du site principal, les trois
 * emplacements de chaque site et ses ateliers. Un site n'a qu'un lieu actif de chaque type.
 */
enum WarehouseType: string
{
    case CentralStore = 'central_store';
    case BakeryPastry = 'bakery_pastry';
    case Grocery = 'grocery';
    case Dairy = 'dairy';
    case WorkshopBakery = 'workshop_bakery';
    case WorkshopPastry = 'workshop_pastry';
    case WorkshopDairy = 'workshop_dairy';
    /** Emplacement de l'ancienne organisation : vide et inactif, gardé pour le journal. */
    case Retired = 'retired';

    /** L'un des trois emplacements, null pour le magasin général et les ateliers. */
    public function location(): ?StockLocation
    {
        return StockLocation::tryFrom($this->value);
    }

    /** @return list<string> magasin général et emplacements : d'où partent livraisons, sorties et mises en rayon */
    public static function stores(): array
    {
        return [self::CentralStore->value, ...StockLocation::values()];
    }

    /** Ligne de production de l'atelier, null pour les autres lieux. */
    public function line(): ?string
    {
        return match ($this) {
            self::WorkshopBakery => 'bakery',
            self::WorkshopPastry => 'pastry',
            self::WorkshopDairy => 'dairy',
            default => null,
        };
    }

    /** Droit de la personne responsable de l'atelier. */
    public function operator(): ?string
    {
        return match ($this) {
            self::WorkshopBakery => Permissions::BAKERY_OPERATE,
            self::WorkshopPastry => Permissions::PASTRY_OPERATE,
            self::WorkshopDairy => Permissions::DAIRY_OPERATE,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CentralStore => 'Magasin général',
            self::BakeryPastry, self::Grocery, self::Dairy => StockLocation::from($this->value)->label(),
            self::WorkshopBakery => 'Atelier boulangerie',
            self::WorkshopPastry => 'Atelier pâtisserie',
            self::WorkshopDairy => 'Atelier produits laitiers',
            self::Retired => 'Ancien emplacement',
        };
    }
}
