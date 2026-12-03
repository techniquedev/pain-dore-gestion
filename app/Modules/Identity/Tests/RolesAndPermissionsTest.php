<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** @return list<string> */
function rolePermissions(string $code): array
{
    return DB::table('roles as r')->join('role_permission as rp', 'rp.role_id', '=', 'r.id')
        ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
        ->where('r.code', $code)->orderBy('p.name')->pluck('p.name')->all();
}

it('crée les 12 rôles avec leurs libellés français, sans doublon au second passage', function () {
    (new IdentitySeeder)->run();
    (new IdentitySeeder)->run();

    expect(DB::table('roles')->pluck('label', 'code')->all())->toEqual([
        'director' => 'Directeur Général', 'manager' => 'Gérant', 'controller' => 'Contrôleur central',
        'purchasing' => 'Responsable Service Achats', 'central_storekeeper' => 'Magasinier central',
        'site_storekeeper' => 'Magasinier de site', 'baker' => 'Boulanger', 'oven_operator' => 'Enfourneur',
        'pastry_operator' => 'Pâtissier / Opératrice yaourts-glaces', 'shopkeeper' => 'Boutiquier',
        'cashier' => 'Caissière', 'driver' => 'Livreur',
    ])->and(DB::table('permissions')->count())->toBe(count(Permissions::all()));
});

it('applique la matrice B.3 de la semaine 2', function () {
    (new IdentitySeeder)->run();
    $writes = [
        Permissions::USER_MANAGE, Permissions::ROLE_ASSIGN, Permissions::SITE_MANAGE, Permissions::PRODUCT_CREATE,
        Permissions::PRODUCT_UPDATE, Permissions::PRICE_UPDATE, Permissions::RECIPE_MANAGE, Permissions::MOVEMENT_IN,
        Permissions::MOVEMENT_OUT, Permissions::MOVEMENT_ADJUST, Permissions::COUNT_MANAGE, Permissions::TRANSFER_MANAGE,
        Permissions::CONFLICT_RESOLVE,
    ];

    expect(rolePermissions('director'))->toHaveCount(count(Permissions::all()))
        ->and(array_intersect(rolePermissions('controller'), $writes))->toBe([])
        ->and(rolePermissions('controller'))->toContain(Permissions::ALL_SITES, Permissions::ROLE_VIEW, Permissions::SITE_VIEW)
        ->and(rolePermissions('central_storekeeper'))->toContain(Permissions::MOVEMENT_IN, Permissions::MOVEMENT_OUT, Permissions::COUNT_MANAGE)
        ->and(rolePermissions('site_storekeeper'))->toBe(rolePermissions('central_storekeeper'))
        ->and(array_intersect(rolePermissions('manager'), $writes))->toBe([])
        ->and(rolePermissions('manager'))->toContain(Permissions::USER_VIEW, Permissions::SITE_VIEW)
        ->and(rolePermissions('manager'))->not->toContain(Permissions::ALL_SITES)
        ->and(rolePermissions('purchasing'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::STOCK_VIEW, Permissions::STOCK_VIEW_ALL_SITES]);

    foreach (['baker', 'oven_operator', 'pastry_operator', 'shopkeeper', 'cashier', 'driver'] as $role) {
        expect(rolePermissions($role))->toBe([Permissions::PRODUCT_VIEW]);
    }
    foreach (Permissions::all() as $name => $label) {
        expect(explode('.', $name)[0])->toBeIn(['identity', 'catalog', 'inventory', 'sync']);
    }
});

it('renomme le rôle admin en director : les comptes existants le gardent', function () {
    $now = now('UTC');
    $roleId = Id::toBytes(Id::generate());
    DB::table('roles')->insert(['id' => $roleId, 'code' => 'admin', 'label' => 'Administrateur', 'created_at' => $now, 'updated_at' => $now]);
    $site = Fixtures::site('COT01');
    $user = Id::generate();
    DB::table('users')->insert(['id' => Id::toBytes($user), 'name' => 'Admin', 'email' => 'a@paindore.test', 'password' => 'x', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('user_site_roles')->insert(['id' => Id::toBytes(Id::generate()), 'user_id' => Id::toBytes($user), 'site_id' => Id::toBytes($site), 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);

    $migration = require base_path('app/Modules/Identity/Database/migrations/2026_12_01_100000_accounts_roles_and_sites.php');
    (new ReflectionMethod($migration, 'renameRole'))->invoke($migration, 'admin', 'director', 'Directeur Général');
    (new IdentitySeeder)->run();

    expect(DB::table('roles')->where('id', $roleId)->value('code'))->toBe('director')
        ->and(DB::table('roles')->where('code', 'admin')->exists())->toBeFalse()
        ->and(app(PermissionResolver::class)->has($user, Permissions::USER_MANAGE, $site))->toBeTrue();
});

it('donne au directeur ses droits sur tous les sites, au gérant seulement sur le sien', function () {
    (new IdentitySeeder)->run();
    $dg = Fixtures::site('DG', 'headquarters');
    $shopA = Fixtures::site('SITE2');
    $shopB = Fixtures::site('SITE3');
    $director = Fixtures::user('director', $dg);
    $manager = Fixtures::user('manager', $shopA);
    $resolver = app(PermissionResolver::class);

    expect($resolver->has($director, Permissions::ROLE_ASSIGN, $shopB))->toBeTrue()
        ->and($resolver->has($manager, Permissions::SITE_VIEW, $shopA))->toBeTrue()
        ->and($resolver->has($manager, Permissions::SITE_VIEW, $shopB))->toBeFalse()
        ->and(app(Accounts::class)->visibleSiteIds($manager))->toBe([$shopA])
        ->and(app(Accounts::class)->visibleSiteIds($director))->toBeNull();
});

it('retire toute permission à un compte désactivé ou sur un site désactivé', function () {
    (new IdentitySeeder)->run();
    $site = Fixtures::site('SITE2');
    $closed = Fixtures::site('SITE9', active: false);
    $inactive = Fixtures::user('manager', $site, active: false);
    $onClosed = Fixtures::user('manager', $closed);
    $resolver = app(PermissionResolver::class);

    expect($resolver->permissionsFor($inactive, null))->toBe([])
        ->and($resolver->permissionsFor($onClosed, null))->toBe([]);
});

it('calcule les écrans accessibles de chaque rôle depuis ses permissions', function () {
    (new IdentitySeeder)->run();
    $screens = collect(app(Accounts::class)->roles())->pluck('screens', 'code');

    expect($screens['director'])->toBe([
        'Pilotage › Tableau de bord', 'Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Administration › Produits & tarifs', 'Administration › Utilisateurs', 'Administration › Rôles & droits', 'Administration › Sites & emplacements',
    ])->and($screens['controller'])->toBe($screens['director'])
        ->and($screens['manager'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Administration › Produits & tarifs', 'Administration › Utilisateurs', 'Administration › Sites & emplacements'])
        ->and($screens['central_storekeeper'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements'])
        ->and($screens['site_storekeeper'])->toBe($screens['central_storekeeper'])
        ->and($screens['purchasing'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements'])
        ->and($screens['cashier'])->toBe([]);
});

it('rend Magasin & stocks et Mouvements au Responsable Achats d’une base seedée avant le lot 2', function () {
    (new IdentitySeeder)->run();
    // État d'une base seedée avant 81ce39c : purchasing n'a que la consultation du catalogue.
    $roleId = DB::table('roles')->where('code', 'purchasing')->value('id');
    DB::table('role_permission')->where('role_id', $roleId)->delete();
    DB::table('role_permission')->insert([
        'role_id' => $roleId,
        'permission_id' => DB::table('permissions')->where('name', Permissions::PRODUCT_VIEW)->value('id'),
    ]);
    expect(collect(app(Accounts::class)->roles())->firstWhere('code', 'purchasing')['screens'])->toBe([]);

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_03_100000_sync_default_role_permissions.php'))->up();

    expect(rolePermissions('purchasing'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::STOCK_VIEW, Permissions::STOCK_VIEW_ALL_SITES])
        ->and(collect(app(Accounts::class)->roles())->firstWhere('code', 'purchasing')['screens'])
        ->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements']);
});
