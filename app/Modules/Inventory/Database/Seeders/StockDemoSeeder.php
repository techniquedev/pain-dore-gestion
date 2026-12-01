<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Stocks initiaux de démonstration (maquette §5), créés par des mouvements
 * d'entrée (RecordStockMovement), jamais par écriture directe dans stock_levels.
 * Auteur : le Directeur Général de démonstration. Idempotent : un couple
 * emplacement / matière qui a déjà un mouvement est laissé tel quel.
 *
 * MAG-MP et MAG-S1 : quantités de la maquette. MAG-S2 et MAG-S3 : la maquette
 * ne donne qu'une colonne d'exemple, ces quantités sont inventées.
 */
final class StockDemoSeeder extends Seeder
{
    public const AUTHOR = 'directeur@paindore.demo';

    /** site => emplacement => sku => quantité en unité de stock */
    public const STOCKS = [
        'SITE1' => [
            'MAG-MP' => [
                'MP-01' => '1350', 'MP-02' => '15', 'MP-03' => '125', 'MP-04' => '300', 'MP-05' => '100', 'MP-06' => '720',
                'MP-07' => '70', 'MP-08' => '240', 'MP-09' => '6', 'MP-10' => '3000', 'MP-11' => '1000', 'MP-12' => '3500',
            ],
            'MAG-S1' => ['MP-01' => '976', 'MP-02' => '24.85', 'MP-03' => '103.5', 'MP-04' => '130.82', 'MP-05' => '34.44', 'MP-06' => '150', 'MP-07' => '26.25'],
        ],
        'SITE2' => [
            'MAG-S2' => ['MP-01' => '412.5', 'MP-02' => '12.4', 'MP-03' => '60', 'MP-04' => '160', 'MP-05' => '52', 'MP-06' => '330', 'MP-07' => '18.75'],
        ],
        'SITE3' => [
            'MAG-S3' => ['MP-01' => '650', 'MP-02' => '21.2', 'MP-03' => '45', 'MP-04' => '175.5', 'MP-05' => '61.3', 'MP-06' => '420', 'MP-07' => '32'],
        ],
    ];

    public function __construct(
        private readonly Sites $sites,
        private readonly Accounts $accounts,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
    ) {}

    public function run(): void
    {
        $author = $this->accounts->idByEmail(self::AUTHOR);
        if ($author === null) {
            $this->command?->warn('Compte '.self::AUTHOR.' absent : stocks initiaux non créés.');

            return;
        }
        $skus = [];
        foreach ($this->products->rawMaterials() as $m) {
            $skus[$m->sku] = $m->id;
        }

        foreach (self::STOCKS as $siteCode => $warehouses) {
            $site = $this->sites->findByCode($siteCode);
            if ($site === null) {
                continue;
            }
            foreach ($warehouses as $code => $quantities) {
                $warehouse = DB::table('warehouses')->where('site_id', Id::toBytes($site['id']))->where('code', $code)->value('id');
                if ($warehouse === null) {
                    continue;
                }
                $lines = [];
                foreach ($quantities as $sku => $quantity) {
                    if (! isset($skus[$sku]) || DB::table('stock_movements')->where('warehouse_id', $warehouse)->where('product_id', Id::toBytes($skus[$sku]))->exists()) {
                        continue;
                    }
                    $lines[] = new MovementLine((string) Id::fromBytes((string) $warehouse), $skus[$sku], MovementType::In, $quantity, 'Stock initial (démonstration)');
                }
                if ($lines !== []) {
                    $this->movements->handle($author, $lines);
                }
            }
        }
    }
}
