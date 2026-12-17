<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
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
    // Pains autorisés partout, pour les déplacer ; le yaourt reste en Produits laitiers et Boulangerie-Pâtisserie.
    DB::table('products')->whereIn('sku', ['PF-0001', 'PF-0002'])->update(['locations' => '["bakery_pastry","grocery","dairy"]']);
});

/** Produits laitiers de SITE-02, d'où partent ces mises en rayon. @param list<array{0: string, 1: string, 2: string}> $lots */
function shelfFinished(string $sku, string $quantity, array $lots = []): void
{
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf('SITE-02-E03'), saleSku($sku), MovementType::In, $quantity,
        lots: array_map(fn (array $l) => ['lot_number' => $l[0], 'expires_on' => $l[1], 'quantity' => $l[2]], $lots))]);
}

/** @param array<string, int|float> $lines sku => quantité */
function postShelf(array $lines, ?string $lotId = null, string $to = 'SITE-02-E01', string $from = 'SITE-02-E03'): TestResponse
{
    return test()->post('/stocks/shelf', ['from_warehouse_id' => shelf($from), 'to_warehouse_id' => shelf($to), 'lines' => array_map(
        fn (string $sku) => ['product_id' => saleSku($sku), 'quantity' => $lines[$sku], 'lot_id' => $lotId], array_keys($lines),
    )]);
}

it('met en rayon en gardant les lots, date limite la plus proche d’abord', function () {
    shelfFinished('PF-0011', '20', [['L-LOIN', inDays(9), '10'], ['L-PROCHE', inDays(3), '10']]);
    saleAs('gerant');
    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->component('stocks/shelf')->has('form.from', 3)->has('form.to', 3)
        ->where('form.to.0.name', 'Boulangerie-Pâtisserie')->where('form.to.1.name', 'Alimentation générale')->where('form.to.2.name', 'Produits laitiers')
        ->where('form.levels.'.shelf('SITE-02-E03').'.'.saleSku('PF-0011'), '20'));

    postShelf(['PF-0011' => 12])->assertSessionHasNoErrors();
    expect(shelfLots())->toBe(['L-LOIN' => '2.000', 'L-PROCHE' => '10.000'])
        ->and(DB::table('stock_lots')->where('warehouse_id', shelf())->where('lot_number', 'L-PROCHE')->value('expires_on'))->toBe(inDays(3))
        ->and(Fixtures::level(shelf('SITE-02-E03'), saleSku('PF-0011')))->toBe('8.000')
        ->and(Fixtures::level(shelf(), saleSku('PF-0011')))->toBe('12.000')
        ->and(DB::table('audit_logs')->where('action', 'inventory.shelf.stocked')->count())->toBe(1);

    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->has('recent', 1)->where('recent.0.quantity', '12')
        ->where('recent.0.lots', fn ($lots) => collect($lots)->sort()->values()->all() === ['L-LOIN', 'L-PROCHE']));

    // La caisse vend d'abord les 8 pièces restées en Produits laitiers, l'emplacement principal, puis celles-ci.
    openRegister();
    sellCash('PF-0011', 19, 3800);
    expect(shelfLots())->toBe(['L-LOIN' => '1.000', 'L-PROCHE' => '0.000'])
        ->and(Fixtures::level(shelf('SITE-02-E03'), saleSku('PF-0011')))->toBe('0.000');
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

it('refuse tout si un produit manque, une quantité décimale, une matière absente, le même emplacement ou un autre site', function () {
    shelfFinished('PF-0001', '10');
    shelfFinished('PF-0002', '2');
    saleAs('gerant');

    postShelf(['PF-0001' => 5, 'PF-0002' => 3])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1.5])->assertSessionHasErrors('action');
    postShelf(['MP-0001' => 1])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1], to: 'SITE-02-E03')->assertSessionHasErrors('action');
    saleAs('directeur');
    postShelf(['PF-0001' => 1], to: 'SITE-01-E02')->assertSessionHasErrors('action');
    expect(Fixtures::level(shelf('SITE-02-E03'), saleSku('PF-0001')))->toBe('10.000')->and(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});

it('réserve la mise en rayon au gérant du site, au magasinier général sur le site principal et à la direction', function () {
    shelfFinished('PF-0001', '10');
    foreach (['caissiere', 'boutiquier', 'agent.site2', 'achats'] as $name) {
        saleAs($name);
        $this->get('/stocks/shelf')->assertForbidden();
        postShelf(['PF-0001' => 1])->assertForbidden();
    }
    foreach (['gerant.site1', 'magasinier.central'] as $name) {
        saleAs($name);
        postShelf(['PF-0001' => 1])->assertForbidden();
    }
    foreach (['gerant', 'directeur'] as $name) {
        saleAs($name);
        postShelf(['PF-0001' => 1])->assertSessionHasNoErrors();
    }
    expect(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('2.000');

    // Site principal : du magasin général vers un emplacement.
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf('SITE-01-E01'), saleSku('PF-0001'), MovementType::In, '10')]);
    saleAs('magasinier.central');
    postShelf(['PF-0001' => 4], to: 'SITE-01-E02', from: 'SITE-01-E01')->assertSessionHasNoErrors();
    expect(Fixtures::level(shelf('SITE-01-E02'), saleSku('PF-0001')))->toBe('4.000');
});

it('refuse une mise en rayon et une entrée dans un emplacement non autorisé, avec un message clair', function () {
    shelfFinished('PF-0011', '10');
    saleAs('gerant');
    postShelf(['PF-0011' => 2], to: 'SITE-02-E02')->assertSessionHasErrors([
        'action' => 'Yaourt vanille pot 125 ml n’est pas autorisé dans l’emplacement « Alimentation générale ». Autorisé : Boulangerie-Pâtisserie, Produits laitiers (voir la fiche produit).',
    ]);
    // Vers le magasin général ou un atelier : ce n'est pas une mise en rayon.
    postShelf(['PF-0011' => 2], to: 'SITE-02-E04')->assertSessionHasErrors('action');

    $enter = fn (string $sku, string $warehouse) => app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf($warehouse), saleSku($sku), MovementType::In, '1')]);
    expect(fn () => $enter('MP-0002', 'SITE-02-E03'))->toThrow(BusinessRuleViolation::class, 'Levure boulangère n’est pas autorisé');
    // L'arôme va dans les trois emplacements ; le magasin général et les ateliers acceptent tout.
    foreach (['SITE-02-E01', 'SITE-02-E02', 'SITE-02-E03'] as $warehouse) {
        $enter('MP-0009', $warehouse);
    }
    $enter('MP-0002', 'SITE-01-E01');
    $enter('MP-0002', 'SITE-02-E05');
    expect(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});
