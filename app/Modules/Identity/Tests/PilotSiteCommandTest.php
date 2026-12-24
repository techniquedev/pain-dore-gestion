<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** @return array<string, array{0: string, 1: string}> e-mail => [mot de passe, PIN], lus dans le tableau affiché */
function pilotSiteCredentials(string $output): array
{
    preg_match_all('/^\| [^|]+ \| (\S+) \| `([^`]+)` \| (\d+) \|$/m', $output, $rows, PREG_SET_ORDER);

    return collect($rows)->mapWithKeys(fn (array $row) => [$row[1] => [$row[2], $row[3]]])->all();
}

it('crée le site pilote, ses emplacements et ses 4 comptes, mots de passe tirés au hasard', function () {
    Fixtures::central();

    expect(Artisan::call('site:pilote', ['nom' => 'Vodjè', '--domaine' => 'paindore.test']))->toBe(0);
    $credentials = pilotSiteCredentials(Artisan::output());

    $site = DB::table('sites')->sole();
    expect($site->name)->toBe('Vodjè')
        ->and($site->type)->toBe(SiteType::Main->value)
        ->and(DB::table('warehouses')->where('site_id', $site->id)->count())->toBe(4)
        ->and(array_keys($credentials))->toBe(['directrice@paindore.test', 'magasinier@paindore.test', 'caissiere@paindore.test', 'gerant@paindore.test']);

    $roles = DB::table('user_site_roles as usr')->join('roles as r', 'r.id', '=', 'usr.role_id')->join('users as u', 'u.id', '=', 'usr.user_id')
        ->where('usr.site_id', $site->id)->orderBy('u.email')->pluck('r.code', 'u.email')->all();
    expect($roles)->toBe([
        'caissiere@paindore.test' => 'cashier', 'directrice@paindore.test' => 'director',
        'gerant@paindore.test' => 'manager', 'magasinier@paindore.test' => 'central_storekeeper',
    ]);

    foreach ($credentials as $email => [$password, $pin]) {
        $user = DB::table('users')->where('email', $email)->first();
        expect(Hash::check($password, $user->password))->toBeTrue()
            ->and(Hash::check($pin, $user->pin_hash))->toBeTrue();
    }
    $director = (string) DB::table('users')->where('email', 'directrice@paindore.test')->value('id');
    expect(app(PermissionResolver::class)->has($director, Permissions::ALL_SITES))->toBeTrue();
});

it('refuse une base qui a déjà des sites', function () {
    Fixtures::central();
    Artisan::call('site:pilote', ['--domaine' => 'paindore.test']);

    expect(Artisan::call('site:pilote', ['--domaine' => 'paindore.test']))->toBe(1)
        ->and(DB::table('sites')->count())->toBe(1)
        ->and(DB::table('users')->count())->toBe(4);
});

it('parcours pilote : le magasinier entre le stock et le met en rayon, la caissière vend', function () {
    Fixtures::central();
    $this->withoutVite();
    $this->seed(CatalogDemoSeeder::class);
    Artisan::call('site:pilote', ['--domaine' => 'paindore.test']);
    $as = fn (string $who) => $this->actingAs(User::query()->where('email', "{$who}@paindore.test")->firstOrFail());
    $site = (string) DB::table('sites')->value('id');
    $store = (string) DB::table('warehouses')->where('site_id', $site)->where('type', 'central_store')->value('id');
    $bread = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');

    $as('magasinier')->post('/stocks/movements', [
        'warehouse_id' => $store, 'type' => 'in', 'lines' => [['product_id' => $bread, 'quantity' => '20', 'unit' => 'stock']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $as('magasinier')->post('/stocks/shelf', ['lines' => [['product_id' => $bread, 'quantity' => 10, 'lot_id' => null, 'location' => 'bakery_pastry']]])
        ->assertSessionHasNoErrors();

    $as('caissiere')->post('/shop/register/open', ['site_id' => $site, 'opening_amount' => 10000])->assertSessionHasNoErrors();
    $as('caissiere')->post('/shop/sales', [
        'request_id' => Id::generate(), 'lines' => [['product_id' => $bread, 'quantity' => 2]], 'total' => 300, 'method' => 'cash', 'received' => 300,
    ])->assertSessionHasNoErrors();

    $levels = DB::table('stock_levels as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
        ->where('l.product_id', $bread)->pluck('l.quantity', 'w.type')->map(fn ($q) => (float) $q)->all();
    expect($levels['central_store'])->toBe(10.0)
        ->and(array_sum($levels))->toBe(18.0)
        ->and(DB::table('sales')->count())->toBe(1);
});

it('affiche le nom du site sur la page de connexion', function () {
    $this->withoutVite();
    config(['pain_dore.site_label' => ' Vodjè ']);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('siteLabel', 'Vodjè'));

    config(['pain_dore.site_label' => null]);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('siteLabel', null));
});
