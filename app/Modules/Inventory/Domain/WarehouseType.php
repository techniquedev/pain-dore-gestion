<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Type d'emplacement de stockage (table warehouses). */
enum WarehouseType: string
{
    case CentralStore = 'central_store';
    case RawMaterials = 'raw_materials';
    case ColdRoom = 'cold_room';
    case WorkshopBakery = 'workshop_bakery';
    case WorkshopPastry = 'workshop_pastry';
    case WorkshopDairy = 'workshop_dairy';
    case FinishedGoods = 'finished_goods';
    case SalesStock = 'sales_stock';

    public function label(): string
    {
        return match ($this) {
            self::CentralStore => 'Magasin central',
            self::RawMaterials => 'Magasin matières premières',
            self::ColdRoom => 'Chambre froide',
            self::WorkshopBakery => 'Atelier boulangerie',
            self::WorkshopPastry => 'Atelier pâtisserie',
            self::WorkshopDairy => 'Atelier yaourts et glaces',
            self::FinishedGoods => 'Stock produits finis',
            self::SalesStock => 'Stock de vente',
        };
    }
}
