<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DeliveryDemoSeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Database\Seeders\StockDemoSeeder;
use App\Modules\Production\Database\Seeders\ProductionDemoSeeder;
use App\Modules\Sales\Database\Seeders\SalesDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration complet, idempotent :
 *   php artisan db:seed --class="Database\Seeders\DemoSeeder"
 * Sites (SITE-01 à SITE-04), un compte par rôle et un agent commercial par
 * boutique (mot de passe et PIN : DEMO_PASSWORD et DEMO_PIN du .env), catalogue de la maquette,
 * emplacements des sites 1 à 3, stocks initiaux (par mouvements d'entrée), deux
 * bons de livraison (un en cours, un reçu avec écart), trois jours de production et une
 * caisse ouverte avec quelques ventes.
 */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            IdentitySeeder::class,
            IdentityDemoSeeder::class,
            CatalogDemoSeeder::class,
            InventoryDemoSeeder::class,
            StockDemoSeeder::class,
            DeliveryDemoSeeder::class,
            ProductionDemoSeeder::class,
            SalesDemoSeeder::class,
        ]);
    }
}
