<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration complet, idempotent :
 *   php artisan db:seed --class="Database\Seeders\DemoSeeder"
 * Les entrepôts sont créés sur le premier site : lancer user:create-admin avant.
 */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            IdentitySeeder::class,
            CatalogDemoSeeder::class,
            InventoryDemoSeeder::class,
        ]);
    }
}
