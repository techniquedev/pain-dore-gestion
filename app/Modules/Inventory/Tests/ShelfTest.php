<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\MoveBetweenLocations;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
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
    // Pains autorisés partout ; le yaourt reste en Produits laitiers et Boulangerie-Pâtisserie.
    DB::table('products')->whereIn('sku', ['PF-0001', 'PF-0002'])->update(['locations' => '["bakery_pastry","grocery","dairy"]']);
});

/** Entrée en stock ; par défaut au magasin général. @param list<array{0: string, 1: string, 2: string}> $lots */
function shelfEnter(string $sku, string $quantity, array $lots = [], string $at = 'SITE-01-E01'): void
{
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf($at), saleSku($sku), MovementType::In, $quantity,
        lots: array_map(fn (array $l) => ['lot_number' => $l[0], 'expires_on' => $l[1], 'quantity' => $l[2]], $lots))]);
}

/** Magasin général et emplacements de SITE-01 vidés de leur stock de démo. */
function shelfEmptyMainSite(): void
{
    $ids = DB::table('warehouses')->where('site_id', saleSite('SITE-01'))->pluck('id');
    DB::table('stock_lots')->whereIn('warehouse_id', $ids)->delete();
    DB::table('stock_levels')->whereIn('warehouse_id', $ids)->delete();
}

/** @param array<string, int|float> $lines sku => quantité @return list<array<string, mixed>> */
function shelfLines(array $lines, string $location, ?string $lotId = null): array
{
    return array_map(fn (string $sku) => ['product_id' => saleSku($sku), 'quantity' => $lines[$sku], 'lot_id' => $lotId, 'location' => $location], array_keys($lines));
}

/** @param array<string, int|float> $lines sku => quantité */
function postShelf(array $lines, ?string $lotId = null, string $to = 'bakery_pastry'): TestResponse
{
    return test()->post('/stocks/shelf', ['lines' => shelfLines($lines, $to, $lotId)]);
}

/** @param array<string, int|float> $lines sku => quantité */
function postShelfMove(array $lines, string $to = 'bakery_pastry', string $from = 'SITE-02-E03', ?string $reason = 'Rangé au mauvais endroit'): TestResponse
{
    return test()->post('/stocks/shelf/move', ['from_warehouse_id' => shelf($from), 'reason' => $reason, 'lines' => shelfLines($lines, $to)]);
}

/** @return array<string, string> lot => reste, en Boulangerie-Pâtisserie de SITE-01 */
function shelfMainLots(): array
{
    return DB::table('stock_lots')->where('warehouse_id', shelf('SITE-01-E02'))->orderBy('lot_number')->pluck('quantity', 'lot_number')->all();
}

/** @return list<string> écrans du menu */
function shelfMenu(string $name): array
{
    saleAs($name);

    return collect(test()->get('/home')->viewData('page')['props']['navigation'])->pluck('screens')->flatten(1)->pluck('key')->all();
}

it('met en rayon depuis le magasin général en gardant les lots, date limite la plus proche d’abord', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0011', '20', [['L-LOIN', inDays(9), '10'], ['L-PROCHE', inDays(3), '10']]);
    saleAs('magasinier.central');
    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->component('stocks/shelf')
        ->where('form.store.id', shelf('SITE-01-E01'))->where('form.store.name', 'Magasin général')->has('form.locations', 0)
        ->has('form.levels', 1)->where('form.levels.'.shelf('SITE-01-E01').'.'.saleSku('PF-0011'), '20'));

    postShelf(['PF-0011' => 12])->assertSessionHasNoErrors();
    expect(shelfMainLots())->toBe(['L-LOIN' => '2.000', 'L-PROCHE' => '10.000'])
        ->and(DB::table('stock_lots')->where('warehouse_id', shelf('SITE-01-E02'))->where('lot_number', 'L-PROCHE')->value('expires_on'))->toBe(inDays(3))
        ->and(Fixtures::level(shelf('SITE-01-E01'), saleSku('PF-0011')))->toBe('8.000')
        ->and(Fixtures::level(shelf('SITE-01-E02'), saleSku('PF-0011')))->toBe('12.000')
        ->and(DB::table('audit_logs')->where('action', 'inventory.shelf.stocked')->count())->toBe(1);

    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->has('recent', 1)->where('recent.0.quantity', '12')->where('recent.0.reason', 'Mise en rayon')
        ->where('recent.0.lots', fn ($lots) => collect($lots)->sort()->values()->all() === ['L-LOIN', 'L-PROCHE']));
});

it('range chaque article dans son propre emplacement, en une seule fois', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0001', '10');
    shelfEnter('PF-0011', '10');
    saleAs('gerant.site1');

    $this->post('/stocks/shelf', ['lines' => [...shelfLines(['PF-0001' => 4], 'grocery'), ...shelfLines(['PF-0011' => 3], 'dairy')]])->assertSessionHasNoErrors();
    expect(Fixtures::level(shelf('SITE-01-E03'), saleSku('PF-0001')))->toBe('4.000')
        ->and(Fixtures::level(shelf('SITE-01-E04'), saleSku('PF-0011')))->toBe('3.000');
});

it('refuse un lot périmé, même choisi', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0011', '15', [['L-PERIME', inDays(-1), '10'], ['L-BON', inDays(4), '5']]);
    $expired = (string) DB::table('stock_lots')->where('lot_number', 'L-PERIME')->value('id');
    saleAs('magasinier.central');

    postShelf(['PF-0011' => 1], $expired)->assertSessionHasErrors('action');
    postShelf(['PF-0011' => 6])->assertSessionHasErrors('action');
    expect(shelfMainLots())->toBe([]);
    postShelf(['PF-0011' => 5])->assertSessionHasNoErrors();
    expect(shelfMainLots())->toBe(['L-BON' => '5.000']);
});

it('refuse tout si un produit manque, est en double, une quantité décimale, une matière absente ou un lieu qui n’est pas un emplacement', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0001', '10');
    shelfEnter('PF-0002', '2');
    saleAs('magasinier.central');

    postShelf(['PF-0001' => 5, 'PF-0002' => 3])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1.5])->assertSessionHasErrors('action');
    postShelf(['MP-0001' => 1])->assertSessionHasErrors('action');
    postShelf(['PF-0001' => 1], to: 'workshop_bakery')->assertSessionHasErrors('lines.0.location');
    $this->post('/stocks/shelf', ['lines' => [...shelfLines(['PF-0001' => 1], 'grocery'), ...shelfLines(['PF-0001' => 1], 'dairy')]])->assertSessionHasErrors('action');
    expect(Fixtures::level(shelf('SITE-01-E01'), saleSku('PF-0001')))->toBe('10.000')->and(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});

it('part toujours du magasin général, même si un autre départ est envoyé', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0001', '10');
    shelfEnter('PF-0001', '10', at: 'SITE-01-E03');
    saleAs('magasinier.central');

    $this->post('/stocks/shelf', ['from_warehouse_id' => shelf('SITE-01-E03'), 'lines' => shelfLines(['PF-0001' => 4], 'bakery_pastry')])->assertSessionHasNoErrors();
    expect(Fixtures::level(shelf('SITE-01-E01'), saleSku('PF-0001')))->toBe('6.000')
        ->and(Fixtures::level(shelf('SITE-01-E03'), saleSku('PF-0001')))->toBe('10.000');
});

it('réserve la mise en rayon au magasinier général, au gérant du site principal et à la direction, dans le menu aussi', function () {
    shelfEmptyMainSite();
    shelfEnter('PF-0001', '10');
    // Le gérant de SITE-02 a le même rôle que celui de SITE-01, mais son site n'a pas de magasin général.
    foreach (['caissiere', 'boutiquier', 'agent.site2', 'achats', 'gerant'] as $name) {
        expect(shelfMenu($name))->not->toContain('shelf');
        $this->get('/stocks/shelf')->assertForbidden();
        postShelf(['PF-0001' => 1])->assertForbidden();
    }
    foreach (['magasinier.central', 'gerant.site1', 'directeur'] as $name) {
        expect(shelfMenu($name))->toContain('shelf');
        $this->get('/stocks/shelf')->assertOk();
        postShelf(['PF-0001' => 1])->assertSessionHasNoErrors();
    }
    expect(Fixtures::level(shelf('SITE-01-E02'), saleSku('PF-0001')))->toBe('3.000');
});

it('réserve le déplacement entre emplacements à la direction, sur tout site', function () {
    shelfEnter('PF-0011', '10', [['L-1', inDays(5), '10']], 'SITE-02-E03');
    foreach (['gerant', 'gerant.site1', 'magasinier.central', 'agent.site2', 'caissiere'] as $name) {
        saleAs($name);
        postShelfMove(['PF-0011' => 1])->assertForbidden();
        expect(fn () => app(MoveBetweenLocations::class)->handle(saleUser($name), shelf('SITE-02-E03'), [new DeliveryLine(saleSku('PF-0011'), '1', location: 'bakery_pastry')], 'Essai'))
            ->toThrow(AuthorizationException::class, Permissions::SHELF_MOVE);
    }
    expect(Fixtures::level(shelf('SITE-02-E03'), saleSku('PF-0011')))->toBe('10.000');

    saleAs('directeur');
    $this->get('/stocks/shelf')->assertInertia(fn (Assert $page) => $page->where('form.store.name', 'Magasin général')
        ->where('form.locations', fn ($all) => collect($all)->pluck('code')->contains('SITE-02-E03') && ! collect($all)->pluck('type')->contains('central_store')));
    postShelfMove(['PF-0011' => 4])->assertSessionHasNoErrors()->assertSessionHas('success', 'Déplacement enregistré.');
    expect(Fixtures::level(shelf('SITE-02-E03'), saleSku('PF-0011')))->toBe('6.000')
        ->and(shelfLots())->toBe(['L-1' => '4.000'])
        ->and(DB::table('stock_movements')->where('reference_type', 'shelving')->pluck('reason')->unique()->all())->toBe(['Changement d’emplacement : Rangé au mauvais endroit'])
        ->and((string) DB::table('audit_logs')->where('action', 'inventory.shelf.moved')->value('after'))->toContain('mauvais endroit');
});

it('exige un motif et un autre emplacement autorisé pour déplacer, jamais depuis le magasin général', function () {
    shelfEnter('PF-0011', '10', at: 'SITE-02-E03');
    saleAs('directeur');

    postShelfMove(['PF-0011' => 1], reason: null)->assertSessionHasErrors(['reason' => 'Le motif du déplacement est obligatoire.']);
    postShelfMove(['PF-0011' => 1], reason: '   ')->assertSessionHasErrors('reason');
    expect(fn () => app(MoveBetweenLocations::class)->handle(saleUser('directeur'), shelf('SITE-02-E03'), [new DeliveryLine(saleSku('PF-0011'), '1', location: 'bakery_pastry')], ' '))
        ->toThrow(BusinessRuleViolation::class, 'motif');
    postShelfMove(['PF-0011' => 1], 'dairy')->assertSessionHasErrors(['action' => 'Choisir deux emplacements différents.']);
    postShelfMove(['PF-0011' => 1], 'grocery')->assertSessionHasErrors('action');
    postShelfMove(['PF-0011' => 1], from: 'SITE-01-E01')->assertSessionHasErrors('action');
    postShelfMove(['PF-0011' => 1], from: 'SITE-02-E04')->assertSessionHasErrors('action');
    expect(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});

it('refuse une mise en rayon et une entrée dans un emplacement non autorisé, avec un message clair', function () {
    shelfEnter('PF-0011', '10');
    saleAs('magasinier.central');
    postShelf(['PF-0011' => 2], to: 'grocery')->assertSessionHasErrors([
        'action' => 'Yaourt vanille pot 125 ml n’est pas autorisé dans l’emplacement « Alimentation générale ». Autorisé : Boulangerie-Pâtisserie, Produits laitiers (voir la fiche produit).',
    ]);

    expect(fn () => shelfEnter('MP-0002', '1', at: 'SITE-02-E03'))->toThrow(BusinessRuleViolation::class, 'Levure boulangère n’est pas autorisé');
    // L'arôme va dans les trois emplacements ; le magasin général et les ateliers acceptent tout.
    foreach (['SITE-02-E01', 'SITE-02-E02', 'SITE-02-E03'] as $warehouse) {
        shelfEnter('MP-0009', '1', at: $warehouse);
    }
    shelfEnter('MP-0002', '1');
    shelfEnter('MP-0002', '1', at: 'SITE-02-E05');
    expect(DB::table('stock_movements')->where('reference_type', 'shelving')->count())->toBe(0);
});
