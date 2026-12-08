<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Payment;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

function saleUser(string $name): string
{
    return (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
}

function saleAs(string $name): void
{
    test()->actingAs(User::query()->findOrFail(saleUser($name)));
}

function saleSku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

/** Stock de vente de SITE-02. */
function shelf(string $code = 'SITE-02-E07'): string
{
    return (string) DB::table('warehouses')->where('code', $code)->value('id');
}

/** @param list<array{0: string, 1: string, 2: string}> $lots numéro, date limite, quantité */
function shelve(string $sku, string $quantity, array $lots = []): void
{
    app(RecordStockMovement::class)->handle(saleUser('directeur'), [new MovementLine(shelf(), saleSku($sku), MovementType::In, $quantity,
        lots: array_map(fn (array $l) => ['lot_number' => $l[0], 'expires_on' => $l[1], 'quantity' => $l[2]], $lots))]);
}

function openRegister(string $name = 'caissiere', int $amount = 10000): void
{
    app(OpenCashSession::class)->handle(saleUser($name), shelf(), $amount);
}

/** Vente en espèces, compte juste, par l'Action. */
function sellCash(string $sku, int $quantity, int $total, string $name = 'caissiere'): string
{
    return app(RecordSale::class)->handle(saleUser($name), Id::generate(), [saleSku($sku) => $quantity], Payment::cash($total), $total)['id'];
}

/** @param array<string, mixed> $override */
function postSale(string $sku, int $quantity, int $total, array $override = []): TestResponse
{
    return test()->post('/shop/sales', $override + [
        'request_id' => Id::generate(), 'lines' => [['product_id' => saleSku($sku), 'quantity' => $quantity]],
        'total' => $total, 'method' => 'cash', 'received' => $total,
    ]);
}

function inDays(int $days): string
{
    return now('Africa/Porto-Novo')->addDays($days)->format('Y-m-d');
}

/** @return array<string, string> lot => reste */
function shelfLots(): array
{
    return DB::table('stock_lots')->where('warehouse_id', shelf())->orderBy('lot_number')->pluck('quantity', 'lot_number')->all();
}

it('vend en espèces : prix du catalogue, monnaie à rendre, stock en baisse, ticket numéroté', function () {
    shelve('PF-0001', '10');
    saleAs('caissiere');
    $this->post('/shop/register/open', ['warehouse_id' => shelf(), 'opening_amount' => 10000])->assertSessionHasNoErrors();

    postSale('PF-0001', 3, 450, ['received' => 1000])->assertSessionHasNoErrors()->assertRedirect('/shop/register');
    $sale = DB::table('sales')->first();
    expect($sale)->number->toBe('TK-'.now('Africa/Porto-Novo')->format('Y').'-000001')
        ->total_amount->toBe(450)->cash_received->toBe(1000)->cash_change->toBe(550)->fiscal_data->toBeNull()
        ->and(DB::table('sale_lines')->first())->unit_price->toBe(150)->quantity->toBe(3)
        ->and(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('7.000');

    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->component('shop/register')
        ->where('lastSale.cash_change', 550)->where('products.0.stock', 7)->where('products.0.unit_price', 150));
    $this->get("/shop/sales/{$sale->id}")->assertInertia(fn (Assert $page) => $page->component('shop/ticket')->where('sale.lines.0.line_total', 450));
});

it('ne fait jamais passer le stock sous zéro, même si le produit l’autorise', function () {
    DB::table('products')->where('sku', 'PF-0001')->update(['allow_negative_stock' => true]);
    shelve('PF-0001', '5');
    shelve('PF-0002', '5');
    openRegister();
    sellCash('PF-0001', 3, 450);

    // Le panier entier est refusé, y compris l'article disponible.
    expect(fn () => app(RecordSale::class)->handle(saleUser('caissiere'), Id::generate(), [saleSku('PF-0002') => 1, saleSku('PF-0001') => 3], Payment::cash(1000), 550))
        ->toThrow(BusinessRuleViolation::class, 'Stock insuffisant pour Pain standard')
        ->and(fn () => sellCash('PF-0003', 1, 50))->toThrow(BusinessRuleViolation::class, 'Stock insuffisant')
        ->and(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('2.000')
        ->and(Fixtures::level(shelf(), saleSku('PF-0002')))->toBe('5.000')
        ->and(DB::table('sales')->count())->toBe(1);

    // Aucun numéro perdu ni réutilisé.
    sellCash('PF-0001', 2, 300);
    expect(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('0.000')
        ->and(DB::table('sales')->orderBy('number')->pluck('number')->map(fn ($n) => substr($n, -6))->all())->toBe(['000001', '000002']);
});

it('sort d’abord la date limite la plus proche, refuse les lots périmés et remet l’annulation dans les mêmes lots', function () {
    shelve('PF-0011', '30', [['L-PERIME', inDays(-1), '10'], ['L-LOIN', inDays(9), '10'], ['L-PROCHE', inDays(3), '10']]);
    openRegister();
    saleAs('caissiere');
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page
        ->where('products', fn ($products) => collect($products)->firstWhere('sku', 'PF-0011')['stock'] === 20));

    $sale = sellCash('PF-0011', 12, 2400);
    expect(shelfLots())->toBe(['L-LOIN' => '8.000', 'L-PERIME' => '10.000', 'L-PROCHE' => '0.000'])
        ->and(fn () => sellCash('PF-0011', 9, 1800))->toThrow(BusinessRuleViolation::class, 'hors lots périmés');

    app(CancelSale::class)->handle(saleUser('gerant'), $sale, 'Erreur de saisie');
    expect(shelfLots())->toBe(['L-LOIN' => '10.000', 'L-PERIME' => '10.000', 'L-PROCHE' => '10.000'])
        ->and(Fixtures::level(shelf(), saleSku('PF-0011')))->toBe('30.000');
});

it('réserve l’annulation à la direction et au gérant du site, une seule fois, avec un motif', function () {
    shelve('PF-0001', '20');
    openRegister();
    $sale = sellCash('PF-0001', 2, 300);

    foreach (['caissiere', 'boutiquier', 'agent.site2', 'gerant.site1'] as $name) {
        expect(fn () => app(CancelSale::class)->handle(saleUser($name), $sale, 'Essai'))->toThrow(AuthorizationException::class);
    }
    saleAs('caissiere');
    $this->post("/shop/sales/{$sale}/cancel", ['reason' => 'Essai'])->assertForbidden();
    saleAs('gerant');
    $this->post("/shop/sales/{$sale}/cancel", ['reason' => ' '])->assertSessionHasErrors('reason');
    $this->post("/shop/sales/{$sale}/cancel", ['reason' => 'Client parti'])->assertSessionHasNoErrors();
    expect(DB::table('sales')->first())->status->toBe('cancelled')->cancel_reason->toBe('Client parti')->cancelled_by->toBe(saleUser('gerant'))
        ->and(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('20.000')
        ->and(fn () => app(CancelSale::class)->handle(saleUser('directeur'), $sale, 'Encore'))->toThrow(BusinessRuleViolation::class, 'déjà annulé');

    $kept = sellCash('PF-0001', 1, 150);
    app(CancelSale::class)->handle(saleUser('directeur'), $kept, 'Direction');
    expect(DB::table('audit_logs')->where('action', 'sales.sale.cancelled')->count())->toBe(2);
});

it('exige opérateur et référence Mobile Money, et refuse une référence déjà utilisée', function () {
    shelve('PF-0001', '20');
    openRegister();
    saleAs('caissiere');
    $mobile = ['method' => 'mobile_money', 'received' => null, 'operator' => 'mtn', 'reference' => 'ab 123'];

    postSale('PF-0001', 1, 150, ['method' => 'mobile_money', 'received' => null])->assertSessionHasErrors(['operator', 'reference']);
    postSale('PF-0001', 1, 150, $mobile)->assertSessionHasNoErrors();
    postSale('PF-0001', 1, 150, ['reference' => 'AB123'] + $mobile)->assertSessionHasErrors('action');
    postSale('PF-0001', 1, 150, ['operator' => 'moov'] + $mobile)->assertSessionHasNoErrors();
    expect(DB::table('sales')->orderBy('number')->pluck('mobile_operator', 'number')->values()->all())->toBe(['mtn', 'moov'])
        ->and(DB::table('sales')->value('mobile_reference'))->toBe('AB123');
});

it('refuse un paiement insuffisant et un total qui n’est plus celui du catalogue', function () {
    shelve('PF-0001', '20');
    openRegister();
    saleAs('caissiere');

    postSale('PF-0001', 2, 300, ['received' => 200])->assertSessionHasErrors('action');
    postSale('PF-0001', 2, 100)->assertSessionHasErrors('action');
    postSale('MP-0001', 1, 0)->assertSessionHasErrors('action');
    expect(DB::table('sales')->count())->toBe(0);
});

it('n’enregistre qu’une vente pour un panier envoyé deux fois', function () {
    shelve('PF-0001', '20');
    openRegister();
    saleAs('caissiere');
    $id = Id::generate();

    postSale('PF-0001', 2, 300, ['request_id' => $id])->assertSessionHasNoErrors();
    postSale('PF-0001', 2, 300, ['request_id' => $id])->assertSessionHasNoErrors();
    postSale('PF-0001', 5, 750, ['request_id' => $id])->assertSessionHasErrors('action');
    expect(DB::table('sales')->count())->toBe(1)->and(Fixtures::level(shelf(), saleSku('PF-0001')))->toBe('18.000');
});

it('clôture à l’aveugle : l’écart et l’alerte vont à la direction, la caissière ne voit que son comptage', function () {
    shelve('PF-0001', '100');
    openRegister();
    sellCash('PF-0001', 10, 1500);
    app(CancelSale::class)->handle(saleUser('gerant'), sellCash('PF-0001', 4, 600), 'Erreur');
    saleAs('caissiere');
    postSale('PF-0001', 2, 300, ['method' => 'mobile_money', 'received' => null, 'operator' => 'moov', 'reference' => 'X1'])->assertSessionHasNoErrors();

    $hidden = ['expected_amount', 'gap_amount', 'cash_total', 'mobile_total', 'sales_count', 'cancelled_count'];
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->where('session', fn ($s) => collect($s)->keys()->sort()->values()->all() === ['number', 'opened_at', 'site', 'warehouse_id']));

    // Attendu : 10 000 + 1 500 ; compté : 11 000.
    $this->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 2, '50' => null]])->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Caisse clôturée : votre comptage est enregistré.');
    expect(DB::table('cash_sessions')->first())->status->toBe('closed')->counted_amount->toBe(11000)->expected_amount->toBe(11500)->gap_amount->toBe(-500)
        ->cash_total->toBe(1500)->mobile_total->toBe(300)->sales_count->toBe(2)->cancelled_count->toBe(1)
        ->and(DB::table('alerts')->first())->type->toBe('cash_gap')->detail->toContain('Manquant de 500 F CFA');

    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->has('sessions', 1)->where('sessions.0.counted_amount', 11000)
        ->where('sessions.0', fn ($s) => array_intersect(array_keys(collect($s)->all()), $hidden) === []));
    $this->get('/alerts')->assertForbidden();
    saleAs('boutiquier');
    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->has('sessions', 0));
    saleAs('gerant');
    $this->get('/shop/sessions')->assertForbidden();
    saleAs('directeur');
    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->where('sessions.0.gap_amount', -500)->where('sessions.0.expected_amount', 11500));
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->where('alerts.0.type_label', 'Écart de caisse'));
});

it('fige une caisse clôturée et n’ouvre aucune alerte quand le compte est juste', function () {
    shelve('PF-0001', '100');
    openRegister();
    $sale = sellCash('PF-0001', 10, 1500);
    saleAs('caissiere');
    $this->post('/shop/register/open', ['warehouse_id' => shelf(), 'opening_amount' => 0])->assertSessionHasErrors('action');
    $this->post('/shop/register/close', ['counts' => ['7' => 1]])->assertSessionHasErrors('counts');
    $this->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 3]])->assertSessionHasNoErrors();

    expect(DB::table('alerts')->count())->toBe(0)
        ->and(fn () => app(CancelSale::class)->handle(saleUser('directeur'), $sale, 'Trop tard'))->toThrow(BusinessRuleViolation::class, 'clôturée')
        ->and(fn () => sellCash('PF-0001', 1, 150))->toThrow(BusinessRuleViolation::class, 'pas ouverte');
    $this->post('/shop/register/close', ['counts' => ['500' => 1]])->assertSessionHasErrors('action');
    $this->post('/shop/register/open', ['warehouse_id' => shelf(), 'opening_amount' => 0])->assertSessionHasNoErrors();
});

it('laisse vendre le boutiquier et l’agent commercial, sur leur site seulement', function () {
    shelve('PF-0001', '20');
    foreach (['boutiquier', 'agent.site2'] as $name) {
        openRegister($name);
        sellCash('PF-0001', 1, 150, $name);
    }
    expect(fn () => openRegister('agent.site3'))->toThrow(BusinessRuleViolation::class, 'hors de vos sites')
        ->and(fn () => openRegister('directeur'))->toThrow(BusinessRuleViolation::class)
        ->and(fn () => app(OpenCashSession::class)->handle(saleUser('agent.site2'), shelf('SITE-02-E06'), 0))->toThrow(BusinessRuleViolation::class);
    foreach (['directeur', 'gerant', 'livreur', 'magasinier.site'] as $name) {
        saleAs($name);
        $this->get('/shop/register')->assertForbidden();
    }

    // Un vendeur ne voit que ses tickets, le gérant ceux de son site, la direction tous.
    $sale = (string) DB::table('sales')->where('created_by', saleUser('boutiquier'))->value('id');
    foreach (['boutiquier' => 1, 'agent.site2' => 1, 'caissiere' => 0, 'gerant' => 2, 'gerant.site1' => 0, 'directeur' => 2] as $name => $count) {
        saleAs($name);
        $this->get('/shop/sales')->assertInertia(fn (Assert $page) => $page->has('history.rows', $count));
        $this->get("/shop/sales/{$sale}")->assertStatus(in_array($name, ['boutiquier', 'gerant', 'directeur'], true) ? 200 : 404);
    }
    saleAs('gerant');
    $this->get('/shop/sales?date=2026-01-01&number=000002')->assertInertia(fn (Assert $page) => $page->has('history.rows', 1)->where('history.rows.0.can_cancel', true));
    $this->get('/shop/sales?date=2026-01-01')->assertInertia(fn (Assert $page) => $page->has('history.rows', 0));
});

it('compte le chiffre d’affaires du jour et de la période, par site, sans les annulations', function () {
    shelve('PF-0001', '100');
    openRegister();
    sellCash('PF-0001', 10, 1500);
    app(CancelSale::class)->handle(saleUser('gerant'), sellCash('PF-0001', 4, 600), 'Erreur');
    $old = sellCash('PF-0001', 2, 300);
    $lastYear = now('Africa/Porto-Novo')->subYear()->format('Y-m-d');
    DB::table('sales')->where('id', $old)->update(['sold_at' => "{$lastYear} 10:00:00"]);

    saleAs('directeur');
    $this->get('/overview')->assertInertia(fn (Assert $page) => $page->where('sales.turnover', 1500)->where('sales.turnover_today', 1500)
        ->has('sales.rows', 3)->where('sales.rows.0.turnover', 0)
        ->where('sales.rows.1', fn ($r) => collect($r)->except('id', 'name')->all() == ['code' => 'SITE-02', 'turnover_today' => 1500, 'turnover' => 1500, 'tickets' => 1, 'cancelled' => 1]));
    $this->get("/overview?mode=month&date={$lastYear}")->assertInertia(fn (Assert $page) => $page->where('sales.turnover', 300)->where('sales.turnover_today', 1500));
});
