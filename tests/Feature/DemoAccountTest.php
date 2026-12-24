<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

/*
| POST demo/account : connexion en un clic à un compte de démo, sans mot de passe.
| Ouverte seulement en local, avec PAIN_DORE_DEMO_LOGIN, tant que les comptes de démo existent.
*/

beforeEach(function () {
    // Hors de l'environnement « testing », le jeton CSRF serait vérifié avant la route (419).
    $this->withoutMiddleware(ValidateCsrfToken::class);
    config(['pain_dore.demo_login' => true]);
});

function demoAccountEnvironment(string $environment): void
{
    // Hors « testing », le mot de passe de démo vient du .env : on y reporte celui tiré pour ce test.
    config(['pain_dore.demo_password' => IdentityDemoSeeder::password(), 'pain_dore.demo_pin' => IdentityDemoSeeder::pin()]);
    app()->detectEnvironment(fn () => $environment);
}

function demoAccountId(string $email): string
{
    return (string) DB::table('users')->where('email', $email)->value('id');
}

it('connecte au compte de démo choisi, en local', function () {
    $this->seed(DemoSeeder::class);
    demoAccountEnvironment('local');

    $this->post('/demo/account', ['account' => demoAccountId('boulanger@paindore.demo')])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs(User::query()->findOrFail(demoAccountId('boulanger@paindore.demo')));
});

it('répond 404 en production, même avec le réglage actif et les comptes présents', function () {
    $this->seed(DemoSeeder::class);
    demoAccountEnvironment('production');

    $this->post('/demo/account', ['account' => demoAccountId('directeur@paindore.demo')])->assertNotFound();

    $this->assertGuest();
});

it('répond 404 sur Render (staging), même avec le réglage actif', function () {
    $this->seed(DemoSeeder::class);
    demoAccountEnvironment('staging');
    $account = ['account' => demoAccountId('directeur@paindore.demo')];

    $this->post('https://paindore.onrender.com/demo/account', $account)->assertNotFound();
    $this->post('/demo/account', $account)->assertNotFound();

    $this->assertGuest();
});

it('répond 404 sans le réglage PAIN_DORE_DEMO_LOGIN', function () {
    $this->seed(DemoSeeder::class);
    demoAccountEnvironment('local');
    config(['pain_dore.demo_login' => false]);

    $this->post('/demo/account', ['account' => demoAccountId('directeur@paindore.demo')])->assertNotFound();

    $this->assertGuest();
});

it('répond 404 quand les comptes de démo ont été purgés, même pour un vrai compte', function () {
    $f = Fixtures::bakery();       // base sans compte de démo, comme après demo:purge
    demoAccountEnvironment('local');

    $this->post('/demo/account', ['account' => $f['admin']])->assertNotFound();
    $this->post('/demo/account')->assertNotFound();

    $this->assertGuest();
});

it('refuse un compte hors de la liste de démo', function () {
    $this->seed(DemoSeeder::class);
    $real = Fixtures::user('director', (string) DB::table('sites')->where('code', 'SITE-04')->value('id'));
    demoAccountEnvironment('local');

    $this->post('/demo/account', ['account' => $real])->assertSessionHasErrors('account');

    $this->assertGuest();
});
