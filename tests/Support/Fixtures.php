<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Jeu de données minimal : 1 site, 1 entrepôt, 1 unité, 1 matière première,
 * 1 directeur (clé « admin ») et 1 caissière. Le site devient le site courant.
 */
final class Fixtures
{
    /** @return array{site: string, warehouse: string, unit: string, product: string, admin: string, cashier: string} */
    public static function bakery(bool $allowNegative = false, string $threshold = '0'): array
    {
        (new IdentitySeeder)->run();
        $now = now('UTC');

        $ids = [
            'site' => Id::generate(), 'warehouse' => Id::generate(), 'unit' => Id::generate(),
            'product' => Id::generate(), 'admin' => Id::generate(), 'cashier' => Id::generate(),
        ];
        $b = fn (string $k) => $ids[$k];

        DB::table('sites')->insert(['id' => $b('site'), 'code' => 'SITE-90', 'name' => 'Le Pain Doré Cotonou', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('warehouses')->insert(['id' => $b('warehouse'), 'site_id' => $b('site'), 'code' => 'SITE-90-E01', 'name' => 'Magasin', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('units')->insert(['id' => $b('unit'), 'code' => 'kg', 'label' => 'Kilogramme', 'base_code' => 'g', 'factor_to_base' => '1000.000', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('products')->insert([
            'id' => $b('product'), 'sku' => 'MP-9000', 'name' => 'Farine T55', 'type' => 'raw',
            'stock_unit_id' => $b('unit'), 'alert_threshold' => $threshold, 'allow_negative_stock' => $allowNegative,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        CodeGenerator::reserve('SITE-', 90);
        CodeGenerator::reserve('SITE-90-E', 1);

        foreach (['admin' => 'director', 'cashier' => 'cashier'] as $key => $roleCode) {
            DB::table('users')->insert([
                'id' => $b($key), 'name' => ucfirst($key), 'email' => "{$key}@paindore.test",
                'password' => bcrypt('secret'), 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('user_site_roles')->insert([
                'id' => Id::generate(), 'user_id' => $b($key), 'site_id' => $b('site'),
                'role_id' => DB::table('roles')->where('code', $roleCode)->value('id'),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        app(CurrentSite::class)->set($ids['site']);

        return $ids;
    }

    /** Passe l'instance en mode central (comme APP_ROLE=central). */
    public static function central(): void
    {
        app()->instance(CurrentSite::class, new CurrentSite('central', null));
        app()->forgetScopedInstances();
    }

    /** Crée un site (type « shop » par défaut) et renvoie son id. */
    public static function site(string $code, string $type = 'shop', bool $active = true): string
    {
        $id = Id::generate();
        $now = now('UTC');
        DB::table('sites')->insert([
            'id' => $id, 'code' => $code, 'name' => "Site {$code}", 'type' => $type,
            'is_active' => $active, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $id;
    }

    /** Crée un compte avec un rôle sur un site et renvoie son id (mot de passe « secret-secret »). */
    public static function user(string $roleCode, string $siteId, ?string $email = null, bool $active = true): string
    {
        $id = Id::generate();
        $now = now('UTC');
        DB::table('users')->insert([
            'id' => $id, 'name' => ucfirst($roleCode).' '.substr($id, -4),
            'email' => $email ?? "{$roleCode}.".substr($id, -6).'@paindore.test',
            'password' => Hash::make('secret-secret'), 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('user_site_roles')->insert([
            'id' => Id::generate(), 'user_id' => $id, 'site_id' => $siteId,
            'role_id' => DB::table('roles')->where('code', $roleCode)->value('id'),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return $id;
    }

    public static function level(string $warehouseId, string $productId): ?string
    {
        $q = DB::table('stock_levels')->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)->value('quantity');

        return $q === null ? null : (string) $q;
    }
}
