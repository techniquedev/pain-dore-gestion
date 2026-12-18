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
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Data\MaterialInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

/** Circuit de production du bloc 3 (retours cliente du 15/12) : deux sites de production, SITE-01 et SITE-02. */
uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

function circuitAs(string $name): string
{
    $id = (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
    test()->actingAs(User::query()->findOrFail($id));

    return $id;
}

function circuitSku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

function circuitSite(string $code): string
{
    return (string) DB::table('sites')->where('code', $code)->value('id');
}

function circuitPlace(string $type, string $site = 'SITE-02'): string
{
    return (string) DB::table('warehouses')->where('type', $type)->where('site_id', circuitSite($site))->value('id');
}

/** @param array<string, string> $quantities */
function circuitStock(string $place, array $quantities): void
{
    app(RecordStockMovement::class)->handle(circuitAs('directeur'), array_map(
        fn (string $sku, string $q) => new MovementLine($place, circuitSku($sku), MovementType::In, $q), array_keys($quantities), $quantities,
    ));
}

function circuitRequest(string $workshop = 'workshop_bakery', int $days = 1, string $flour = '100', string $site = 'SITE-02'): string
{
    circuitAs($site === 'SITE-02' ? 'responsable.production.site2' : 'responsable.production');
    test()->post('/production/requests', [
        'workshop_id' => circuitPlace($workshop, $site), 'needed_on' => now('Africa/Porto-Novo')->format('Y-m-d'), 'days' => $days,
        'lines' => [['product_id' => circuitSku('MP-0001'), 'quantity' => $flour, 'unit' => 'stock']],
    ])->assertSessionHasNoErrors();

    return (string) DB::table('material_requests')->orderByDesc('number')->value('id');
}

function circuitPrepare(string $request, string $flour = '100', int $days = 1, string $sku = 'MP-0001'): TestResponse
{
    circuitAs('magasinier.central');

    return test()->post('/stocks/issues', [
        'from_warehouse_id' => circuitPlace('central_store', 'SITE-01'), 'workshop_id' => DB::table('material_requests')->where('id', $request)->value('workshop_id'),
        'request_id' => $request, 'days' => $days, 'lines' => [['product_id' => circuitSku($sku), 'quantity' => $flour, 'unit' => 'stock']],
    ]);
}

/** Lot de pâtons de SITE-02, remis à l'enfourneur. */
function circuitDough(int $count = 400): string
{
    circuitStock(circuitPlace('workshop_bakery'), ['MP-0001' => '50']);
    $batch = app(RecordKneading::class)->handle(circuitAs('boulanger.site2'), circuitPlace('workshop_bakery'), [new MaterialInput(circuitSku('MP-0001'), '50')], [circuitSku('PF-0001') => $count])['id'];
    test()->post("/production/batches/{$batch}/hand")->assertSessionHasNoErrors();

    return $batch;
}

function circuitLine(string $batch): string
{
    return (string) DB::table('production_batch_lines')->where('batch_id', $batch)->value('id');
}

/** Lot cuit, prêt à répartir. */
function circuitBaked(int $count = 400): string
{
    $batch = circuitDough($count);
    circuitAs('enfourneur.site2');
    test()->post("/production/batches/{$batch}/receive", ['lines' => [['id' => circuitLine($batch), 'quantity' => $count]]])->assertSessionHasNoErrors();
    test()->post("/production/batches/{$batch}/bake", ['lines' => [['id' => circuitLine($batch), 'good' => $count]]])->assertSessionHasNoErrors();

    return $batch;
}

function circuitPhoto(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('r.png', (string) file_get_contents(app_path('Modules/Production/Database/Seeders/demo-rebut.png')));
}

it('sert l’atelier d’un autre site de production : demande, bon du magasin général, réception (bloc 3)', function () {
    $central = circuitPlace('central_store', 'SITE-01');
    $workshop = circuitPlace('workshop_bakery');
    circuitStock($central, ['MP-0001' => '150', 'MP-0002' => '10']);
    $request = circuitRequest();
    expect(DB::table('material_requests')->sole())->number->toStartWith('DM-')->status->toBe('requested')->site_id->toBe(circuitSite('SITE-02'));

    circuitAs('magasinier.central');
    $this->get('/home')->assertInertia(fn (Assert $p) => $p->where('pendingRequests', 1));
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->has('requests', 1)->where('requests.0.lines.0.requested_label', '100 kg')
        ->where('requests.0.from', 'Magasin général (SITE-01)')->where('requests.0.workshop', 'Atelier boulangerie')->where('requests.0.site', 'SITE-02 · Boutique A'));
    // Sans demande, le magasin général ne sert aucun atelier ; une demande ne s'élargit pas.
    $this->post('/stocks/issues', ['from_warehouse_id' => $central, 'workshop_id' => $workshop, 'lines' => [['product_id' => circuitSku('MP-0001'), 'quantity' => '10', 'unit' => 'stock']], 'reason' => 'Essai'])->assertForbidden();
    circuitPrepare($request, sku: 'MP-0002')->assertSessionHasErrors('action');
    circuitPrepare($request)->assertSessionHasNoErrors();
    circuitPrepare($request)->assertSessionHasErrors('action');                      // un seul bon à la fois
    expect(DB::table('material_requests')->value('status'))->toBe('prepared')->and(Fixtures::level($central, circuitSku('MP-0001')))->toBe('150.000');

    // Le bon suit le même trajet que la demande.
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->where('issues.0.from', 'Magasin général (SITE-01)')->where('issues.0.workshop', 'Atelier boulangerie')->where('issues.0.site', 'SITE-02 · Boutique A'));

    // Le boulanger de l'autre site ne confirme pas ; un refus rend la demande au magasinier.
    $issue = DB::table('workshop_issues')->value('id');
    circuitAs('boulanger');
    $this->post("/production/materials/{$issue}/confirm")->assertForbidden();
    circuitAs('boulanger.site2');
    $this->post("/production/materials/{$issue}/refuse", ['reason' => 'Sac ouvert'])->assertSessionHasNoErrors();
    expect(DB::table('material_requests')->value('status'))->toBe('requested');

    circuitPrepare($request, '80')->assertSessionHasNoErrors();
    circuitAs('boulanger.site2');
    $this->post('/production/materials/'.DB::table('workshop_issues')->where('status', 'issued')->value('id').'/confirm')->assertSessionHasNoErrors();
    expect(DB::table('material_requests')->value('status'))->toBe('received')
        ->and(Fixtures::level($central, circuitSku('MP-0001')))->toBe('70.000')->and(Fixtures::level($workshop, circuitSku('MP-0001')))->toBe('80.000');
    circuitAs('responsable.production.site2');
    $this->get('/production/requests')->assertInertia(fn (Assert $p) => $p->where('requests.0.lines.0.sent_label', '80 kg')->where('form.from', 'Magasin général (SITE-01)')
        ->where('form.workshops', fn ($w) => collect($w)->pluck('site')->unique()->all() === ['SITE-02 · Boutique A'] && count($w) === 2));
});

it('réserve la sortie sans demande à la direction, avec un motif', function () {
    $central = circuitPlace('central_store', 'SITE-01');
    $shelf = circuitPlace('bakery_pastry');
    $workshop = circuitPlace('workshop_bakery');
    circuitStock($central, ['MP-0001' => '50']);
    circuitStock($shelf, ['MP-0001' => '50']);
    $issue = fn (string $from, string $to, ?string $reason = 'Responsable absent') => $this->post('/stocks/issues', [
        'from_warehouse_id' => $from, 'workshop_id' => $to, 'reason' => $reason, 'lines' => [['product_id' => circuitSku('MP-0001'), 'quantity' => '10', 'unit' => 'stock']],
    ]);

    // Le gérant n'a plus l'écran ; le magasinier général ne prépare que des demandes, même depuis un emplacement du site principal.
    circuitAs('gerant');
    $this->get('/stocks/issues')->assertForbidden();
    $issue($shelf, $workshop)->assertForbidden();
    circuitAs('magasinier.central');
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->where('form.direct', false)->has('form.stores', 1)->where('form.stores.0.id', $central)->has('form.workshops', 0));
    $issue(circuitPlace('bakery_pastry', 'SITE-01'), circuitPlace('workshop_bakery', 'SITE-01'))->assertForbidden();
    $issue($central, $workshop)->assertForbidden();

    circuitAs('directeur');
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->where('form.direct', true)->has('form.workshops', 5));
    $issue($central, $workshop, null)->assertSessionHasErrors('reason');
    $issue($central, $workshop, '   ')->assertSessionHasErrors('reason');
    $issue($shelf, circuitPlace('workshop_bakery', 'SITE-01'))->assertSessionHasErrors('action');       // atelier d'un autre site
    expect(DB::table('workshop_issues')->count())->toBe(0);
    $issue($central, $workshop)->assertSessionHasNoErrors();
    $issue($shelf, $workshop)->assertSessionHasNoErrors();
    expect(DB::table('workshop_issues')->pluck('direct_reason')->all())->toBe(['Responsable absent', 'Responsable absent'])
        ->and(DB::table('audit_logs')->where('action', 'inventory.issue.created')->get()->every(fn ($l) => str_contains((string) json_encode($l), 'Responsable absent')))->toBeTrue();

    // L'atelier lit le motif et confirme ; le stock bouge alors seulement.
    circuitAs('boulanger.site2');
    $this->get('/production/materials')->assertInertia(fn (Assert $p) => $p->where('issues.0.direct_reason', 'Responsable absent')->where('issues.0.can_decide', true));
    foreach (DB::table('workshop_issues')->pluck('id') as $id) {
        $this->post("/production/materials/{$id}/confirm")->assertSessionHasNoErrors();
    }
    expect(Fixtures::level($central, circuitSku('MP-0001')))->toBe('40.000')->and(Fixtures::level($shelf, circuitSku('MP-0001')))->toBe('40.000')
        ->and(Fixtures::level($workshop, circuitSku('MP-0001')))->toBe('20.000');
});

it('limite chaque responsable de production aux demandes, objectifs et commandes de son site ; la direction voit tout', function () {
    $today = now('Africa/Porto-Novo')->format('Y-m-d');
    $requests = ['SITE-01' => circuitRequest(site: 'SITE-01'), 'SITE-02' => circuitRequest()];
    $ask = fn (string $site) => ['workshop_id' => circuitPlace('workshop_bakery', $site), 'needed_on' => $today, 'days' => 1,
        'lines' => [['product_id' => circuitSku('MP-0001'), 'quantity' => '10', 'unit' => 'stock']]];
    $order = fn (string $site) => ['site_id' => circuitSite($site), 'customer' => "Client {$site}", 'deliver_on' => $today, 'lines' => [['product_id' => circuitSku('PF-0001'), 'quantity' => 10]]];
    $target = fn (string $site) => ['site_id' => circuitSite($site), 'date' => $today, 'targets' => [['product_id' => circuitSku('PF-0001'), 'quantity' => 100]]];
    $managers = ['SITE-01' => 'responsable.production', 'SITE-02' => 'responsable.production.site2'];

    foreach ($managers as $site => $name) {
        circuitAs($name);
        $this->post('/production/orders', $order($site))->assertSessionHasNoErrors();
        $this->post('/production/targets', $target($site))->assertSessionHasNoErrors();
    }
    $orders = DB::table('production_orders')->pluck('id', 'customer');
    foreach ($managers as $site => $name) {
        $other = $site === 'SITE-01' ? 'SITE-02' : 'SITE-01';
        circuitAs($name);
        $this->get('/production/requests')->assertInertia(fn (Assert $p) => $p->has('requests', 1)->where('requests.0.id', $requests[$site])->has('form.workshops', $site === 'SITE-01' ? 3 : 2));
        $this->get('/production/targets')->assertInertia(fn (Assert $p) => $p->has('sites', 1)->where('sites.0.id', circuitSite($site)));
        $this->get('/production/orders')->assertInertia(fn (Assert $p) => $p->has('orders', 1)->where('orders.0.customer', "Client {$site}")->has('form.sites', 1)->where('form.sites.0.id', circuitSite($site)));
        $this->get('/production')->assertInertia(fn (Assert $p) => $p->has('sites', 1)->where('sites.0.code', $site));

        $this->post('/production/requests', $ask($other))->assertForbidden();
        $this->post("/production/requests/{$requests[$other]}/cancel", ['reason' => 'Essai'])->assertForbidden();
        $this->post('/production/targets', $target($other))->assertForbidden();
        $this->post('/production/orders', $order($other))->assertForbidden();
        $this->post('/production/orders', $order($other) + ['manager_absent' => true])->assertForbidden();
        $this->put('/production/orders/'.$orders["Client {$other}"], $order($site))->assertForbidden();      // la prendre à l'autre site
        $this->put('/production/orders/'.$orders["Client {$site}"], $order($other))->assertForbidden();      // l'envoyer à l'autre site
        $this->post('/production/orders/'.$orders["Client {$other}"].'/cancel', ['reason' => 'Essai'])->assertForbidden();
    }
    expect(DB::table('material_requests')->pluck('status')->all())->toBe(['requested', 'requested'])
        ->and(DB::table('production_orders')->orderBy('customer')->pluck('status', 'customer')->all())->toBe(['Client SITE-01' => 'open', 'Client SITE-02' => 'open']);

    circuitAs('directeur');
    $this->get('/production/requests')->assertInertia(fn (Assert $p) => $p->has('requests', 2));
    $this->get('/production/targets')->assertInertia(fn (Assert $p) => $p->has('sites', 2));
    $this->get('/production/orders')->assertInertia(fn (Assert $p) => $p->has('orders', 2)->has('form.sites', 2));
    $this->post('/production/orders/'.$orders['Client SITE-02'].'/cancel', ['reason' => 'Client absent'])->assertSessionHasNoErrors();
});

it('réserve la demande au responsable de production et à la direction ; elle s’annule avant le bon', function () {
    $request = circuitRequest();
    foreach (['boulanger', 'magasinier.central', 'gerant'] as $name) {
        circuitAs($name);
        $this->post('/production/requests', [])->assertForbidden();
    }
    circuitAs('responsable.production.site2');
    $this->post("/production/requests/{$request}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/production/requests/{$request}/cancel", ['reason' => 'Four en panne'])->assertSessionHasNoErrors();
    circuitPrepare($request)->assertSessionHasErrors('action');
});

it('laisse la direction demander des matières pour un atelier, jusqu’au bon', function () {
    circuitStock(circuitPlace('central_store', 'SITE-01'), ['MP-0001' => '200']);
    $director = circuitAs('directeur');
    $this->get('/production/requests')->assertOk()->assertInertia(fn (Assert $p) => $p->has('form.workshops', 5));
    $this->post('/production/requests', [
        'workshop_id' => circuitPlace('workshop_pastry'), 'needed_on' => now('Africa/Porto-Novo')->format('Y-m-d'), 'days' => 2,
        'lines' => [['product_id' => circuitSku('MP-0001'), 'quantity' => '100', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors();
    expect(DB::table('material_requests')->sole())->status->toBe('requested')->created_by->toBe($director)->site_id->toBe(circuitSite('SITE-02'));

    circuitPrepare((string) DB::table('material_requests')->value('id'), days: 2)->assertSessionHasNoErrors();
    expect(DB::table('material_requests')->value('status'))->toBe('prepared');
});

it('ne contrôle la consommation qu’au dernier jour couvert par le bon', function () {
    circuitStock(circuitPlace('central_store', 'SITE-01'), ['MP-0001' => '200']);
    $request = circuitRequest(days: 3, flour: '150');
    circuitPrepare($request, '150', 3)->assertSessionHasNoErrors();
    $baker = circuitAs('boulanger.site2');
    $this->post('/production/materials/'.DB::table('workshop_issues')->value('id').'/confirm')->assertSessionHasNoErrors();
    $knead = fn () => app(RecordKneading::class)->handle($baker, circuitPlace('workshop_bakery'), [new MaterialInput(circuitSku('MP-0001'), '50')], [circuitSku('PF-0001') => 500]);
    $check = fn () => $this->artisan('production:check-consumption')->assertSuccessful()->run();
    $gaps = fn () => DB::table('alerts')->where('type', 'consumption_gap')->count();

    $knead();
    $check();
    expect($gaps())->toBe(0);                                                        // 100 kg attendent dans l'atelier
    $this->travel(1)->days();
    $knead();
    $check();
    expect($gaps())->toBe(0);
    $this->travel(1)->days();
    $check();                                                                        // troisième jour : 50 kg jamais déclarés
    expect(DB::table('alerts')->where('type', 'consumption_gap')->sole()->detail)->toContain('sorti 150 kg, consommé 100 kg, écart 50 kg');
    // Consommer ce reste plus tard n'est pas un écart.
    $this->travel(1)->days();
    $knead();
    $check();
    expect($gaps())->toBe(1);
});

it('signale les pâtons non retrouvés, à la remise puis à la cuisson', function () {
    $batch = circuitDough(400);
    circuitAs('enfourneur');                                                         // enfourneur de l'autre site
    $this->post("/production/batches/{$batch}/receive", ['lines' => [['id' => circuitLine($batch), 'quantity' => 400]]])->assertForbidden();

    circuitAs('enfourneur.site2');
    $this->get('/production/oven')->assertInertia(fn (Assert $p) => $p->where('batches.0.status', 'handed'));
    $this->post("/production/batches/{$batch}/receive", ['lines' => [['id' => circuitLine($batch), 'quantity' => 398]]])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->sole())->type->toBe('dough_gap')->severity->toBe('high')->detail->toContain('400 pâtons remis, 398 reçus, écart -2');

    $this->post("/production/batches/{$batch}/bake", ['lines' => [['id' => circuitLine($batch), 'good' => 390, 'scraps' => [['quantity' => 5, 'reason' => 'burnt', 'photo' => circuitPhoto()]]]]])
        ->assertSessionHasNoErrors();
    expect(DB::table('alerts')->where('type', 'dough_gap')->count())->toBe(2)
        ->and(DB::table('alerts')->orderByDesc('number')->value('detail'))->toContain('398 pâtons reçus, 390 pains cuits + 5 rebuts, écart -3')
        ->and(DB::table('production_batches')->value('status'))->toBe('baked');

    // Celui de SITE-01 n'en voit rien ; celui de SITE-02 les lit et les traite ; la direction aussi.
    circuitAs('responsable.production');
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->has('alerts', 0));
    $this->get('/home')->assertInertia(fn (Assert $p) => $p->where('openProductionAlerts', 0));
    $this->get("/production/batches/{$batch}")->assertNotFound();
    $this->post('/alerts/'.DB::table('alerts')->value('id').'/take')->assertForbidden();
    $this->post('/alerts/'.DB::table('alerts')->value('id').'/close', ['comment' => 'Vu'])->assertForbidden();
    circuitAs('responsable.production.site2');
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->has('alerts', 2)->where('can.manage', false)->where('alerts.0.can_handle', true)->where('alerts.0.can_open', true));
    $this->get('/home')->assertInertia(fn (Assert $p) => $p->where('openProductionAlerts', 2));
    [$first, $second] = DB::table('alerts')->orderBy('number')->pluck('id')->all();
    $this->post("/alerts/{$first}/take")->assertSessionHasNoErrors();
    $this->post("/alerts/{$first}/close", ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post("/alerts/{$first}/close", ['comment' => 'Deux pâtons tombés.'])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->where('id', $first)->first())->status->toBe('closed')
        ->handled_by->toBe((string) DB::table('users')->where('email', 'responsable.production.site2@paindore.demo')->value('id'));
    // Une alerte d'argent lui reste fermée.
    DB::table('alerts')->where('id', $second)->update(['type' => 'cash_gap']);
    $this->post("/alerts/{$second}/close", ['comment' => 'Vu'])->assertForbidden();
    DB::table('alerts')->where('id', $second)->update(['type' => 'dough_gap']);
    circuitAs('directeur');
    $this->post("/alerts/{$second}/take")->assertSessionHasNoErrors();
    circuitAs('gerant');
    $this->post("/alerts/{$second}/close", ['comment' => 'Vu'])->assertForbidden();
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->has('alerts', 0));
});

it('répartit les pains entre les sites ; chaque site confirme à l’aveugle, un écart ouvre une alerte', function () {
    $batch = circuitBaked(400);
    $send = fn (array $sites) => $this->post("/production/batches/{$batch}/dispatch", ['sites' => array_map(
        fn (string $code, int $n) => ['site_id' => circuitSite($code), 'lines' => [['id' => circuitLine($batch), 'quantity' => $n]]], array_keys($sites), $sites,
    )]);
    $this->get('/production/dispatch')->assertInertia(fn (Assert $p) => $p->where('batches.0.lines.0.remaining', 400)->has('sites', 3));
    $send(['SITE-02' => 300, 'SITE-03' => 101])->assertSessionHasErrors('action');   // plus que le lot
    $send(['SITE-04' => 10])->assertSessionHasErrors('action');                      // bureau sans stock
    expect(DB::table('production_dispatches')->count())->toBe(0);
    $send(['SITE-02' => 250, 'SITE-03' => 100])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('baked');         // 50 pains restent
    $send(['SITE-01' => 50])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('dispatched')->and(DB::table('stock_movements')->where('type', 'in')->where('product_id', circuitSku('PF-0001'))->count())->toBe(0);

    $receive = function (string $name, string $site, int $count) {
        circuitAs($name);
        $line = DB::table('production_dispatch_lines as l')->join('production_dispatches as d', 'd.id', '=', 'l.dispatch_id')->where('d.to_site_id', circuitSite($site))->first(['l.id', 'l.dispatch_id']);

        return $this->post("/production/dispatches/{$line->dispatch_id}/receive", ['lines' => [['id' => $line->id, 'quantity' => $count]]]);
    };
    circuitAs('agent.site3');
    $this->get('/production/arrivals')->assertInertia(fn (Assert $p) => $p->has('arrivals', 1)->missing('arrivals.0.lines.0.sent'));
    $receive('agent.site3', 'SITE-02', 250)->assertForbidden();
    $receive('directeur', 'SITE-03', 100)->assertForbidden();
    $receive('agent.site3', 'SITE-03', 97)->assertSessionHasNoErrors()->assertSessionHas('success', 'Réception enregistrée : les produits sont en stock.');
    $receive('agent.site3', 'SITE-03', 97)->assertSessionHasErrors('action');
    expect(Fixtures::level(circuitPlace('bakery_pastry', 'SITE-03'), circuitSku('PF-0001')))->toBe('97.000')
        ->and(DB::table('alerts')->sole())->type->toBe('dispatch_gap')->site_id->toBe(circuitSite('SITE-03'))->detail->toContain('100 envoyés, 97 reçus, écart -3');

    // Le gérant voit le lot de son site, sans la quantité envoyée.
    circuitAs('gerant');
    $this->get("/production/batches/{$batch}")->assertInertia(fn (Assert $p) => $p->has('batch.dispatches', 3)->missing('batch.dispatches.0.lines.0.sent'));
    $receive('gerant', 'SITE-02', 250)->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('dispatched');
    $receive('gerant.site1', 'SITE-01', 50)->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('closed');
});

it('laisse le pâtissier fabriquer, déclarer ses rebuts et répartir, sans enfourneur ni yaourts', function () {
    circuitStock(circuitPlace('workshop_pastry'), ['MP-0001' => '10']);
    circuitAs('patissiere.site2');
    $run = fn (array $product) => $this->post('/production/run', ['workshop_id' => circuitPlace('workshop_pastry'),
        'materials' => [['product_id' => circuitSku('MP-0001'), 'quantity' => '10', 'unit' => 'stock']], 'products' => [['product_id' => circuitSku('PF-0006')] + $product]]);
    $run(['good' => 95, 'scraps' => [['quantity' => 5, 'reason' => 'burnt']]])->assertSessionHasErrors('products.0.scraps.0.photo');
    $run(['good' => 95, 'scraps' => [['quantity' => 5, 'reason' => 'burnt', 'photo' => circuitPhoto()]]])->assertSessionHasNoErrors()->assertRedirect('/production/dispatch');
    expect(DB::table('production_batches')->sole())->status->toBe('baked')->shaped_total->toBe(100)->good_total->toBe(95)->scrap_total->toBe(5)
        ->and(DB::table('alerts')->sole()->type)->toBe('scrap_rate')->and(DB::table('production_scraps')->count())->toBe(1);
    $this->get('/production/dispatch')->assertInertia(fn (Assert $p) => $p->where('batches.0.lines.0.remaining', 95));

    // Les yaourts et glaces sont au producteur laitier, plus à la pâtissière.
    circuitAs('patissiere');
    $this->get('/production/run')->assertInertia(fn (Assert $p) => $p->has('form.workshops', 1)->where('form.workshops.0.line', 'pastry'));
});

it('fixe les objectifs par site et par produit, et compare le réel', function () {
    $today = now('Africa/Porto-Novo')->format('Y-m-d');
    $save = fn (string $site, string $day, string $sku, int $n) => $this->post('/production/targets', ['site_id' => circuitSite($site), 'date' => $day, 'targets' => [['product_id' => circuitSku($sku), 'quantity' => $n]]]);
    circuitBaked(400);

    circuitAs('gerant');
    $save('SITE-02', $today, 'PF-0001', 500)->assertForbidden();
    circuitAs('directeur');                                                          // tous les sites
    $save('SITE-02', $today, 'PF-0001', 500)->assertSessionHasNoErrors();
    $save('SITE-01', $today, 'PF-0001', 100)->assertSessionHasNoErrors();
    $save('SITE-03', $today, 'PF-0001', 100)->assertSessionHasErrors('action');      // ne produit pas
    $save('SITE-02', $today, 'PF-0011', 100)->assertSessionHasErrors('action');      // yaourts : pas d'atelier
    $save('SITE-02', '2020-01-01', 'PF-0001', 100)->assertSessionHasErrors('action');
    $this->get('/production/targets')->assertInertia(fn (Assert $p) => $p->has('sites', 2)
        ->where('sites.1.rows.0.target', 500)->where('sites.1.rows.0.actual', 400)->where('sites.1.rows.0.gap', -100));

    circuitAs('boulanger.site2');
    $this->get('/production/todo')->assertInertia(fn (Assert $p) => $p->has('sites', 1)->has('sites.0.rows', 1)->where('sites.0.rows.0.target', 500));
});

it('transmet les commandes à l’atelier du site choisi ; la caissière en saisit si le responsable est absent', function () {
    $tomorrow = now('Africa/Porto-Novo')->addDay()->format('Y-m-d');
    $order = fn (array $more = []) => $more + ['site_id' => circuitSite('SITE-02'), 'customer' => 'Hôtel du Lac', 'deliver_on' => $tomorrow,
        'lines' => [['product_id' => circuitSku('PF-0001'), 'quantity' => 100], ['product_id' => circuitSku('PF-0005'), 'quantity' => 30]]];

    circuitAs('gerant');
    $this->post('/production/orders', $order())->assertForbidden();
    circuitAs('directeur');
    $this->post('/production/orders', $order(['site_id' => circuitSite('SITE-03')]))->assertSessionHasErrors('action');
    circuitAs('responsable.production.site2');
    $this->post('/production/orders', $order())->assertSessionHasNoErrors();
    circuitAs('caissiere');
    $this->post('/production/orders', $order(['customer' => 'Mme Adjovi']))->assertSessionHasErrors('action');
    $this->post('/production/orders', $order(['customer' => 'Mme Adjovi', 'manager_absent' => true]))->assertSessionHasNoErrors();
    $this->get('/production/orders')->assertInertia(fn (Assert $p) => $p->has('orders', 1)->where('orders.0.customer', 'Mme Adjovi')->where('can.manage', false));
    $first = DB::table('production_orders')->where('customer', 'Hôtel du Lac')->value('id');
    $this->put("/production/orders/{$first}", $order())->assertForbidden();

    // Chaque atelier du site voit ses lignes seulement.
    $line = fn (string $sku) => DB::table('production_order_lines')->where('order_id', $first)->where('product_id', circuitSku($sku))->value('id');
    circuitAs('boulanger');
    $this->get('/production/todo')->assertInertia(fn (Assert $p) => $p->has('orders', 0));
    $this->post('/production/orders/lines/'.$line('PF-0001').'/ready')->assertForbidden();
    circuitAs('boulanger.site2');
    $this->get('/production/todo')->assertInertia(fn (Assert $p) => $p->has('orders', 2)->has('orders.0.lines', 1)->where('orders.0.lines.0.quantity', 100));
    $this->post('/production/orders/lines/'.$line('PF-0005').'/ready')->assertForbidden();
    $this->post('/production/orders/lines/'.$line('PF-0001').'/ready')->assertSessionHasNoErrors();
    expect(DB::table('production_orders')->where('id', $first)->value('status'))->toBe('open');
    circuitAs('patissiere.site2');
    $this->post('/production/orders/lines/'.$line('PF-0005').'/ready')->assertSessionHasNoErrors();
    expect(DB::table('production_orders')->where('id', $first)->value('status'))->toBe('ready');

    // Une quantité modifiée remet sa ligne à préparer, l'autre reste prête.
    circuitAs('responsable.production.site2');
    $this->put("/production/orders/{$first}", $order(['lines' => [['product_id' => circuitSku('PF-0001'), 'quantity' => 150], ['product_id' => circuitSku('PF-0005'), 'quantity' => 30]]]))->assertSessionHasNoErrors();
    expect(DB::table('production_orders')->where('id', $first)->value('status'))->toBe('open')
        ->and(DB::table('production_order_lines')->where('order_id', $first)->whereNotNull('ready_at')->count())->toBe(1);
    $this->post("/production/orders/{$first}/cancel", ['reason' => 'Client absent'])->assertSessionHasNoErrors();
    $this->put("/production/orders/{$first}", $order())->assertSessionHasErrors('action');
});

it('reprend les lots en cours et revient en arrière sans perte (migration)', function () {
    $batch = circuitBaked(400);
    $migration = require base_path('app/Modules/Production/Database/migrations/2026_12_17_700000_production_circuit.php');
    DB::table('production_batches')->where('id', $batch)->update(['status' => 'in_oven', 'good_total' => null, 'scrap_total' => null]);
    DB::table('production_batch_lines')->where('batch_id', $batch)->update(['good_quantity' => null]);
    $migration->down();
    DB::table('production_runs')->update(['dough_grams' => null, 'eps' => null, 'yield_per_bag' => null]);       // lancé depuis un bon, ancien circuit
    $migration->up();
    expect(DB::table('production_batches')->sole())->status->toBe('in_oven')->received_total->toBe(400)
        ->and(DB::table('production_batch_lines')->sole()->received_quantity)->toBe(400)
        ->and(DB::table('production_runs')->sole()->yield_per_bag)->toBe('410.96');
});
