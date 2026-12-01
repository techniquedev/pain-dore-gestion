<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Database\Seeders\StockDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration complet, idempotent :
 *   php artisan db:seed --class="Database\Seeders\DemoSeeder"
 * Sites (DG, SITE1, SITE2, SITE3), un compte par rôle (mot de passe Demo@2026,
 * PIN 2026), catalogue de la maquette, emplacements des sites 1 à 3 et
 * stocks initiaux de matières (par mouvements d'entrée).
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
        ]);
    }
}
