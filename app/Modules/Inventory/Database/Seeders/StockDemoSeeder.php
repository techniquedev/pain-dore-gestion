<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Stocks initiaux de démonstration (maquette §5), créés par des mouvements
 * d'entrée (RecordStockMovement), jamais par écriture directe dans stock_levels.
 * Auteur : le Directeur Général de démonstration. Idempotent : un couple
 * emplacement / matière qui a déjà un mouvement est laissé tel quel.
 *
 * Matières de SITE-01 (magasin général et Boulangerie-Pâtisserie) : quantités de la maquette. Autres sites et
 * produits finis : la maquette ne donne qu'une colonne d'exemple, ces quantités sont inventées.
 */
final class StockDemoSeeder extends Seeder
{
    public const AUTHOR = 'directeur@paindore.demo';

    /** site => type de lieu => sku => quantité en unité de stock */
    public const STOCKS = [
        'SITE-01' => [
            'central_store' => [
                'MP-0001' => '1350', 'MP-0002' => '15', 'MP-0003' => '125', 'MP-0004' => '300', 'MP-0005' => '100', 'MP-0006' => '720',
                'MP-0007' => '70', 'MP-0008' => '240', 'MP-0009' => '6', 'MP-0010' => '3000', 'MP-0011' => '1000', 'MP-0012' => '3500',
                'PF-0001' => '400', 'PF-0002' => '250', 'PF-0003' => '180', 'PF-0004' => '120',
            ],
            'bakery_pastry' => ['MP-0001' => '976', 'MP-0002' => '24.85', 'MP-0003' => '103.5', 'MP-0004' => '130.82', 'MP-0005' => '34.44', 'MP-0006' => '150', 'MP-0007' => '26.25'],
        ],
        'SITE-02' => [
            'bakery_pastry' => ['MP-0001' => '412.5', 'MP-0002' => '12.4', 'MP-0003' => '60', 'MP-0004' => '160', 'MP-0005' => '52', 'MP-0006' => '330', 'MP-0007' => '18.75', 'MP-0009' => '1'],
            // L'arôme est autorisé partout : le site en a dans ses trois emplacements.
            'grocery' => ['MP-0009' => '1'],
            'dairy' => ['MP-0009' => '1'],
        ],
        'SITE-03' => [
            'bakery_pastry' => ['MP-0001' => '650', 'MP-0002' => '21.2', 'MP-0003' => '45', 'MP-0004' => '175.5', 'MP-0005' => '61.3', 'MP-0006' => '420', 'MP-0007' => '32'],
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
        foreach ([...$this->products->rawMaterials(), ...$this->products->finishedProducts()] as $m) {
            $skus[$m->sku] = $m->id;
        }

        foreach (self::STOCKS as $siteCode => $warehouses) {
            $site = $this->sites->findByCode($siteCode);
            if ($site === null) {
                continue;
            }
            foreach ($warehouses as $type => $quantities) {
                $warehouse = DB::table('warehouses')->where('site_id', $site['id'])->where('type', $type)->value('id');
                if ($warehouse === null) {
                    continue;
                }
                $lines = [];
                foreach ($quantities as $sku => $quantity) {
                    if (! isset($skus[$sku]) || DB::table('stock_movements')->where('warehouse_id', $warehouse)->where('product_id', $skus[$sku])->exists()) {
                        continue;
                    }
                    $lines[] = new MovementLine((string) $warehouse, $skus[$sku], MovementType::In, $quantity, 'Stock initial (démonstration)');
                }
                if ($lines !== []) {
                    $this->movements->handle($author, $lines);
                }
            }
        }
    }
}
