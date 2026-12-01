<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Emplacements de démonstration des sites SITE1 à SITE3 (maquette §6, sans les
 * caisses qui arrivent en semaine 4). Idempotent : un emplacement existant
 * (même site, même code) garde son id ; son libellé et son type sont remis à
 * ceux de la maquette. Les sites sont lus par l'interface publique d'Identity.
 */
final class DemoSeeder extends Seeder
{
    /** code du site => [code => [libellé, type]] */
    public const LOCATIONS = [
        'SITE1' => [
            'MAG-MP' => ['Magasin central (Direction Générale)', WarehouseType::CentralStore],
            'MAG-S1' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'CF-01' => ['Chambre froide', WarehouseType::ColdRoom],
            'ATL-B' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'ATL-P' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'ATL-YG' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'STK-PF' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'STK-V1' => ['Stock vendant boutique', WarehouseType::SalesStock],
        ],
        'SITE2' => [
            'MAG-S2' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'CF-02' => ['Chambre froide', WarehouseType::ColdRoom],
            'ATL-B' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'ATL-P' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'ATL-YG' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'STK-PF' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'STK-VA' => ['Stock vendant A', WarehouseType::SalesStock],
            'CF-A' => ['Chambre froide boutique A', WarehouseType::ColdRoom],
        ],
        'SITE3' => [
            'MAG-S3' => ['Magasin matières du site', WarehouseType::RawMaterials],
            'CF-03' => ['Chambre froide', WarehouseType::ColdRoom],
            'ATL-B' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
            'ATL-P' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
            'ATL-YG' => ['Atelier yaourts/glaces', WarehouseType::WorkshopDairy],
            'STK-PF' => ['Stock produits finis', WarehouseType::FinishedGoods],
            'STK-VB' => ['Stock vendant B', WarehouseType::SalesStock],
            'CF-B' => ['Chambre froide boutique B', WarehouseType::ColdRoom],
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
            $siteBin = Id::toBytes($site['id']);

            foreach ($locations as $code => [$name, $type]) {
                $existing = DB::table('warehouses')->where('site_id', $siteBin)->where('code', $code)->first(['id', 'name', 'type']);
                if ($existing === null) {
                    DB::table('warehouses')->insert([
                        'id' => Id::toBytes(Id::generate()), 'site_id' => $siteBin, 'code' => $code,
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
