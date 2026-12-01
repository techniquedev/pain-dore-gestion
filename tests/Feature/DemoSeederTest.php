<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\Id;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** @return array<string, int> */
function demoCounts(): array
{
    return collect(['sites', 'users', 'user_site_roles', 'units', 'product_categories', 'products', 'product_prices', 'warehouses'])
        ->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
}

it('crée le jeu de démonstration et reste idempotent', function () {
    $this->seed(DemoSeeder::class);
    $first = demoCounts();
    $this->seed(DemoSeeder::class);

    expect($first)->toBe([
        'sites' => 4, 'users' => 12, 'user_site_roles' => 12, 'units' => 16, 'product_categories' => 6,
        'products' => 28, 'product_prices' => 30, 'warehouses' => 24,
    ])->and(demoCounts())->toBe($first)
        ->and(DB::table('products')->where('type', 'raw')->count())->toBe(12)
        ->and(DB::table('product_prices as pp')->join('products as p', 'p.id', '=', 'pp.product_id')
            ->where('p.sku', 'PF-01')->where('pp.price_type', 'retail')->value('pp.amount'))->toBe(150);
});

it('crée les 4 sites typés et les emplacements des sites 1 à 3', function () {
    $this->seed(DemoSeeder::class);

    expect(DB::table('sites')->orderBy('code')->get(['code', 'name', 'type'])->map(fn ($s) => (array) $s)->all())->toBe([
        ['code' => 'DG', 'name' => 'Direction Générale', 'type' => 'headquarters'],
        ['code' => 'SITE1', 'name' => 'Unité de production et magasin central', 'type' => 'production'],
        ['code' => 'SITE2', 'name' => 'Boutique A', 'type' => 'shop'],
        ['code' => 'SITE3', 'name' => 'Boutique B', 'type' => 'shop'],
    ]);

    $site1 = DB::table('sites')->where('code', 'SITE1')->value('id');
    expect(DB::table('warehouses')->where('site_id', $site1)->orderBy('code')->pluck('type', 'code')->all())->toBe([
        'ATL-B' => 'workshop_bakery', 'ATL-P' => 'workshop_pastry', 'ATL-YG' => 'workshop_dairy', 'CF-01' => 'cold_room',
        'MAG-MP' => 'central_store', 'MAG-S1' => 'raw_materials', 'STK-PF' => 'finished_goods', 'STK-V1' => 'sales_stock',
    ]);
    $site3 = DB::table('sites')->where('code', 'SITE3')->value('id');
    expect(DB::table('warehouses')->where('site_id', $site3)->orderBy('code')->pluck('code')->all())
        ->toBe(['ATL-B', 'ATL-P', 'ATL-YG', 'CF-03', 'CF-B', 'MAG-S3', 'STK-PF', 'STK-VB']);
});

it('crée un compte par rôle, mot de passe Demo@2026 et PIN hachés', function () {
    $this->seed(DemoSeeder::class);

    $roles = DB::table('user_site_roles as usr')->join('roles as r', 'r.id', '=', 'usr.role_id')->pluck('r.code')->sort()->values()->all();
    $director = DB::table('users')->where('email', 'directeur@paindore.demo')->first();

    expect($roles)->toBe(collect(Permissions::defaultRoles())->keys()->sort()->values()->all())
        ->and(Hash::check('Demo@2026', $director->password))->toBeTrue()
        ->and(Hash::check('2026', $director->pin_hash))->toBeTrue()
        ->and(app(App\Modules\Identity\Infrastructure\Auth\PermissionResolver::class)
            ->has((string) Id::fromBytes($director->id), Permissions::SITE_MANAGE))->toBeTrue();
});

it('part d’une base vide sans aucune trace de l’ancien site COT01, et le directeur de démo se connecte', function () {
    $this->seed(DemoSeeder::class);

    $columns = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char', 'varchar', 'text', 'mediumtext', 'longtext', 'json')");
    $traces = collect($columns)->filter(fn (object $col) => DB::table($col->t)->where($col->c, 'like', '%COT01%')->exists())
        ->map(fn (object $col) => "{$col->t}.{$col->c}")->values()->all();

    expect($traces)->toBe([])
        ->and(DB::table('stock_movements')->count())->toBe(33);

    $this->post('/login', ['email' => 'directeur@paindore.demo', 'password' => 'Demo@2026'])
        ->assertRedirect('/dashboard');
    $this->assertAuthenticated();
    $this->get('/dashboard')->assertRedirect('/overview');
    $this->get('/overview')->assertOk();
});
