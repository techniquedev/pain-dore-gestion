<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Application\MoneyGuard;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Confidentialité (décisions du 07/12/2026), un test par règle : la réponse du
| serveur ne contient pas les champs interdits, quel que soit l'affichage.
*/

/** Props Inertia de la page, pour le compte donné. */
function propsFor(string $email, string $url): array
{
    $props = [];
    test()->actingAs(User::query()->where('email', $email)->firstOrFail())->get($url)->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    return $props;
}

/** @return list<string> toutes les clés de la réponse, à toute profondeur */
function allKeys(array $data): array
{
    $keys = [];
    foreach ($data as $key => $value) {
        if (is_string($key)) {
            $keys[$key] = true;
        }
        if (is_array($value)) {
            $keys += array_fill_keys(allKeys($value), true);
        }
    }

    return array_keys($keys);
}

/** @param list<string> $forbidden */
function forbiddenKeys(array $props, array $forbidden): array
{
    return array_values(array_intersect(allKeys($props), $forbidden));
}

it('réserve les montants en FCFA à la direction, sur tous les écrans', function () {
    $this->seed(DemoSeeder::class);
    $bread = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');
    $flour = (string) DB::table('products')->where('sku', 'MP-0001')->value('id');
    $stocks = ['/home', '/stocks', '/stocks?tab=finished', '/stocks/evolution', '/stocks/evolution?type=finished'];
    $products = ['/admin/products', "/admin/products/{$bread}", "/admin/products/{$flour}"];
    $screens = [
        'magasinier.central@paindore.demo' => [...$stocks, ...$products, '/stocks/deliveries'],
        'magasinier.site@paindore.demo' => $stocks,
        'achats@paindore.demo' => $stocks,
        'gerant@paindore.demo' => [...$stocks, ...$products, '/admin/recipes/REC-0001'],
        'agent.site2@paindore.demo' => [...$stocks, '/stocks/deliveries'],
    ];

    foreach ($screens as $email => $urls) {
        foreach ($urls as $url) {
            $money = array_diff([...MoneyGuard::FIELDS, 'amount'], ['value']);
            $props = propsFor($email, $url);
            expect(forbiddenKeys($props, $money))->toBe([], "{$email} {$url}")
                ->and(forbiddenKeys($props['overview'] ?? $props['stock']['overview'] ?? [], ['value']))->toBe([], "{$email} {$url}");
        }
    }

    // La direction les reçoit bien.
    expect(allKeys(propsFor('directeur@paindore.demo', '/admin/products')))->toContain('retail_price', 'wholesale_price', 'cost', 'reference_cost')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/stocks')['overview']))->toContain('value', 'reference_cost')
        ->and(allKeys(propsFor('directeur@paindore.demo', '/stocks/evolution')))->toContain('values');
});

it('réserve les quantités envoyées au magasinier central et à la direction', function () {
    $this->seed(DemoSeeder::class);
    $sent = DB::table('stock_transfers')->where('status', 'sent')->value('id');
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');

    foreach (['agent.site2@paindore.demo' => $sent, 'agent.site3@paindore.demo' => $received] as $agent => $id) {
        expect(forbiddenKeys(propsFor($agent, "/stocks/deliveries/{$id}"), ['requested', 'sent', 'gap']))->toBe([]);
    }
    foreach (['magasinier.central@paindore.demo', 'directeur@paindore.demo'] as $email) {
        expect(propsFor($email, "/stocks/deliveries/{$sent}")['delivery']['lines'][0])->toMatchArray(['requested' => '80', 'sent' => '80']);
    }
    // Journal : les achats voient tous les sites, mais pas les quantités des bons.
    $rows = collect(propsFor('achats@paindore.demo', '/stocks/movements?type=transfer_out')['history']['rows']);
    expect($rows)->toHaveCount(6)
        ->and($rows->whereNotNull('quantity')->all())->toBe([])
        ->and($rows->whereNotNull('balance_after')->all())->toBe([]);
});

it('réserve les quantités reçues à l’agent qui les a saisies et à la direction', function () {
    $this->seed(DemoSeeder::class);
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');
    $url = "/stocks/deliveries/{$received}";

    expect(forbiddenKeys(propsFor('magasinier.central@paindore.demo', $url), ['received', 'damaged', 'damage_reason', 'comment']))->toBe([])
        ->and(propsFor('agent.site3@paindore.demo', $url)['delivery']['lines'][0]['received'])->toBe('55')
        ->and(propsFor('directeur@paindore.demo', $url)['delivery']['lines'][0])->toMatchArray(['received' => '55', 'gap' => '5']);

    $visible = fn (string $email) => collect(propsFor($email, '/stocks/movements?type=transfer_in')['history']['rows'])->whereNotNull('quantity')->count();
    expect($visible('achats@paindore.demo'))->toBe(0)
        ->and($visible('agent.site3@paindore.demo'))->toBe(4)
        ->and($visible('directeur@paindore.demo'))->toBe(4);
});

it('réserve les écarts et les alertes à la direction', function () {
    $this->seed(DemoSeeder::class);
    $received = DB::table('stock_transfers')->where('status', 'received')->value('id');

    foreach (['magasinier.central@paindore.demo', 'agent.site3@paindore.demo'] as $email) {
        $props = propsFor($email, "/stocks/deliveries/{$received}");
        expect(forbiddenKeys($props, ['gap', 'alerts', 'open_count']))->toBe([])
            ->and(collect($props['navigation'])->pluck('screens')->flatten(1)->pluck('key')->all())->not->toContain('alerts');
        $this->get('/alerts')->assertForbidden();
        $this->get('/overview')->assertForbidden();
    }
    foreach (['gerant', 'achats', 'magasinier.site', 'caissiere'] as $name) {
        $this->actingAs(User::query()->where('email', "{$name}@paindore.demo")->firstOrFail())->get('/alerts')->assertForbidden();
    }
    expect(propsFor('directeur@paindore.demo', '/alerts')['alerts'])->toHaveCount(1);
});
