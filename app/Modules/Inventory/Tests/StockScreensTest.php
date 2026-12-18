<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Actions\SetStockMinimum;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\MovementHistory;
use App\Modules\Inventory\Application\StockOverview;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Database\Seeders\DemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** Jeu de démonstration complet ; ids utiles par code. */
function stockDemo(): array
{
    test()->seed(DemoSeeder::class);
    $user = fn (string $email) => (string) DB::table('users')->where('email', $email)->value('id');
    $site = fn (string $code) => (string) DB::table('sites')->where('code', $code)->value('id');
    $warehouse = fn (string $site, string $code) => (string) DB::table('warehouses as w')->join('sites as s', 's.id', '=', 'w.site_id')
        ->where('s.code', $site)->where('w.code', $code)->value('w.id');
    $product = fn (string $sku) => (string) DB::table('products')->where('sku', $sku)->value('id');

    return [
        'director' => $user('directeur@paindore.demo'), 'central' => $user('magasinier.central@paindore.demo'),
        'manager' => $user('gerant@paindore.demo'), 'cashier' => $user('caissiere@paindore.demo'),
        'purchasing' => $user('achats@paindore.demo'),
        'site1' => $site('SITE-01'), 'site2' => $site('SITE-02'),
        'mag_mp' => $warehouse('SITE-01', 'SITE-01-E01'), 'mag_s1' => $warehouse('SITE-01', 'SITE-01-E02'), 'mag_s2' => $warehouse('SITE-02', 'SITE-02-E01'),
        'flour' => $product('MP-0001'), 'yeast' => $product('MP-0002'), 'eggs' => $product('MP-0006'),
    ];
}

function levelOf(string $warehouse, string $product): string
{
    return (string) DB::table('stock_levels')->where('warehouse_id', $warehouse)->where('product_id', $product)->value('quantity');
}

it('crée les stocks initiaux par des mouvements d’entrée, sans doublon', function () {
    $d = stockDemo();
    $movements = DB::table('stock_movements')->count();
    test()->seed(DemoSeeder::class);

    // 46 entrées de matières et 4 de produits finis (stocks initiaux, approvisionnement), bon 1 envoyé puis reçu, bon 2 envoyé ;
    // production des deux sites, produits laitiers compris : 31 matières sorties vers les ateliers, dont une sans demande (2 mouvements chacune), 38 consommées, 12 entrées à la réception par les sites ;
    // caisse : 3 produits mis en rayon (2 mouvements chacun), 8 lignes vendues, 1 annulée ;
    // remises : 6 lignes vendues dans les 4 sessions clôturées de SITE-01 (2 + 2 + 1 + 1), 1 dans celle de SITE-02, 1 dans sa caisse bloquée.
    expect($movements)->toBe(46 + 4 + 3 + 5 + 3 + 31 * 2 + 38 + 12 + 3 * 2 + 8 + 1 + 6 + 1 + 1)
        ->and(DB::table('stock_movements')->count())->toBe($movements)
        ->and(DB::table('stock_movements')->whereNull('reference_type')->distinct()->pluck('type')->all())->toBe(['in'])
        ->and(levelOf($d['mag_mp'], $d['flour']))->toBe('1350.000')
        ->and(levelOf($d['mag_s1'], $d['flour']))->toBe('976.000');
});

it('reproduit le magasin général de la maquette : valeur, unités d’achat, levure sous le minimum', function () {
    $d = stockDemo();
    $overview = app(StockOverview::class)->build(null);
    $central = collect($overview['central'][0]['rows'])->keyBy('sku');

    expect($overview['central'][0]['code'])->toBe('SITE-01-E01')
        ->and($central->sum('value'))->toBe(1759900)
        ->and($central['MP-0001'])->toMatchArray(['stock_purchase' => '27', 'minimum_purchase' => '10', 'value' => 769500, 'state' => 'ok'])
        ->and($central['MP-0002'])->toMatchArray(['stock_purchase' => '3', 'minimum_purchase' => '4', 'state' => 'below'])
        ->and(collect($overview['sites'])->pluck('code')->all())->toBe(['SITE-01', 'SITE-02', 'SITE-03'])
        ->and(collect($overview['site_rows'])->firstWhere('sku', 'MP-0001')['cells'][$d['site1']])->toMatchArray(['stock' => '976', 'stock_purchase' => '19.52'])
        ->and(collect($overview['below'])->where('scope', 'central')->pluck('sku')->all())->toBe(['MP-0002'])
        ->and($overview['value'])->toBeGreaterThan(1759900);
});

it('convertit une saisie en unités d’achat dans l’unité de stock', function () {
    $d = stockDemo();

    app(RecordStockMovement::class)->handle($d['central'], [
        new MovementLine($d['mag_mp'], $d['flour'], MovementType::Out, '2.5', 'Bon de sortie vers SITE-01-E02', MovementLine::UNIT_PURCHASE),
        new MovementLine($d['mag_mp'], $d['eggs'], MovementType::Out, '1', null, MovementLine::UNIT_PURCHASE),
    ]);

    expect(levelOf($d['mag_mp'], $d['flour']))->toBe('1225.000')     // 1 350 - 2,5 × 50
        ->and(levelOf($d['mag_mp'], $d['eggs']))->toBe('690.000');    // 720 - 1 plateau de 30
});

it('bloque une sortie au-delà du stock (RG-04) avec un message en français', function () {
    $d = stockDemo();

    expect(fn () => app(RecordStockMovement::class)->handle($d['central'], [new MovementLine($d['mag_mp'], $d['yeast'], MovementType::Out, '16')]))
        ->toThrow(BusinessRuleViolation::class, 'Stock insuffisant pour Levure boulangère : disponible 15 kg, demandé 16 kg.');
    expect(levelOf($d['mag_mp'], $d['yeast']))->toBe('15.000');
});

it('exige un motif pour un ajustement et la permission d’ajuster', function () {
    $d = stockDemo();

    expect(fn () => app(RecordStockMovement::class)->handle($d['director'], [new MovementLine($d['mag_mp'], $d['yeast'], MovementType::Adjustment, '-1')]))
        ->toThrow(BusinessRuleViolation::class, 'motif est obligatoire')
        ->and(fn () => app(RecordStockMovement::class)->handle($d['central'], [new MovementLine($d['mag_mp'], $d['yeast'], MovementType::Adjustment, '-1', 'Casse')]))
        ->toThrow(AuthorizationException::class);

    app(RecordStockMovement::class)->handle($d['director'], [new MovementLine($d['mag_mp'], $d['yeast'], MovementType::Adjustment, '-1', 'Sachet abîmé')]);
    expect(levelOf($d['mag_mp'], $d['yeast']))->toBe('14.000');
});

it('limite le gérant aux emplacements de son site', function () {
    $d = stockDemo();

    app(RecordStockMovement::class)->handle($d['manager'], [new MovementLine($d['mag_s2'], $d['flour'], MovementType::Out, '10')]);
    expect(fn () => app(RecordStockMovement::class)->handle($d['manager'], [new MovementLine($d['mag_s1'], $d['flour'], MovementType::Out, '10')]))
        ->toThrow(AuthorizationException::class);
});

it('surcharge le minimum d’un site, trace l’audit, puis revient au minimum global', function () {
    $d = stockDemo();

    app(SetStockMinimum::class)->handle($d['director'], $d['site2'], $d['flour'], '600');
    $cell = fn () => collect(app(StockOverview::class)->build(null)['site_rows'])->firstWhere('sku', 'MP-0001')['cells'][$d['site2']];
    expect($cell())->toMatchArray(['minimum' => '600', 'overridden' => true, 'state' => 'below'])
        ->and(DB::table('audit_logs')->where('action', 'inventory.minimum.changed')->count())->toBe(1);

    app(SetStockMinimum::class)->handle($d['director'], $d['site2'], $d['flour'], null);
    expect($cell())->toMatchArray(['minimum' => '500', 'overridden' => false])
        ->and(fn () => app(SetStockMinimum::class)->handle($d['manager'], $d['site2'], $d['flour'], '1'))->toThrow(AuthorizationException::class);
});

it('filtre l’historique des mouvements et donne le solde après chaque mouvement', function () {
    $d = stockDemo();
    app(RecordStockMovement::class)->handle($d['central'], [new MovementLine($d['mag_mp'], $d['flour'], MovementType::Out, '50')]);

    $result = app(MovementHistory::class)->search($d['director'], null, ['warehouse' => $d['mag_mp'], 'product' => $d['flour']]);
    expect($result['total'])->toBe(9)       // stock initial, approvisionnement, 5 bons confirmés, la sortie directe de la direction, la sortie ci-dessus
        ->and($result['rows'][0])->toMatchArray(['type' => 'out', 'type_label' => 'Sortie', 'quantity' => '-50', 'balance_after' => '1300', 'author' => 'Magasinier général (démo)'])
        ->and(app(MovementHistory::class)->search($d['director'], [$d['site2']], [])['total'])->toBe(40)
        ->and(app(MovementHistory::class)->search($d['director'], null, ['type' => 'out'])['total'])->toBe(40 + 8 + 8);     // la sortie ci-dessus, la perte à réception, 38 consommations d'atelier, 8 ventes de la session ouverte et 8 des sessions clôturées
});

it('protège les écrans de stock : visiteur, caissière, gérant, directeur', function () {
    $d = stockDemo();
    $as = fn (string $id) => test()->actingAs(User::query()->findOrFail($id));

    $this->get('/stocks')->assertRedirect('/login');
    $this->get('/stocks/movements')->assertRedirect('/login');

    $as($d['cashier']);
    $this->get('/stocks')->assertForbidden();
    $this->get('/stocks/movements')->assertForbidden();
    $this->post('/stocks/movements', [])->assertForbidden();
    $this->post('/stocks/minimums', [])->assertForbidden();

    $as($d['manager']);
    $this->get('/stocks')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('stocks/index')->has('overview.central', 0)->where('overview.sites.0.code', 'SITE-02')->has('overview.sites', 1)
        ->where('consolidated', false)->where('movementForm.types', [['value' => 'out', 'label' => 'Sortie'], ['value' => 'scrap', 'label' => 'Rebut']]));
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->has('stock.overview.below')->missing('stock.overview.value')->has('stock.movementForm'));

    $as($d['director']);
    $this->get('/stocks')->assertOk()->assertInertia(fn (Assert $page) => $page->where('consolidated', true)->has('sites', 3)->where('can.minimum', true));
    $this->get("/stocks?site={$d['site2']}")->assertInertia(fn (Assert $page) => $page->where('selectedSite', $d['site2'])->has('overview.central', 0));
    $this->get('/stocks/movements?type=in')->assertOk()->assertInertia(fn (Assert $page) => $page->component('stocks/movements')->where('history.total', 50 + 12 + 1));
});

it('ouvre les stocks de tous les sites au Responsable Achats, en lecture seule', function () {
    $d = stockDemo();
    $this->actingAs(User::query()->findOrFail($d['purchasing']));

    $this->get('/stocks')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('stocks/index')->where('overview.central.0.code', 'SITE-01-E01')->has('overview.sites', 3)
        ->where('movementForm', null)->where('can.minimum', false));
    // Matières premières seulement, hors bons de livraison.
    $raw = DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->where('p.type', 'raw')->whereRaw("m.reference_type IS DISTINCT FROM 'transfer'")->count();
    expect($raw)->toBe(46 + 62 + 38);       // dont approvisionnement, sorties et consommations des ateliers
    $this->get('/stocks/movements')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('stocks/movements')->where('history.total', $raw)->where('movementForm', null));
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->has('stock.overview.below')->missing('stock.overview.value')->where('stock.movementForm', null));

    $this->post('/stocks/movements', [
        'warehouse_id' => $d['mag_mp'], 'type' => 'in', 'lines' => [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'stock']],
    ])->assertForbidden();
    $this->post('/stocks/minimums', ['site_id' => $d['site2'], 'product_id' => $d['flour'], 'quantity' => '1'])->assertForbidden();
    expect(fn () => app(RecordStockMovement::class)->handle($d['purchasing'], [new MovementLine($d['mag_mp'], $d['flour'], MovementType::In, '1')]))
        ->toThrow(AuthorizationException::class)
        ->and(levelOf($d['mag_mp'], $d['flour']))->toBe('1350.000');
});

it('enregistre un mouvement depuis l’écran et affiche l’erreur métier sous le formulaire', function () {
    $d = stockDemo();
    $this->actingAs(User::query()->findOrFail($d['central']));

    $this->post('/stocks/movements', [
        'warehouse_id' => $d['mag_mp'], 'type' => 'out', 'reason' => '',
        'lines' => [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'purchase'], ['product_id' => $d['eggs'], 'quantity' => '30', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors()->assertSessionHas('success', '2 mouvements enregistrés.');

    $this->from('/stocks')->post('/stocks/movements', [
        'warehouse_id' => $d['mag_mp'], 'type' => 'out', 'lines' => [['product_id' => $d['yeast'], 'quantity' => '100', 'unit' => 'stock']],
    ])->assertRedirect('/stocks')->assertSessionHasErrors(['action' => 'Stock insuffisant pour Levure boulangère : disponible 15 kg, demandé 100 kg.']);

    $this->post('/stocks/movements', ['warehouse_id' => $d['mag_mp'], 'type' => 'adjustment', 'lines' => [['product_id' => $d['yeast'], 'quantity' => '-1', 'unit' => 'stock']]])
        ->assertSessionHasErrors(['reason' => 'Le motif est obligatoire pour un ajustement ou un rebut.']);

    expect(levelOf($d['mag_mp'], $d['flour']))->toBe('1300.000');
});

it('modifie le minimum d’un site depuis l’écran (direction)', function () {
    $d = stockDemo();
    $this->actingAs(User::query()->findOrFail($d['director']));

    $this->post('/stocks/minimums', ['site_id' => $d['site2'], 'product_id' => $d['flour'], 'quantity' => '450'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Minimum du site enregistré.');
    expect(DB::table('stock_minimums')->value('quantity'))->toBe('450.000');
});

it('affiche les produits finis dans leur onglet et accepte leurs mouvements', function () {
    $d = stockDemo();
    $this->actingAs(User::query()->findOrFail($d['central']));
    $bread = (string) DB::table('products')->where('sku', 'PF-0005')->value('id');
    $store = (string) DB::table('warehouses')->where('code', 'SITE-01-E02')->value('id');

    $rows = fn () => collect(app(StockOverview::class)->finished(null)['site_rows'])->keyBy('sku');
    expect($rows())->toHaveCount(16)->and($rows()['PF-0005']['cells'][$d['site1']]['stock'])->toBe('100');       // croissants d'hier, confirmés par le gérant

    $this->post('/stocks/movements', ['warehouse_id' => $store, 'type' => 'in', 'lines' => [['product_id' => $bread, 'quantity' => '10', 'unit' => 'stock']]])
        ->assertSessionHasNoErrors();
    expect($rows()['PF-0005']['cells'][$d['site1']])->toMatchArray(['stock' => '110', 'value' => 15400]);     // 110 × 140 F

    $this->get('/stocks?tab=finished')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'finished')->has('overview.site_rows', 16)->has('movementForm.products', 28));
});
