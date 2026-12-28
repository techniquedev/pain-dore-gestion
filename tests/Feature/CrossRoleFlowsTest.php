<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

/*
| Bout en bout entre rôles, sur le jeu de démonstration : ce qu'un rôle fait
| par l'interface (requêtes HTTP) doit se voir sur l'écran d'un autre rôle.
*/

/** Ids utiles du jeu de démonstration. */
function crossDemo(): array
{
    test()->seed(DemoSeeder::class);
    $user = fn (string $email) => (string) DB::table('users')->where('email', $email)->value('id');
    $site = fn (string $code) => (string) DB::table('sites')->where('code', $code)->value('id');

    return [
        'director' => $user('directeur@paindore.demo'), 'manager' => $user('gerant@paindore.demo'),
        'purchasing' => $user('achats@paindore.demo'), 'storekeeper' => $user('gerant@paindore.demo'),
        'cashier' => $user('caissiere@paindore.demo'), 'site2' => $site('SITE-02'),
        'mag_s2' => (string) DB::table('warehouses')->where('site_id', $site('SITE-02'))->where('code', 'SITE-02-E01')->value('id'),
        'flour' => (string) DB::table('products')->where('sku', 'MP-0001')->value('id'),
        'eggs' => (string) DB::table('products')->where('sku', 'MP-0006')->value('id'),
        'baguette' => (string) DB::table('products')->where('sku', 'PF-0001')->value('id'),
    ];
}

function crossAs(string $id): void
{
    test()->actingAs(User::query()->findOrFail($id));
}

/** Props Inertia de la page affichée pour l'utilisateur courant. */
function crossProps(string $uri): array
{
    $props = [];
    test()->get($uri)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
        $props = $page->toArray()['props'];
    });

    return $props;
}

/** Cellule « œufs à la Boutique A » d'un aperçu de stock. */
function eggsCell(array $overview, string $site2): array
{
    return collect($overview['site_rows'])->firstWhere('sku', 'MP-0006')['cells'][$site2];
}

it('affiche par défaut la date du jour sur le tableau de bord du directeur', function () {
    $d = crossDemo();
    crossAs($d['director']);
    $today = now('Africa/Porto-Novo');

    $this->get('/overview')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('overview')
        ->where('period.mode', 'day')
        ->where('period.date', $today->format('Y-m-d'))
        ->where('period.label', $today->format('d/m/Y')));
});

it('montre la sortie du gérant au directeur et aux achats', function () {
    $d = crossDemo();

    crossAs($d['director']);
    $before = crossProps('/overview');
    $siteBefore = collect($before['siteRows'])->firstWhere('code', 'SITE-02');
    crossAs($d['manager']);
    $stocks = crossProps('/stocks')['overview'];
    $cell = eggsCell($stocks, $d['site2']);
    $eggsName = collect($stocks['site_rows'])->firstWhere('sku', 'MP-0006')['name'];
    expect($cell['state'])->toBe('ok');

    // Sortie qui fait passer les œufs de la Boutique A sous leur minimum.
    $quantity = (string) ((float) $cell['stock'] - (float) $cell['minimum'] + 1);
    crossAs($d['storekeeper']);
    $this->post('/stocks/movements', [
        'warehouse_id' => $d['mag_s2'], 'type' => 'out', 'reason' => 'Sortie atelier (test)',
        'lines' => [['product_id' => $d['eggs'], 'quantity' => $quantity, 'unit' => 'stock']],
    ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Mouvement enregistré.');
    $remaining = (string) ((float) $cell['stock'] - (float) $quantity);

    // Directeur : derniers mouvements, valeur du stock, sous le minimum.
    crossAs($d['director']);
    $after = crossProps('/overview');
    $siteAfter = collect($after['siteRows'])->firstWhere('code', 'SITE-02');
    expect($after['movements'][0])->toMatchArray([
        'type' => 'out', 'quantity' => '-'.$quantity, 'balance_after' => $remaining,
        'site_code' => 'SITE-02', 'author' => 'Gérant Boutique A (démo)',
    ])
        ->and($after['stock']['value'])->toBeLessThan($before['stock']['value'])
        ->and($before['stock']['value'] - $after['stock']['value'])->toBe($siteBefore['value'] - $siteAfter['value'])
        // below_count compte des matières distinctes : les œufs peuvent déjà être en alerte ailleurs.
        ->and($before['stock']['below'])->not->toContain(['name' => $eggsName, 'location' => 'SITE-02'])
        ->and($after['stock']['below'])->toContain(['name' => $eggsName, 'location' => 'SITE-02'])
        ->and($after['stock']['below'])->toHaveCount(count($before['stock']['below']) + 1)
        ->and($after['stock']['below_count'])->toBeGreaterThanOrEqual($before['stock']['below_count'])
        ->and($after['attention']['last_movement_at'])->toBe($after['movements'][0]['occurred_at']);

    // Gérant (son site) et achats (tous les sites) : même niveau, même état.
    foreach ([$d['manager'], $d['purchasing']] as $viewer) {
        crossAs($viewer);
        $overview = crossProps('/stocks')['overview'];
        expect(eggsCell($overview, $d['site2']))->toMatchArray(['stock' => $remaining, 'state' => 'below'])
            ->and(collect($overview['below'])->where('sku', 'MP-0006')->pluck('location')->all())->toContain('SITE-02');
    }
    crossAs($d['manager']);
    expect(crossProps('/stocks')['overview'])->not->toHaveKey('value');      // montants : direction seulement
});

it('montre au directeur le prix qu’il change, pas au gérant', function () {
    $d = crossDemo();

    crossAs($d['director']);
    $this->post("/admin/products/{$d['baguette']}/prices", ['price_type' => 'retail', 'amount' => 175])
        ->assertSessionHasNoErrors();

    $products = collect(crossProps('/admin/products')['products'])->keyBy('sku');
    expect($products['PF-0001']['retail_price'])->toBe(175);
    crossAs($d['manager']);
    $this->get("/admin/products/{$d['baguette']}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('product.retail_price')->missing('product.price_history'));
});

it('montre au gérant le minimum changé par le directeur', function () {
    $d = crossDemo();

    crossAs($d['director']);
    $this->post('/stocks/minimums', ['site_id' => $d['site2'], 'product_id' => $d['flour'], 'quantity' => '300'])
        ->assertSessionHasNoErrors();

    crossAs($d['storekeeper']);
    $cell = collect(crossProps('/stocks')['overview']['site_rows'])->firstWhere('sku', 'MP-0001')['cells'][$d['site2']];
    expect($cell)->toMatchArray(['minimum' => '300', 'overridden' => true, 'state' => 'ok']);   // 412,5 kg ≥ 300 kg
});

it('permet au compte créé par le directeur de se connecter', function () {
    $d = crossDemo();
    Fixtures::central();

    crossAs($d['director']);
    $this->post('/admin/users', [
        'name' => 'Nouvelle caissière', 'email' => 'nouvelle.caissiere@paindore.demo', 'phone' => null,
        'password' => 'Caisse@2026', 'password_confirmation' => 'Caisse@2026', 'pin' => '4321',
        'site_id' => $d['site2'], 'role' => 'cashier',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/users');

    $this->post('/logout');
    $this->assertGuest();
    $this->post('/login', ['email' => 'nouvelle.caissiere@paindore.demo', 'password' => 'Caisse@2026'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->assertAuthenticated();
    expect(auth()->user()->email)->toBe('nouvelle.caissiere@paindore.demo');
    $this->get('/dashboard')->assertRedirect('/home');
    $this->get('/home')->assertOk();
});

it('déconnecte un compte désactivé par le directeur et l’empêche de revenir', function () {
    $d = crossDemo();
    Fixtures::central();

    crossAs($d['cashier']);
    $this->get('/home')->assertOk();

    crossAs($d['director']);
    $this->post("/admin/users/{$d['cashier']}/deactivate")->assertSessionHasNoErrors();

    // La session de la caissière recharge son compte à la requête suivante.
    crossAs($d['cashier']);
    $this->get('/home')->assertRedirect('/login')->assertSessionHasErrors(['email' => 'Ce compte a été désactivé.']);
    $this->assertGuest();

    $this->post('/login', ['email' => 'caissiere@paindore.demo', 'password' => IdentityDemoSeeder::password()])->assertSessionHasErrors('email');
    $this->assertGuest();
});
