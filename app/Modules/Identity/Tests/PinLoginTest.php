<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Database\Seeders\DemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, DemoSeeder::class]);
});

function pinUser(): User
{
    return User::query()->where('email', 'caissiere@paindore.demo')->firstOrFail();
}

/** Connexion par mot de passe puis déconnexion ; renvoie le cookie du poste. */
function pinEnrol(bool $remember = true): ?string
{
    $response = test()->post('/login', ['email' => 'caissiere@paindore.demo', 'password' => DemoSeeder::password(), 'remember_pin' => $remember]);
    $cookie = $response->getCookie('pd_pin')?->getValue();
    test()->post('/logout');
    app('auth')->forgetGuards();

    return $cookie;
}

it('propose le PIN sur un poste activé par une connexion avec mot de passe, et connecte', function () {
    $cookie = pinEnrol();

    $this->withCookie('pd_pin', $cookie)->get('/login')->assertInertia(fn (Assert $page) => $page
        ->has('pinAccounts', 1)->where('pinAccounts.0.name', pinUser()->name));
    $this->withCookie('pd_pin', $cookie)->post('/login/pin', ['account' => pinUser()->id, 'pin' => DemoSeeder::pin()])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs(pinUser());
});

it('refuse le PIN sur un poste non activé', function () {
    expect(pinEnrol(remember: false))->toBeNull();

    $this->post('/login/pin', ['account' => pinUser()->id, 'pin' => DemoSeeder::pin()])->assertSessionHasErrors('pin');
    $this->assertGuest();
});

it('verrouille le compte après 5 PIN faux', function () {
    $cookie = pinEnrol();
    $wrong = DemoSeeder::pin() === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $i) {
        $this->withCookie('pd_pin', $cookie)->post('/login/pin', ['account' => pinUser()->id, 'pin' => $wrong])->assertSessionHasErrors('pin');
    }
    $this->withCookie('pd_pin', $cookie)->post('/login/pin', ['account' => pinUser()->id, 'pin' => DemoSeeder::pin()])->assertSessionHasErrors('pin');
    expect(pinUser()->locked_at)->not->toBeNull();
    $this->assertGuest();
});

it('retire le compte du poste si son mot de passe change, s’il est désactivé ou à la demande', function () {
    $cookie = pinEnrol();
    $page = fn () => $this->withCookie('pd_pin', $cookie)->get('/login');

    $removed = $this->withCookie('pd_pin', $cookie)->delete('/login/pin/'.pinUser()->id);
    expect($removed->getCookie('pd_pin')?->getValue())->toBe('[]');

    DB::table('users')->where('id', pinUser()->id)->update(['is_active' => false]);
    $page()->assertInertia(fn (Assert $p) => $p->has('pinAccounts', 0));

    DB::table('users')->where('id', pinUser()->id)->update(['is_active' => true, 'password' => 'autre-hachage']);
    $page()->assertInertia(fn (Assert $p) => $p->has('pinAccounts', 0));
});

it('connecte avec l’identifiant court, accents et majuscules compris', function () {
    $this->post('/login', ['email' => ' Caissière ', 'password' => DemoSeeder::password()])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs(pinUser());
});

it('refuse un identifiant court partagé par deux comptes', function () {
    DB::table('users')->where('email', 'achats@paindore.demo')->update(['email' => 'caissiere@autre.test']);

    $this->post('/login', ['email' => 'caissiere', 'password' => DemoSeeder::password()])->assertSessionHasErrors('email');
    $this->assertGuest();
});
