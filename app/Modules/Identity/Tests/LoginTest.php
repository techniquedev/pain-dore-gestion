<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function loginAs(string $email, string $password = 'secret-secret'): Illuminate\Testing\TestResponse
{
    return test()->from('/login')->post('/login', ['email' => $email, 'password' => $password]);
}

it('connecte un compte actif, enregistre la date et remet le compteur à zéro', function () {
    $f = Fixtures::bakery();
    $id = Fixtures::user('baker', $f['site'], 'koffi@paindore.test');
    DB::table('users')->where('id', $id)->update(['failed_login_count' => 3]);

    loginAs('Koffi@PainDore.test')->assertRedirect('/dashboard');

    $this->assertAuthenticated();
    $row = DB::table('users')->where('id', $id)->first();
    expect($row->failed_login_count)->toBe(0)->and($row->last_login_at)->not->toBeNull();
});

it('verrouille le compte au 5e échec, même avec le bon mot de passe ensuite', function () {
    $f = Fixtures::bakery();
    Fixtures::user('baker', $f['site'], 'koffi@paindore.test');

    foreach (range(1, 4) as $i) {
        loginAs('koffi@paindore.test', 'mauvais')->assertSessionHasErrors(['email' => 'Adresse e-mail ou mot de passe incorrect.']);
    }
    loginAs('koffi@paindore.test', 'mauvais')->assertSessionHasErrors(['email' => 'Compte verrouillé après 5 tentatives incorrectes. Adressez-vous au Directeur Général.']);
    loginAs('koffi@paindore.test')->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuse la connexion d’un compte désactivé', function () {
    $f = Fixtures::bakery();
    Fixtures::user('baker', $f['site'], 'koffi@paindore.test', active: false);

    loginAs('koffi@paindore.test')->assertSessionHasErrors(['email' => 'Ce compte est désactivé. Adressez-vous au Directeur Général.']);

    $this->assertGuest();
});

it('déconnecte un compte désactivé pendant sa session', function () {
    $f = Fixtures::bakery();
    $id = Fixtures::user('baker', $f['site'], 'koffi@paindore.test');
    loginAs('koffi@paindore.test')->assertRedirect('/dashboard');
    $this->get('/home')->assertOk();

    DB::table('users')->where('id', $id)->update(['is_active' => false]);
    $this->app['auth']->forgetGuards();     // requête suivante : l'utilisateur est relu depuis la session, comme en production

    $this->get('/home')->assertRedirect('/login');
    $this->assertGuest();
});

it('« Se déconnecter » déconnecte et ramène à la connexion', function () {
    $f = Fixtures::bakery();
    $this->actingAs(App\Models\User::query()->findOrFail($f['cashier']));

    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});

it('affiche la page de connexion sans comptes de démonstration', function () {
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/login')->missing('accounts'));
});

it('oriente le directeur vers le tableau de bord DG, les autres vers l’accueil', function () {
    $f = Fixtures::bakery();

    $this->actingAs(App\Models\User::query()->findOrFail($f['admin']));
    $this->get('/dashboard')->assertRedirect('/overview');
    $this->get('/overview')->assertOk()->assertInertia(fn (Assert $page) => $page->component('overview'));

    $this->actingAs(App\Models\User::query()->findOrFail($f['cashier']));
    $this->get('/dashboard')->assertRedirect('/home');
    $this->get('/overview')->assertForbidden();
    $this->get('/home')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('home')
        ->where('auth.user.role_label', 'Caissière')
        ->where('auth.user.site_name', 'Le Pain Doré Cotonou')
        ->has('navigation', 2)
        ->where('navigation.0.key', 'production')
        ->has('navigation.0.screens', 1)
        ->where('navigation.0.screens.0.url', '/production/orders')     // en l'absence du responsable de production
        ->where('navigation.1.key', 'shop')
        ->where('navigation.1.screens.0.url', '/shop/register'));
});

it('construit le menu à partir des permissions', function () {
    $f = Fixtures::bakery();
    $this->actingAs(App\Models\User::query()->findOrFail($f['admin']));

    $this->get('/home')->assertInertia(fn (Assert $page) => $page
        ->where('navigation.0.key', 'pilotage')
        ->where('navigation.1.key', 'production')
        ->where('navigation.1.screens.0.url', '/production')
        ->where('navigation.2.key', 'stocks')
        ->where('navigation.2.screens.0.url', '/stocks')
        ->where('navigation.2.screens.1.url', '/stocks/movements')
        ->where('navigation.3.key', 'shop')
        ->where('navigation.3.screens.0.url', '/shop/sales')
        ->where('navigation.4.key', 'admin')
        ->where('navigation.4.label', 'Administration')
        ->where('navigation.4.screens.0.url', '/admin/products')
        ->has('navigation', 5));
});

it('redirige la racine et un visiteur vers la connexion', function () {
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/home')->assertRedirect('/login');
    $this->get('/settings/appearance')->assertNotFound();
});

it('ouvre au contrôleur les alertes de caisse et les caisses bloquées, rien d’autre', function () {
    $this->seed(DemoSeeder::class);
    $this->post('/login', ['email' => 'controleur.site2@paindore.demo', 'password' => IdentityDemoSeeder::password()])->assertRedirect('/dashboard');

    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('auth.user.role_label', 'Contrôleur')->where('blockedRegisters', 1)
        ->where('navigation', fn ($groups) => collect($groups)->pluck('screens')->flatten(1)->pluck('url')->all() === ['/alerts', '/shop/blocks']));
});
