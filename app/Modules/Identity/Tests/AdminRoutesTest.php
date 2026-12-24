<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function signIn(string $userId): User
{
    $user = User::query()->findOrFail($userId);
    test()->actingAs($user);

    return $user;
}

dataset('pages admin', [
    'utilisateurs' => ['/admin/users', 'admin/users/index'],
    'création de compte' => ['/admin/users/create', 'admin/users/create'],
    'rôles & droits' => ['/admin/roles', 'admin/roles/index'],
    'sites & emplacements' => ['/admin/sites', 'admin/sites/index'],
]);

it('redirige un visiteur non connecté vers la connexion', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with('pages admin');

it('refuse les pages d’administration à la caissière', function (string $url) {
    $f = Fixtures::bakery();
    signIn($f['cashier']);

    $this->get($url)->assertForbidden();
})->with('pages admin');

it('ouvre les pages d’administration au directeur', function (string $url, string $component) {
    $f = Fixtures::bakery();
    signIn($f['admin']);

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
})->with('pages admin');

it('liste les comptes avec poste, site et statut, filtrables par site et rôle', function () {
    $f = Fixtures::bakery();
    signIn($f['admin']);

    $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page
        ->has('users', 2)
        ->where('users.0.name', 'Admin')
        ->where('users.0.assignments.0.role_label', 'Directeur Général')
        ->where('users.0.assignments.0.site_code', 'SITE-90')
        ->where('users.1.is_active', true)
        ->where('can.manage', true)
        ->where('can.create', false));     // serveur de site : création réservée au central

    $this->get('/admin/users?role=cashier')->assertInertia(fn (Assert $page) => $page
        ->has('users', 1)->where('users.0.name', 'Cashier'));
    $this->get('/admin/users?site='.Fixtures::site('SITE-99'))->assertInertia(fn (Assert $page) => $page->has('users', 0));
});

it('montre au gérant les seuls comptes de son site, en lecture', function () {
    $f = Fixtures::bakery();
    $other = Fixtures::site('SITE-99');
    Fixtures::user('baker', $other);
    signIn(Fixtures::user('manager', $f['site']));

    $this->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('users', 3)            // directeur, caissière et gérant du site SITE-90, pas le boulanger de SITE-99
        ->has('sites', 1)
        ->where('can.manage', false));
    $this->get('/admin/users/create')->assertForbidden();
    $this->post('/admin/users/'.$f['cashier'].'/deactivate')->assertForbidden();
});

it('crée un compte avec rôle, site et PIN depuis l’écran (central)', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['admin']);

    $this->post('/admin/users', [
        'name' => 'Afi Caissière', 'email' => 'afi@paindore.test', 'password' => 'motdepasse',
        'password_confirmation' => 'motdepasse', 'pin' => '4321', 'site_id' => $f['site'], 'role' => 'cashier',
    ])->assertRedirect('/admin/users')->assertSessionHasNoErrors();

    $row = DB::table('users')->where('email', 'afi@paindore.test')->first();
    expect($row)->not->toBeNull()
        ->and($row->pin_hash)->not->toBe('4321')
        ->and(DB::table('user_site_roles')->where('user_id', $row->id)->count())->toBe(1);
});

it('valide le formulaire de création et renvoie les erreurs en français', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['admin']);

    $this->from('/admin/users/create')->post('/admin/users', [
        'name' => '', 'email' => 'pas-un-email', 'password' => 'court', 'password_confirmation' => 'autre',
        'pin' => '12', 'site_id' => 'x', 'role' => '',
    ])->assertRedirect('/admin/users/create')
        ->assertSessionHasErrors(['name', 'email', 'password', 'site_id', 'role', 'pin' => 'Le code PIN doit contenir 4 à 6 chiffres.']);

    expect(session('errors')->first('name'))->toBe('Le champ nom est obligatoire.');
});

it('renvoie la règle métier violée sous forme d’erreur de formulaire (mode site)', function () {
    $f = Fixtures::bakery();
    signIn($f['admin']);

    $this->from('/admin/users/create')->post('/admin/users', [
        'name' => 'Afi', 'email' => 'afi@paindore.test', 'password' => 'motdepasse',
        'password_confirmation' => 'motdepasse', 'pin' => '4321', 'site_id' => $f['site'], 'role' => 'cashier',
    ])->assertRedirect('/admin/users/create')
        ->assertSessionHasErrors(['action' => 'La création des comptes se fait uniquement en ligne, sur le central.']);
});

it('refuse la création de compte à la caissière', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['cashier']);

    $this->post('/admin/users', [
        'name' => 'X', 'email' => 'x@paindore.test', 'password' => 'motdepasse',
        'password_confirmation' => 'motdepasse', 'pin' => '4321', 'site_id' => $f['site'], 'role' => 'director',
    ])->assertForbidden();
    expect(DB::table('users')->where('email', 'x@paindore.test')->exists())->toBeFalse();
});

it('désactive, réactive et déverrouille depuis l’écran', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['admin']);

    $this->post("/admin/users/{$f['cashier']}/deactivate")->assertRedirect()->assertSessionHas('success', 'Compte désactivé.');
    $this->post("/admin/users/{$f['cashier']}/reactivate")->assertSessionHas('success', 'Compte réactivé.');
    DB::table('users')->where('id', $f['cashier'])->update(['locked_at' => now('UTC'), 'failed_login_count' => 5]);
    $this->post("/admin/users/{$f['cashier']}/unlock")->assertSessionHas('success', 'Compte déverrouillé.');

    expect(DB::table('users')->where('id', $f['cashier'])->value('locked_at'))->toBeNull();
});

it('refuse désactivation, réactivation et déverrouillage à la caissière', function (string $action) {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['cashier']);

    $this->post("/admin/users/{$f['admin']}/{$action}")->assertForbidden();
})->with(['deactivate', 'reactivate', 'unlock']);

it('affiche la matrice rôles → écrans', function () {
    $f = Fixtures::bakery();
    signIn($f['admin']);

    $this->get('/admin/roles')->assertInertia(fn (Assert $page) => $page
        ->has('roles', 14)
        ->where('roles.0.label', 'Directeur Général')
        ->where('roles.0.screens', ['Pilotage › Tableau de bord', 'Pilotage › Alertes', 'Production › Production', 'Production › Objectifs du jour', 'Production › Commandes', 'Production › Demandes de matières', 'Production › Demandes de produits laitiers', 'Stocks › Magasin & stocks', 'Stocks › Mouvements', 'Stocks › Bons de livraison', 'Stocks › Sorties vers les ateliers', 'Stocks › Inventaire', 'Stocks › Mise en rayon', 'Stocks › Évolution', 'Boutique › Tickets', 'Boutique › Mes ventes', 'Boutique › Sessions de caisse', 'Boutique › Caisses bloquées', 'Boutique › Remise des recettes', 'Administration › Produits & tarifs', 'Administration › Utilisateurs', 'Administration › Rôles & droits', 'Administration › Sites & emplacements'])
        ->where('roles.11.label', 'Caissière')
        ->where('roles.11.screens', ['Production › Commandes', 'Boutique › Caisse', 'Boutique › Tickets', 'Boutique › Mes ventes', 'Boutique › Sessions de caisse', 'Boutique › Remise des recettes']));
});

it('affiche chaque site avec ses emplacements', function () {
    $f = Fixtures::bakery();
    DB::table('warehouses')->where('id', $f['warehouse'])->delete();     // un seul magasin général : celui de SITE-01
    Fixtures::central();
    app(IdentityDemoSeeder::class)->run();
    app(InventoryDemoSeeder::class)->run();
    signIn((string) DB::table('users')->where('email', 'directeur@paindore.demo')->value('id'));

    $this->get('/admin/sites')->assertInertia(fn (Assert $page) => $page
        ->has('sites', 5)
        ->where('sites.0.code', 'SITE-01')
        ->where('sites.0.type_label', 'Site principal (magasin général)')
        ->where('sites.0.type_short_label', 'Principal')
        ->where('sites.0.produces', ['bakery', 'pastry', 'dairy'])->where('sites.1.produces', ['bakery', 'pastry'])->where('sites.2.produces', [])
        ->has('sites.0.locations', 7)
        ->where('sites.0.locations.0.code', 'SITE-01-E01')
        ->where('sites.0.locations.0.name', 'Magasin général')
        ->where('sites.1.locations.0.name', 'Boulangerie-Pâtisserie')
        ->where('can.manage', true));
});

it('crée, modifie, désactive et réactive un site depuis l’écran (central)', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn($f['admin']);

    $this->post('/admin/sites', ['name' => 'Boutique C', 'type' => 'shop'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Site créé.');
    $id = (string) DB::table('sites')->where('code', 'SITE-91')->value('id');
    $this->put("/admin/sites/{$id}", ['name' => 'Boutique C', 'type' => 'shop', 'address' => 'Akpakpa', 'produces_bakery' => true])->assertSessionHasNoErrors();
    $this->post("/admin/sites/{$id}/deactivate")->assertSessionHas('success', 'Site désactivé.');
    $this->post("/admin/sites/{$id}/reactivate")->assertSessionHas('success', 'Site réactivé.');

    expect(DB::table('sites')->where('code', 'SITE-91')->value('address'))->toBe('Akpakpa')
        ->and(DB::table('warehouses')->where('site_id', $id)->where('type', 'workshop_bakery')->value('is_active'))->toBeTrue();
});

it('refuse la gestion des sites au gérant (lecture seule)', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    signIn(Fixtures::user('manager', $f['site']));

    $this->get('/admin/sites')->assertOk();
    $this->post('/admin/sites', ['name' => 'Boutique C', 'type' => 'shop'])->assertForbidden();
    $this->put("/admin/sites/{$f['site']}", ['name' => 'X', 'type' => 'shop'])->assertForbidden();
    $this->post("/admin/sites/{$f['site']}/deactivate")->assertForbidden();
});
