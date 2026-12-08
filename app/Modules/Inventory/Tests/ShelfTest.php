<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

/** Stock de produits finis de SITE-02. @param list<array{0: string, 1: string, 2: string}> $lots */
function shelfFinished(string $sku, string $quantity, array $lots = []): void
{
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf('SITE-02-E06'), saleSku($sku), MovementType::In, $quantity,
        lots: array_map(fn (array $l) => ['lot_number' => $l[0], 'expires_on' => $l[1], 'quantity' => $l[2]], $lots))]);
}

/** @param array<string, int|float> $lines sku => quantité */
function postShelf(array $lines, ?string $lotId = null, string $to = 'SITE-02-E07', string $from = 'SITE-02-E06'): TestResponse
{
    return test()->post('/stocks/shelf', ['from_warehouse_id' => shelf($from), 'to_warehouse_id' => shelf($to), 'lines' => array_map(
        fn (string $sku) => ['product_id' => saleSku($sku), 'quantity' => $lines[$sku], 'lot_id' => $lotId], array_keys($lines),
    )]);
}

it('met en rayon en gardant les lots, date limite la plus proche d’abord', function () {
    shelfFinished('PF-0011', '20', [['L-LOIN', inDays(9), '10'], ['L-PROCHE', inDays(3), '10']]);
    saleAs('magasinier.site');
    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->component('stocks/shelf')->has('form.from', 1)->has('form.to', 1)
        ->where('form.levels.'.shelf('SITE-02-E06').'.'.saleSku('PF-0011'), '20'));

    postShelf(['PF-0011' => 12])->assertSessionHasNoErrors();
    expect(shelfLots())->toBe(['L-LOIN' => '2.000', 'L-PROCHE' => '10.000'])
        ->and(DB::table('stock_lots')->where('warehouse_id', shelf())->where('lot_number', 'L-PROCHE')->value('expires_on'))->toBe(inDays(3))
        ->and(Fixtures::level(shelf('SITE-02-E06'), saleSku('PF-0011')))->toBe('8.000')
        ->and(Fixtures::level(shelf(), saleSku('PF-0011')))->toBe('12.000')
        ->and(DB::table('audit_logs')->where('action', 'inventory.shelf.stocked')->count())->toBe(1);

    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->has('recent', 1)->where('recent.0.quantity', '12')
        ->where('recent.0.lots', fn ($lots) => collect($lots)->sort()->values()->all() === ['L-LOIN', 'L-PROCHE']));

    // La caisse les vend aussitôt.
    openRegister();
    sellCash('PF-0011', 11, 2200);
    expect(shelfLots())->toBe(['L-LOIN' => '1.000', 'L-PROCHE' => '0.000']);
});

it('refuse un lot périmé, même choisi', function () {
    shelfFinished('PF-0011', '15', [['L-PERIME', inDays(-1), '10'], ['L-BON', inDays(4), '5']]);
    $expired = (string) DB::table('stock_lots')->where('lot_number', 'L-PERIME')->value('id');
    saleAs('gerant');

    postShelf(['PF-0011' => 1], $expired)->assertSessionHasErrors('action');
    postShelf(['PF-0011' => 6])->assertSessionHasErrors('action');
    expect(shelfLots())->toBe([]);
    postShelf(['PF-0011' => 5])->assertSessionHasNoErrors();
    expect(shelfLots())->toBe(['L-BON' => '5.000']);
});

it('refuse tout si un produit manque, une quantité décimale, une matière première ou un autre site', function () {
    shelfFinished('PF-0001', '10');
    shelfFinished('PF-0002', '2');
    saleAs('magasinier.site');

    postShelf(['PF-0001' => 5, 'PF-0002' => 3])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1.5])->assertSessionHasErrors('lines.0.quantity');
    postShelf(['MP-0001' => 1])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1], to: 'SITE-02-E06')->assertSessionHasErrors('action');
    saleAs('directeur');
    postShelf(['PF-0001' => 1], to: 'SITE-01-E07')->assertSessionHasErrors('action');
    expect(Fixtures::level(shelf('SITE-02-E06'), saleSku('PF-0001')))->toBe('10.000')->and(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});

it('réserve la mise en rayon au magasinier du site, au gérant du site et à la direction', function () {
    shelfFinished('PF-0001', '10');
    foreach (['caissiere', 'boutiquier', 'agent.site2', 'magasinier.central', 'achats'] as $name) {
        saleAs($name);
        $this->get('/stocks/shelf')->assertForbidden();
        postShelf(['PF-0001' => 1])->assertForbidden();
    }
    foreach (['gerant.site1', 'magasinier.site1'] as $name) {
        saleAs($name);
        postShelf(['PF-0001' => 1])->assertForbidden();
    }
    foreach (['gerant', 'magasinier.site', 'directeur'] as $name) {
        saleAs($name);
        postShelf(['PF-0001' => 1])->assertSessionHasNoErrors();
    }
    expect(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('3.000');
});
