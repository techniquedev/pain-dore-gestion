<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Emplacements de démonstration des sites SITE-01 à SITE-03 (maquette §6, sans les
 * caisses, qui ne sont pas des stocks). Idempotent : un emplacement existant
 * (même site, même code) garde son id ; son libellé et son type sont remis à
 * ceux de la maquette. Les sites sont lus par l'interface publique d'Identity.
 */
final class DemoSeeder extends Seeder
{
    /** code du site => [code => [libellé, type]] */
    public const LOCATIONS = [
        'SITE-01' => [
            'SITE-01-E01' => ['Magasin central (Direction Générale)', WarehouseType::CentralStore],
            'SITE-01-E02' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'SITE-01-E03' => ['Chambre froide', WarehouseType::ColdRoom],
            'SITE-01-E04' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'SITE-01-E05' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'SITE-01-E06' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'SITE-01-E07' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'SITE-01-E08' => ['Stock vendant boutique', WarehouseType::SalesStock],
        ],
        'SITE-02' => [
            'SITE-02-E01' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'SITE-02-E02' => ['Chambre froide', WarehouseType::ColdRoom],
            'SITE-02-E03' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'SITE-02-E04' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'SITE-02-E05' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'SITE-02-E06' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'SITE-02-E07' => ['Stock vendant A', WarehouseType::SalesStock],
            'SITE-02-E08' => ['Chambre froide boutique A', WarehouseType::ColdRoom],
        ],
        'SITE-03' => [
            'SITE-03-E01' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'SITE-03-E02' => ['Chambre froide', WarehouseType::ColdRoom],
            'SITE-03-E03' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'SITE-03-E04' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'SITE-03-E05' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'SITE-03-E06' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'SITE-03-E07' => ['Stock vendant B', WarehouseType::SalesStock],
            'SITE-03-E08' => ['Chambre froide boutique B', WarehouseType::ColdRoom],
        ],
    ];

    public function __construct(private readonly Sites $sites) {}

    public function run(): void
    {
        $now = now('UTC');

        foreach (self::LOCATIONS as $siteCode => $locations) {
            $site = $this->sites->findByCode($siteCode);
            if ($site === null) {
                $this->command?->warn("Site {$siteCode} absent : emplacements non créés (lancer le DemoSeeder Identity).");

                continue;
            }
            $siteId = $site['id'];

            CodeGenerator::reserve("{$siteCode}-E", count($locations));
            foreach ($locations as $code => [$name, $type]) {
                $existing = DB::table('warehouses')->where('site_id', $siteId)->where('code', $code)->first(['id', 'name', 'type']);
                if ($existing === null) {
                    DB::table('warehouses')->insert([
                        'id' => Id::generate(), 'site_id' => $siteId, 'code' => $code,
                        'name' => $name, 'type' => $type->value, 'is_active' => true, 'version' => 1,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                } elseif ($existing->name !== $name || $existing->type !== $type->value) {
                    DB::table('warehouses')->where('id', $existing->id)->update([
                        'name' => $name, 'type' => $type->value, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                    ]);
                }
            }
        }
    }
}
