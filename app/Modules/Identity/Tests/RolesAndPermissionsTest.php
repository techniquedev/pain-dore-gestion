<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Actions\AssignRole;
use App\Modules\Identity\Application\Actions\DeactivateUser;
use App\Modules\Identity\Application\Actions\ReactivateUser;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\BusinessRuleViolation;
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

it('crée les 14 rôles avec leurs libellés français, sans doublon au second passage', function () {
    (new IdentitySeeder)->run();
    (new IdentitySeeder)->run();

    expect(DB::table('roles')->pluck('label', 'code')->all())->toEqual([
        'director' => 'Directeur Général', 'manager' => 'Gérant', 'sales_agent' => 'Agent commercial',
        'purchasing' => 'Responsable Service Achats', 'central_storekeeper' => 'Magasinier général', 'baker' => 'Boulanger',
        'production_manager' => 'Responsable de production', 'oven_operator' => 'Enfourneur', 'pastry_operator' => 'Pâtissier', 'dairy_producer' => 'Producteur laitier', 'shopkeeper' => 'Boutiquier',
        'cashier' => 'Caissière', 'cash_controller' => 'Contrôleur', 'driver' => 'Livreur',
    ])->and(DB::table('permissions')->count())->toBe(count(Permissions::all()));
});

it('applique la matrice B.3 de la semaine 4', function () {
    (new IdentitySeeder)->run();
    $writes = [
        Permissions::USER_MANAGE, Permissions::ROLE_ASSIGN, Permissions::SITE_MANAGE, Permissions::PRODUCT_CREATE,
        Permissions::PRODUCT_UPDATE, Permissions::PRICE_UPDATE, Permissions::RECIPE_MANAGE, Permissions::MOVEMENT_IN,
        Permissions::MOVEMENT_OUT, Permissions::MOVEMENT_ADJUST, Permissions::COUNT_MANAGE, Permissions::TRANSFER_MANAGE,
        Permissions::CONFLICT_RESOLVE, Permissions::DELIVERY_CREATE, Permissions::DELIVERY_SEND, Permissions::ALERT_MANAGE,
        Permissions::ISSUE_CREATE, Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE, Permissions::THRESHOLD_MANAGE, Permissions::SALE_CREATE,
    ];

    expect(array_values(array_diff(array_keys(Permissions::all()), rolePermissions('director'))))->toEqualCanonicalizing([
        Permissions::BAKERY_OPERATE, Permissions::OVEN_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE, Permissions::DAIRY_REQUEST, Permissions::SALE_CREATE, Permissions::DELIVERY_RECEIVE,
    ])
        // Le contrôleur : la caisse seulement. La direction et le gérant débloquent aussi (24/12/2026).
        ->and(rolePermissions('cash_controller'))->toEqualCanonicalizing([Permissions::CASH_ALERT_VIEW, Permissions::CASH_BLOCK_VIEW, Permissions::CASH_BLOCK_RELEASE])
        // La direction peut tout ce que font les achats.
        ->and(array_diff(rolePermissions('purchasing'), rolePermissions('director')))->toBe([])
        ->and(rolePermissions('baker'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::BAKERY_OPERATE])
        ->and(rolePermissions('oven_operator'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::OVEN_OPERATE])
        // Il planifie, demande, surveille et traite les alertes de production de son site, sans fabriquer.
        ->and(rolePermissions('production_manager'))->toEqualCanonicalizing([
            Permissions::PRODUCT_VIEW, Permissions::PRODUCTION_VIEW, Permissions::TARGET_MANAGE, Permissions::MATERIAL_REQUEST,
            Permissions::ORDER_MANAGE, Permissions::PRODUCTION_ALERT_VIEW, Permissions::PRODUCTION_ALERT_MANAGE,
        ])
        ->and(rolePermissions('cashier'))->toContain(Permissions::ORDER_CREATE)
        ->and(rolePermissions('shopkeeper'))->not->toContain(Permissions::ORDER_CREATE)
        ->and(rolePermissions('pastry_operator'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::PASTRY_OPERATE])
        ->and(rolePermissions('dairy_producer'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::DAIRY_OPERATE])
        // Le gérant demande, la direction seule décide.
        ->and(rolePermissions('manager'))->toContain(Permissions::DAIRY_REQUEST)->not->toContain(Permissions::DAIRY_REQUEST_DECIDE)
        ->and(rolePermissions('sales_agent'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::STOCK_VIEW, Permissions::STOCK_VIEW_FINISHED, Permissions::DELIVERY_RECEIVE])
        ->and(rolePermissions('central_storekeeper'))->toContain(Permissions::MOVEMENT_IN, Permissions::MOVEMENT_OUT, Permissions::COUNT_MANAGE,
            Permissions::PRODUCT_CREATE, Permissions::PRODUCT_UPDATE, Permissions::PRODUCT_DELETE, Permissions::DELIVERY_SEND, Permissions::DELIVERY_VIEW_SENT, Permissions::ISSUE_CREATE, Permissions::SHELF_STOCK)
        ->and(rolePermissions('central_storekeeper'))->not->toContain(Permissions::DELIVERY_RECEIVE)
        // Sans magasinier de site, le gérant réceptionne et enregistre les sorties et rebuts de son site.
        ->and(array_values(array_intersect(rolePermissions('manager'), $writes)))->toEqualCanonicalizing([Permissions::MOVEMENT_OUT])
        // Sortie sans demande vers un atelier : direction seulement.
        ->and(rolePermissions('central_storekeeper'))->not->toContain(Permissions::ISSUE_DIRECT)
        ->and(rolePermissions('manager'))->toContain(Permissions::DELIVERY_RECEIVE)
        ->and(rolePermissions('manager'))->toContain(Permissions::USER_VIEW, Permissions::SITE_VIEW, Permissions::PRODUCTION_VIEW, Permissions::SALE_VIEW, Permissions::SALE_CANCEL)
        ->and(rolePermissions('manager'))->not->toContain(Permissions::ALL_SITES)
        ->and(rolePermissions('purchasing'))->toEqualCanonicalizing([Permissions::PRODUCT_VIEW, Permissions::STOCK_VIEW, Permissions::STOCK_VIEW_ALL_SITES]);

    expect(rolePermissions('shopkeeper'))->toBe([Permissions::PRODUCT_VIEW, Permissions::SALE_CREATE])
        ->and(rolePermissions('cashier'))->toBe([Permissions::PRODUCT_VIEW, Permissions::ORDER_CREATE, Permissions::SALE_CREATE]);
    expect(rolePermissions('driver'))->toBe([Permissions::PRODUCT_VIEW]);
    // Montants, écarts (livraisons, caisses) et leurs alertes, toutes les quantités reçues : direction seulement.
    foreach (array_keys(Permissions::defaultRoles()) as $role) {
        if ($role !== 'director') {
            expect(array_intersect(rolePermissions($role), [Permissions::VALUE_VIEW, Permissions::ALERT_MANAGE, Permissions::DELIVERY_VIEW_RECEIVED, Permissions::CASH_GAP_VIEW]))->toBe([]);
        }
    }
    foreach (Permissions::all() as $name => $label) {
        expect(explode('.', $name)[0])->toBeIn(['identity', 'catalog', 'inventory', 'production', 'sales', 'sync']);
    }
});

it('renomme le rôle admin en director : les comptes existants le gardent', function () {
    $now = now('UTC');
    $roleId = Id::generate();
    DB::table('roles')->insert(['id' => $roleId, 'code' => 'admin', 'label' => 'Administrateur', 'created_at' => $now, 'updated_at' => $now]);
    $site = Fixtures::site('SITE-90');
    $user = Id::generate();
    DB::table('users')->insert(['id' => $user, 'name' => 'Admin', 'email' => 'a@paindore.test', 'password' => 'x', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('user_site_roles')->insert(['id' => Id::generate(), 'user_id' => $user, 'site_id' => $site, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);

    $migration = require base_path('app/Modules/Identity/Database/migrations/2026_12_01_100000_accounts_roles_and_sites.php');
    (new ReflectionMethod($migration, 'renameRole'))->invoke($migration, 'admin', 'director', 'Directeur Général');
    (new IdentitySeeder)->run();

    expect(DB::table('roles')->where('id', $roleId)->value('code'))->toBe('director')
        ->and(DB::table('roles')->where('code', 'admin')->exists())->toBeFalse()
        ->and(app(PermissionResolver::class)->has($user, Permissions::USER_MANAGE, $site))->toBeTrue();
});

it('donne au directeur ses droits sur tous les sites, au gérant seulement sur le sien', function () {
    (new IdentitySeeder)->run();
    $dg = Fixtures::site('SITE-94', 'headquarters');
    $shopA = Fixtures::site('SITE-92');
    $shopB = Fixtures::site('SITE-93');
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
    $site = Fixtures::site('SITE-92');
    $closed = Fixtures::site('SITE-99', active: false);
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
        'Pilotage › Tableau de bord', 'Pilotage › Alertes', 'Production › Production', 'Production › Objectifs du jour', 'Production › Commandes', 'Production › Demandes de matières', 'Production › Demandes de produits laitiers', 'Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Bons de livraison', 'Stocks › Sorties vers les ateliers', 'Stocks › Inventaire', 'Stocks › Mise en rayon', 'Stocks › Évolution', 'Boutique › Tickets', 'Boutique › Mes ventes', 'Boutique › Sessions de caisse', 'Boutique › Caisses bloquées', 'Boutique › Remise des recettes', 'Administration › Produits & tarifs', 'Administration › Utilisateurs', 'Administration › Rôles & droits', 'Administration › Sites & emplacements',
    ])->and($screens['sales_agent'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Bons de livraison', 'Stocks › Réception de la production', 'Stocks › Évolution'])
        ->and($screens['manager'])->toBe(['Pilotage › Alertes', 'Production › Production', 'Production › Demandes de produits laitiers', 'Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Bons de livraison', 'Stocks › Réception de la production', 'Stocks › Mise en rayon', 'Stocks › Évolution', 'Boutique › Tickets', 'Boutique › Mes ventes', 'Boutique › Sessions de caisse', 'Boutique › Caisses bloquées', 'Boutique › Remise des recettes', 'Administration › Produits & tarifs', 'Administration › Utilisateurs', 'Administration › Sites & emplacements'])
        ->and($screens['central_storekeeper'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Bons de livraison', 'Stocks › Sorties vers les ateliers', 'Stocks › Inventaire', 'Stocks › Mise en rayon', 'Stocks › Évolution', 'Administration › Produits & tarifs'])
        ->and($screens['purchasing'])->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Évolution'])
        ->and($screens['baker'])->toBe(['Production › À produire', 'Production › Réception des matières', 'Production › Nouvelle pétrissée', 'Production › Mes lots', 'Production › Suivi des rebuts', 'Production › Historique et rendement', 'Production › Stocks d’atelier'])
        ->and($screens['oven_operator'])->toBe(['Production › Four', 'Production › Répartition par site', 'Production › Mes lots', 'Production › Suivi des rebuts'])
        ->and($screens['production_manager'])->toBe(['Pilotage › Alertes', 'Production › Production', 'Production › Objectifs du jour', 'Production › Commandes', 'Production › Demandes de matières'])
        ->and($screens['pastry_operator'])->toBe(['Production › À produire', 'Production › Réception des matières', 'Production › Nouvelle production', 'Production › Répartition par site', 'Production › Mes lots et péremptions', 'Production › Suivi des rebuts', 'Production › Stocks d’atelier'])
        ->and($screens['dairy_producer'])->toBe(['Production › Demandes de produits laitiers', 'Production › Réception des matières', 'Production › Nouvelle production', 'Production › Répartition par site', 'Production › Mes lots et péremptions', 'Production › Suivi des rebuts', 'Production › Stocks d’atelier'])
        ->and($screens['cashier'])->toBe(['Production › Commandes', 'Boutique › Caisse', 'Boutique › Tickets', 'Boutique › Mes ventes', 'Boutique › Sessions de caisse', 'Boutique › Remise des recettes'])
        ->and($screens['cash_controller'])->toBe(['Pilotage › Alertes', 'Boutique › Caisses bloquées'])
        ->and($screens['driver'])->toBe([]);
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
        ->toBe(['Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Évolution']);
});

it('donne au gérant les alertes de péremption par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->where('name', Permissions::EXPIRY_VIEW)->delete();
    expect(rolePermissions('manager'))->not->toContain(Permissions::EXPIRY_VIEW);

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_08_510000_expiry_view_permission.php'))->up();
    expect(rolePermissions('manager'))->toContain(Permissions::EXPIRY_VIEW)->and(rolePermissions('director'))->toContain(Permissions::EXPIRY_VIEW);
});

it('donne au responsable de production le traitement de ses alertes par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->where('name', Permissions::PRODUCTION_ALERT_MANAGE)->delete();
    expect(rolePermissions('production_manager'))->not->toContain(Permissions::PRODUCTION_ALERT_MANAGE);

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_17_800000_production_alert_handling.php'))->up();
    expect(rolePermissions('production_manager'))->toContain(Permissions::PRODUCTION_ALERT_MANAGE)->and(rolePermissions('manager'))->not->toContain(Permissions::PRODUCTION_ALERT_MANAGE);
});

it('retire au responsable de production la vue de tous les sites par migration', function () {
    (new IdentitySeeder)->run();
    $permission = Id::generate();
    DB::table('permissions')->insert(['id' => $permission, 'name' => 'production.batch.view_all_sites', 'label' => 'Ancien droit', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('role_permission')->insert(['role_id' => DB::table('roles')->where('code', 'production_manager')->value('id'), 'permission_id' => $permission]);

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_18_400000_production_manager_per_site.php'))->up();
    expect(DB::table('permissions')->where('id', $permission)->exists())->toBeFalse()
        ->and(rolePermissions('production_manager'))->not->toContain('production.batch.view_all_sites')->toContain(Permissions::PRODUCTION_VIEW);
});

it('crée le producteur laitier et les demandes laitières par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('roles')->where('code', Permissions::DAIRY_PRODUCER_ROLE)->delete();
    DB::table('permissions')->where('name', 'like', 'production.dairy_request.%')->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_17_900000_dairy_producer_role.php'))->up();
    expect(rolePermissions('dairy_producer'))->toContain(Permissions::DAIRY_OPERATE)->and(rolePermissions('manager'))->toContain(Permissions::DAIRY_REQUEST)
        ->and(rolePermissions('director'))->toContain(Permissions::DAIRY_REQUEST_DECIDE);
});

it('donne les droits de la caisse par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->where('name', 'like', 'sales.%')->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_08_620000_sales_permissions.php'))->up();
    expect(rolePermissions('cashier'))->toContain(Permissions::SALE_CREATE)->and(rolePermissions('manager'))->toContain(Permissions::SALE_CANCEL);
});

it('retire la caisse à l’agent commercial par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('role_permission')->insert([
        'role_id' => DB::table('roles')->where('code', 'sales_agent')->value('id'),
        'permission_id' => DB::table('permissions')->where('name', Permissions::SALE_CREATE)->value('id'),
    ]);

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_17_500000_sales_agent_never_sells.php'))->up();
    expect(rolePermissions('sales_agent'))->not->toContain(Permissions::SALE_CREATE)->toContain(Permissions::DELIVERY_RECEIVE)
        ->and(rolePermissions('shopkeeper'))->toContain(Permissions::SALE_CREATE);
});

it('donne mise en rayon, caisse oubliée et remise par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    $new = [Permissions::SHELF_STOCK, Permissions::SESSION_CLOSE, Permissions::HANDOVER_CONFIRM];
    DB::table('permissions')->whereIn('name', $new)->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_08_730000_shelf_and_handover_permissions.php'))->up();
    expect(array_diff($new, rolePermissions('manager')))->toBe([])->and(array_diff($new, rolePermissions('director')))->toBe([])
        ->and(array_values(array_intersect($new, rolePermissions('central_storekeeper'))))->toBe([Permissions::SHELF_STOCK])
        ->and(array_intersect($new, rolePermissions('cashier')))->toBe([]);
});

it('donne le déplacement entre emplacements à la direction seule, par migration', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->where('name', Permissions::SHELF_MOVE)->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_18_100000_shelf_move_permission.php'))->up();
    foreach (array_keys(Permissions::defaultRoles()) as $role) {
        expect(in_array(Permissions::SHELF_MOVE, rolePermissions($role), true))->toBe($role === 'director', $role);
    }
});

it('donne la suppression à la direction et au magasinier général, la réactivation à la direction seule, par migration', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->whereIn('name', [Permissions::PRODUCT_DELETE, Permissions::PRODUCT_RESTORE])->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_18_200000_product_removal_permissions.php'))->up();
    foreach (array_keys(Permissions::defaultRoles()) as $role) {
        expect(in_array(Permissions::PRODUCT_DELETE, rolePermissions($role), true))->toBe(in_array($role, ['director', 'central_storekeeper'], true), $role)
            ->and(in_array(Permissions::PRODUCT_RESTORE, rolePermissions($role), true))->toBe($role === 'director', $role);
    }
});

it('rend à la direction la confirmation des remises et lui laisse celle des versements, par migration', function () {
    (new IdentitySeeder)->run();
    DB::table('permissions')->where('name', Permissions::REMITTANCE_CONFIRM)->delete();
    $director = DB::table('roles')->where('code', 'director')->value('id');
    DB::table('role_permission')->where('role_id', $director)->where('permission_id', DB::table('permissions')->where('name', Permissions::HANDOVER_CONFIRM)->value('id'))->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_10_410000_director_confirms_handovers.php'))->up();
    expect(rolePermissions('director'))->toContain(Permissions::REMITTANCE_CONFIRM)->toContain(Permissions::HANDOVER_CONFIRM)
        ->and(rolePermissions('manager'))->toContain(Permissions::HANDOVER_CONFIRM)->not->toContain(Permissions::REMITTANCE_CONFIRM);
});

it('crée le contrôleur et ses droits par migration, sans relancer le seeder', function () {
    (new IdentitySeeder)->run();
    DB::table('roles')->where('code', Permissions::CONTROLLER_ROLE)->delete();
    DB::table('permissions')->where('name', 'like', 'sales.block.%')->delete();

    (require base_path('app/Modules/Identity/Database/migrations/2026_12_18_600000_cash_controller_role.php'))->up();
    expect(rolePermissions('cash_controller'))->toContain(Permissions::CASH_BLOCK_RELEASE)
        ->and(rolePermissions('director'))->toContain(Permissions::CASH_BLOCK_VIEW)->toContain(Permissions::CASH_BLOCK_RELEASE);
});

it('n’accepte qu’un contrôleur actif par site', function () {
    config(['pain_dore.role' => 'central', 'pain_dore.site_id' => null]);
    (new IdentitySeeder)->run();
    $director = Fixtures::user('director', Fixtures::site('SITE-94', 'headquarters'));
    [$shopA, $shopB] = [Fixtures::site('SITE-92'), Fixtures::site('SITE-93')];
    $first = Fixtures::user('cash_controller', $shopA);
    $second = Fixtures::user('cash_controller', $shopB);
    $assign = app(AssignRole::class);

    expect(fn () => $assign->handle($director, $second, $shopA, 'cash_controller'))->toThrow(BusinessRuleViolation::class, 'SITE-92 a déjà un contrôleur');
    app(DeactivateUser::class)->handle($director, $first);
    $assign->handle($director, $second, $shopA, 'cash_controller');
    expect(fn () => app(ReactivateUser::class)->handle($director, $first))->toThrow(BusinessRuleViolation::class, 'un seul par site');
});
