<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Jeu de données minimal : 1 site, 1 entrepôt, 1 unité, 1 matière première,
 * 1 administrateur et 1 caissier. Le site devient le site courant.
 */
final class Fixtures
{
    /** @return array{site: string, warehouse: string, unit: string, product: string, admin: string, cashier: string} */
    public static function bakery(bool $allowNegative = false, string $threshold = '0'): array
    {
        (new IdentitySeeder())->run();
        $now = now('UTC');

        $ids = [
            'site' => Id::generate(), 'warehouse' => Id::generate(), 'unit' => Id::generate(),
            'product' => Id::generate(), 'admin' => Id::generate(), 'cashier' => Id::generate(),
        ];
        $b = fn (string $k) => Id::toBytes($ids[$k]);

        DB::table('sites')->insert(['id' => $b('site'), 'code' => 'COT01', 'name' => 'Le Pain Doré Cotonou', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('warehouses')->insert(['id' => $b('warehouse'), 'site_id' => $b('site'), 'code' => 'MAG', 'name' => 'Magasin', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('units')->insert(['id' => $b('unit'), 'code' => 'kg', 'label' => 'Kilogramme', 'base_code' => 'g', 'factor_to_base' => '1000.000', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('products')->insert([
            'id' => $b('product'), 'sku' => 'FAR-T55', 'name' => 'Farine T55', 'type' => 'raw',
            'stock_unit_id' => $b('unit'), 'alert_threshold' => $threshold, 'allow_negative_stock' => $allowNegative,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach (['admin' => 'admin', 'cashier' => 'cashier'] as $key => $roleCode) {
            DB::table('users')->insert([
                'id' => $b($key), 'name' => ucfirst($key), 'email' => "{$key}@paindore.test",
                'password' => bcrypt('secret'), 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('user_site_roles')->insert([
                'id' => Id::toBytes(Id::generate()), 'user_id' => $b($key), 'site_id' => $b('site'),
                'role_id' => DB::table('roles')->where('code', $roleCode)->value('id'),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        app(CurrentSite::class)->set($ids['site']);

        return $ids;
    }

    public static function level(string $warehouseId, string $productId): ?string
    {
        $q = DB::table('stock_levels')->where('warehouse_id', Id::toBytes($warehouseId))
            ->where('product_id', Id::toBytes($productId))->value('quantity');

        return $q === null ? null : (string) $q;
    }
}
