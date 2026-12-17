<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Payment;
use App\Modules\Sales\Application\SoldProducts;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    shelve('PF-0001', '200');
    shelve('PF-0002', '200');
});

/** @return array<string, mixed> données de l'écran « Mes ventes » */
function soldProductsPage(string $name, string $query = ''): array
{
    saleAs($name);
    $props = [];
    test()->get("/shop/my-sales{$query}")->assertOk()->assertInertia(function (Assert $page) use (&$props) {
        $props = $page->component('shop/my-sales')->toArray()['props'];
    });

    return $props;
}

/** Le boutiquier vend et clôture, puis la caissière ouvre : deux vendeurs sur SITE-02. */
function soldProductsTwoSellers(): void
{
    openRegister('boutiquier');
    sellCash('PF-0001', 4, 600, 'boutiquier');
    saleAs('boutiquier');
    test()->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 1, '100' => 1]])->assertSessionHasNoErrors();
    openRegister();
    sellCash('PF-0001', 1, 150);
}

it('liste une ligne par produit vendu, avec l’annulation et son motif, et totalise sans elle', function () {
    openRegister();
    $cart = [saleSku('PF-0001') => 2, saleSku('PF-0002') => 1];
    $price = (int) DB::table('product_prices')->where('product_id', saleSku('PF-0002'))->where('price_type', 'retail')->orderByDesc('valid_from')->value('amount');
    app(RecordSale::class)->handle(saleUser('caissiere'), Id::generate(), $cart, Payment::cash(300 + $price), 300 + $price);
    app(CancelSale::class)->handle(saleUser('gerant'), sellCash('PF-0001', 5, 750), 'Client parti');
    saleAs('caissiere');
    postSale('PF-0001', 3, 450, ['method' => 'mobile_money', 'received' => null, 'operator' => 'moov', 'reference' => 'X1'])->assertSessionHasNoErrors();

    $page = soldProductsPage('caissiere');
    $rows = $page['history']['rows'];
    expect(array_column($rows, 'quantity'))->toBe([3, 5, 2, 1])
        ->and(array_column($rows, 'cancelled'))->toBe([false, true, false, false])
        ->and($rows[1]['cancel_reason'])->toBe('Client parti')
        ->and($rows[0])->toMatchArray(['payment' => 'Moov Money', 'line_total' => 450])
        ->and($rows[2])->toMatchArray(['payment' => 'Espèces', 'line_total' => 300, 'number' => $rows[3]['number']])
        ->and($rows[2]['sold_at'])->toEndWith('Z')
        ->and(array_column($page['totals'], 'quantity', 'id'))->toEqualCanonicalizing([saleSku('PF-0001') => 5, saleSku('PF-0002') => 1])
        ->and(array_keys($page['totals'][0]))->toBe(['id', 'name', 'quantity']);

    $page = soldProductsPage('caissiere', '?product='.saleSku('PF-0002'));
    expect(array_column($page['history']['rows'], 'quantity'))->toBe([1])
        ->and(array_column($page['totals'], 'quantity'))->toBe([1])
        ->and($page['products'])->toHaveCount(2);
});

it('filtre par période, aujourd’hui par défaut, en jours de Porto-Novo', function () {
    openRegister();
    // 23:30 UTC la veille au soir : déjà le lendemain à Porto-Novo (UTC+1).
    foreach ([[1, '2026-03-09 22:30:00'], [2, '2026-03-09 23:30:00'], [3, '2026-03-12 10:00:00']] as [$quantity, $soldAt]) {
        DB::table('sales')->where('id', sellCash('PF-0001', $quantity, $quantity * 150))->update(['sold_at' => $soldAt]);
    }
    sellCash('PF-0002', 4, 4 * (int) DB::table('product_prices')->where('product_id', saleSku('PF-0002'))->where('price_type', 'retail')->orderByDesc('valid_from')->value('amount'));
    $quantities = fn (string $query) => array_column(soldProductsPage('caissiere', $query)['history']['rows'], 'quantity');
    $today = now('Africa/Porto-Novo')->format('Y-m-d');

    expect(soldProductsPage('caissiere')['filters'])->toMatchArray(['from' => $today, 'to' => $today])
        ->and($quantities(''))->toBe([4])
        ->and($quantities('?from=2026-03-10&to=2026-03-10'))->toBe([2])
        ->and($quantities('?from=2026-03-10&to=2026-03-12'))->toBe([3, 2])
        ->and($quantities('?from=2026-03-12&to=2026-03-10'))->toBe([3, 2])
        // Le produit choisi reste proposé, même sans vente dans la période.
        ->and(soldProductsPage('caissiere', '?product='.saleSku('PF-0001'))['products'])->toHaveCount(2);
});

it('montre au vendeur ses ventes, au gérant celles de son site, à la direction toutes', function () {
    soldProductsTwoSellers();

    foreach (['boutiquier' => [4], 'caissiere' => [1], 'caissiere.site3' => [], 'gerant' => [1, 4], 'gerant.site1' => [], 'directeur' => [1, 4]] as $name => $quantities) {
        expect(array_column(soldProductsPage($name)['history']['rows'], 'quantity'))->toBe($quantities, $name);
    }
    foreach (['agent.site2', 'livreur', 'magasinier.central'] as $name) {
        saleAs($name);
        $this->get('/shop/my-sales')->assertForbidden();
    }
});

it('réserve le filtre par vendeur au gérant et à la direction', function () {
    soldProductsTwoSellers();
    $seller = saleUser('boutiquier');

    foreach (['gerant', 'directeur'] as $name) {
        $page = soldProductsPage($name, "?seller={$seller}");
        expect(array_column($page['history']['rows'], 'quantity'))->toBe([4], $name)
            ->and(array_column($page['totals'], 'quantity'))->toBe([4], $name)
            ->and(array_column($page['sellers'], 'id'))->toEqualCanonicalizing([$seller, saleUser('caissiere')]);
    }
    // Un vendeur qui force le filtre ne voit toujours que ses ventes ; un gérant d'un autre site, ni vente ni nom.
    $page = soldProductsPage('caissiere', "?seller={$seller}");
    expect(array_column($page['history']['rows'], 'quantity'))->toBe([1])->and($page['sellers'])->toBeNull();
    expect(soldProductsPage('gerant.site1', "?seller={$seller}&product=".saleSku('PF-0001')))->sellers->toBe([])->products->toBe([]);
});

it('totalise toute la période, au-delà de la page affichée, et réunit un produit renommé', function () {
    openRegister();
    $count = SoldProducts::PER_PAGE + 1;
    $sale = sellCash('PF-0001', 1, 150);
    DB::table('sale_lines')->where('sale_id', $sale)->update(['name' => 'Ancien nom']);
    for ($i = 1; $i < $count; $i++) {
        sellCash('PF-0001', 1, 150);
    }

    $page = soldProductsPage('caissiere', '?page=2');
    expect($page['history'])->total->toBe($count)->last_page->toBe(2)->rows->toHaveCount(1)
        ->and($page['totals'])->toHaveCount(1)
        ->and($page['totals'][0]['quantity'])->toBe($count)
        ->and($page['totals'][0]['name'])->not->toBe('Ancien nom');
});
