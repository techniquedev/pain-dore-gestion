<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Emplacements de démonstration du SITE1 (unité de production et magasin central).
 * Idempotent : un emplacement existant (même site, même code) est conservé.
 * Le site est obtenu par l'interface publique d'Identity, pas par sa table.
 */
final class DemoSeeder extends Seeder
{
    public const SITE_CODE = 'SITE1';

    /** code => [libellé, type] */
    public const LOCATIONS = [
        'MAG-MP' => ['Magasin matières premières', WarehouseType::RawMaterials],
        'MAG-S1' => ['Magasin central', WarehouseType::CentralStore],
        'CF-01' => ['Chambre froide', WarehouseType::ColdRoom],
        'ATL-B' => ['Atelier boulangerie', WarehouseType::WorkshopBakery],
        'ATL-P' => ['Atelier pâtisserie', WarehouseType::WorkshopPastry],
        'ATL-YG' => ['Atelier yaourts et glaces', WarehouseType::WorkshopDairy],
        'STK-PF' => ['Stock produits finis', WarehouseType::FinishedGoods],
        'STK-V1' => ['Stock de vente', WarehouseType::SalesStock],
    ];

    public function __construct(private readonly Sites $sites) {}

    public function run(): void
    {
        $site = $this->sites->findByCode(self::SITE_CODE);
        if ($site === null) {
            $this->command?->warn('Site '.self::SITE_CODE.' absent : emplacements non créés (lancer le DemoSeeder Identity).');

            return;
        }

        $now = now('UTC');
        foreach (self::LOCATIONS as $code => [$name, $type]) {
            DB::table('warehouses')->insertOrIgnore([
                'id' => Id::toBytes(Id::generate()), 'site_id' => Id::toBytes($site['id']), 'code' => $code,
                'name' => $name, 'type' => $type->value, 'is_active' => true, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
