<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;

/** Lieux de stock d'un site, par type, et emplacement d'arrivée d'un produit. */
final class Locations
{
    public function id(string $siteId, WarehouseType $type): ?string
    {
        $id = DB::table('warehouses')->where('site_id', $siteId)->where('type', $type->value)->where('is_active', true)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * Emplacement d'arrivée d'un produit sur un site, après contrôle de sa fiche.
     *
     * @param  string|null  $location  emplacement choisi ; null : l'emplacement principal du produit
     * @return string lieu de stock (warehouses.id)
     */
    public function arrival(string $siteId, ProductStockInfo $info, ?string $location = null): string
    {
        $target = StockLocation::tryFrom($location === null || $location === '' ? $info->mainLocation : $location)
            ?? throw new BusinessRuleViolation("Emplacement inconnu pour {$info->title()}.");
        $info->ensureAllowedIn($target);

        return $this->id($siteId, WarehouseType::from($target->value))
            ?? throw new BusinessRuleViolation("Ce site n’a pas d’emplacement « {$target->label()} ».");
    }
}
