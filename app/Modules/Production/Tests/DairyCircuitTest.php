<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Application\Actions\AssignRole;
use App\Modules\Identity\Application\Actions\DeactivateUser;
use App\Modules\Identity\Application\Actions\ReactivateUser;
use App\Modules\Identity\Application\Actions\SaveSite;
use App\Modules\Identity\Application\Data\SiteData;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

/** Circuit des produits laitiers (retours cliente du 15/12, bloc 4) : un producteur pour tous les sites, atelier de SITE-01. */
uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

function dairyAs(string $name): string
{
    $id = (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
    test()->actingAs(User::query()->findOrFail($id));

    return $id;
}

function dairySku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

function dairySite(string $code): string
{
    return (string) DB::table('sites')->where('code', $code)->value('id');
}

function dairyPlace(string $type, string $site = 'SITE-01'): string
{
    return (string) DB::table('warehouses')->where('type', $type)->where('site_id', dairySite($site))->value('id');
}

/** @param array<string, int> $products */
function dairyAsk(string $manager, string $site, array $products): TestResponse
{
    dairyAs($manager);

    return test()->post('/production/dairy-requests', ['site_id' => dairySite($site), 'lines' => array_map(
        fn (string $sku, int $n) => ['product_id' => dairySku($sku), 'quantity' => $n], array_keys($products), $products,
    )]);
}

/** @param array<string, int> $products */
function dairyApproved(string $manager, string $site, array $products): string
{
    dairyAsk($manager, $site, $products)->assertSessionHasNoErrors();
    $id = (string) DB::table('dairy_requests')->orderByDesc('number')->value('id');
    dairyAs('directeur');
    test()->post("/production/dairy-requests/{$id}/approve")->assertSessionHasNoErrors();

    return $id;
}

function dairyRun(string $sku, int $good, array $more = [], string $milk = '1.5'): TestResponse
{
    dairyAs('laitier');

    return test()->post('/production/run', [
        'workshop_id' => dairyPlace('workshop_dairy'), 'materials' => [['product_id' => dairySku('MP-0005'), 'quantity' => $milk, 'unit' => 'stock']],
        'products' => [['product_id' => dairySku($sku), 'good' => $good] + $more],
    ]);
}

/** @param array<string, int> $sites */
function dairySend(array $sites): TestResponse
{
    dairyAs('laitier');
    $line = DB::table('production_batch_lines as l')->join('production_batches as b', 'b.id', '=', 'l.batch_id')->orderByDesc('b.number')->first(['l.id', 'l.batch_id']);

    return test()->post("/production/batches/{$line->batch_id}/dispatch", ['sites' => array_map(
        fn (string $code, int $n) => ['site_id' => dairySite($code), 'lines' => [['id' => $line->id, 'quantity' => $n]]], array_keys($sites), $sites,
    )]);
}

function dairyMilk(string $quantity = '20'): void
{
    app(RecordStockMovement::class)->handle(dairyAs('directeur'), [new MovementLine(dairyPlace('workshop_dairy'), dairySku('MP-0005'), MovementType::In, $quantity)]);
}

it('mène une demande du gérant à sa réception, sur un site qui ne fabrique pas de produits laitiers', function () {
    dairyMilk();
    $request = dairyApproved('gerant', 'SITE-02', ['PF-0011' => 80]);
    expect(DB::table('dairy_requests')->sole())->number->toStartWith('DL-')->status->toBe('approved');

    // Le producteur, rattaché à SITE-01, voit la demande de SITE-02.
    dairyAs('laitier');
    $this->get('/home')->assertInertia(fn (Assert $p) => $p->where('dairyToProduce', 1));
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->has('requests', 1)->where('toProduce.0.quantity', 80)
        ->where('can', ['create' => false, 'decide' => false, 'produce' => true]));
    dairyRun('PF-0011', 100)->assertSessionHasNoErrors()->assertRedirect('/production/dispatch');
    $this->get('/production/dispatch')->assertInertia(fn (Assert $p) => $p->where('batches.0.lines.0.remaining', 100)
        ->where('requested', [dairySite('SITE-02') => [dairySku('PF-0011') => 80]]));

    dairySend(['SITE-02' => 50])->assertSessionHasNoErrors();
    expect(DB::table('dairy_requests')->value('status'))->toBe('approved')->and(DB::table('dairy_request_lines')->value('delivered_quantity'))->toBe(50);
    dairySend(['SITE-02' => 30])->assertSessionHasNoErrors();
    expect(DB::table('dairy_requests')->value('status'))->toBe('done');
    $this->post("/production/dairy-requests/{$request}/close", ['reason' => 'Plus de lait'])->assertSessionHasErrors('action');

    // Réception à l'aveugle : 48 comptés sur le premier envoi, 30 sur le second.
    dairyAs('gerant');
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->where('requests.0.status', 'done')->missing('requests.0.lines.0.delivered'));
    foreach (DB::table('production_dispatch_lines')->orderByDesc('sent_quantity')->get() as $line) {
        $this->post("/production/dispatches/{$line->dispatch_id}/receive", ['lines' => [['id' => $line->id, 'quantity' => $line->sent_quantity === 50 ? 48 : 30]]])
            ->assertSessionHas('success', 'Réception enregistrée : les produits sont en stock.');
    }
    $batch = DB::table('production_batches')->sole();
    expect(Fixtures::level(dairyPlace('dairy', 'SITE-02'), dairySku('PF-0011')))->toBe('78.000')
        ->and(DB::table('stock_lots')->where('warehouse_id', dairyPlace('dairy', 'SITE-02'))->sole())->lot_number->toBe($batch->number)->expires_on->toBe($batch->expires_on)
        ->and(DB::table('alerts')->sole())->type->toBe('dispatch_gap')->site_id->toBe(dairySite('SITE-02'))->detail->toContain('50 envoyés, 48 reçus, écart -2');

    // L'écart va au responsable de production du site qui reçoit et à la direction, à personne d'autre.
    foreach (['responsable.production.site2' => 1, 'responsable.production' => 0, 'directeur' => 1, 'gerant' => 0] as $name => $count) {
        dairyAs($name);
        $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->has('alerts', $count));
    }
    // Il traite l'alerte, mais la fiche du lot reste au site qui fabrique.
    $alert = DB::table('alerts')->value('id');
    dairyAs('responsable.production');
    $this->post("/alerts/{$alert}/take")->assertForbidden();
    dairyAs('responsable.production.site2');
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->where('alerts.0.can_handle', true)->where('alerts.0.can_open', false));
    $this->get("/production/batches/{$batch->id}")->assertNotFound();
    $this->post("/alerts/{$alert}/close", ['comment' => 'Pots cassés.'])->assertSessionHasNoErrors();
    dairyAs('laitier');
    $this->get('/alerts')->assertForbidden();
});

it('laisse la direction seule décider ; un refus porte un motif et n’arrive pas au producteur', function () {
    dairyAsk('gerant', 'SITE-02', ['PF-0011' => 80])->assertSessionHasNoErrors();
    $url = '/production/dairy-requests/'.DB::table('dairy_requests')->value('id');
    foreach (['gerant', 'laitier', 'responsable.production', 'responsable.production.site2'] as $name) {
        dairyAs($name);
        $this->post("{$url}/approve")->assertForbidden();
        $this->post("{$url}/refuse", ['reason' => 'Non'])->assertForbidden();
    }
    dairyAs('gerant.site1');                                                         // gérant d'un autre site
    $this->post("{$url}/cancel", ['reason' => 'Erreur'])->assertForbidden();
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->has('requests', 0));

    dairyAs('directeur');
    $this->get('/overview')->assertInertia(fn (Assert $p) => $p->where('dairyRequests', 1));
    $this->post("{$url}/refuse", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$url}/refuse", ['reason' => 'Stock suffisant'])->assertSessionHasNoErrors();
    $this->post("{$url}/approve")->assertSessionHasErrors('action');
    dairyAs('gerant');
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->where('requests.0.status', 'refused')->where('requests.0.reason', 'Stock suffisant'));
    dairyAs('laitier');
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->has('requests', 0)->where('toProduce', []));
});

it('limite la demande aux produits laitiers et au site du gérant, qui peut l’annuler avant la décision', function () {
    dairyAsk('gerant', 'SITE-02', ['PF-0001' => 10])->assertSessionHasErrors('action');
    dairyAsk('gerant', 'SITE-02', ['PF-0011' => 0])->assertSessionHasErrors('lines.0.quantity');
    dairyAsk('gerant', 'SITE-01', ['PF-0011' => 10])->assertForbidden();
    foreach (['directeur', 'laitier', 'agent.site2', 'patissiere'] as $name) {
        dairyAsk($name, 'SITE-02', ['PF-0011' => 10])->assertForbidden();
    }
    expect(DB::table('dairy_requests')->count())->toBe(0);

    dairyAsk('gerant', 'SITE-02', ['PF-0011' => 10, 'PF-0014' => 5])->assertSessionHasNoErrors();
    $this->post('/production/dairy-requests/'.DB::table('dairy_requests')->value('id').'/cancel', ['reason' => 'Erreur de saisie'])->assertSessionHasNoErrors();
    expect(DB::table('dairy_requests')->value('status'))->toBe('cancelled');
});

it('sert la demande la plus ancienne d’abord, et laisse le producteur terminer ce qu’il ne livrera pas', function () {
    dairyMilk();
    $first = dairyApproved('gerant', 'SITE-02', ['PF-0011' => 30]);
    $second = dairyApproved('gerant', 'SITE-02', ['PF-0011' => 40, 'PF-0014' => 5]);
    dairyRun('PF-0011', 100)->assertSessionHasNoErrors();
    dairySend(['SITE-02' => 50, 'SITE-03' => 10])->assertSessionHasNoErrors();       // SITE-03 n'a rien demandé : accepté
    $state = fn (string $id) => [DB::table('dairy_requests')->where('id', $id)->value('status'), DB::table('dairy_request_lines')->where('request_id', $id)->orderBy('position')->pluck('delivered_quantity')->all()];
    expect($state($first))->toBe(['done', [30]])->and($state($second))->toBe(['approved', [20, 0]]);

    $this->post("/production/dairy-requests/{$second}/close", ['reason' => 'Turbine à glace en panne'])->assertSessionHasNoErrors();
    expect($state($second))->toBe(['done', [20, 0]]);
    // Le motif dirait au gérant ce qui a été envoyé : il ne le reçoit pas.
    dairyAs('gerant');
    $this->get('/production/dairy-requests')->assertInertia(fn (Assert $p) => $p->where('requests.0.status', 'done')->where('requests.0.reason', null));
});

it('ne compare pas la production laitière à une recette, et laisse avancer la date limite, pas la repousser', function () {
    dairyMilk();
    $day = fn (int $days) => now('Africa/Porto-Novo')->addDays($days)->format('Y-m-d');
    dairyRun('PF-0011', 60, milk: '6')->assertSessionHasNoErrors();                  // quatre fois la recette, rendement libre
    expect(DB::table('alerts')->count())->toBe(0)->and(DB::table('production_batches')->value('expires_on'))->toBe($day(21))
        ->and(DB::table('production_run_inputs')->sole()->expected_quantity)->toBeNull();

    dairyRun('PF-0011', 60, ['expires_on' => $day(10)])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->orderByDesc('number')->value('expires_on'))->toBe($day(10));
    dairyRun('PF-0011', 60, ['expires_on' => $day(22)])->assertSessionHasErrors('action');
    dairyRun('PF-0011', 60, ['expires_on' => $day(-1)])->assertSessionHasErrors('action');
    dairyRun('PF-0005', 60)->assertSessionHasErrors('action');                       // croissants : au pâtissier
    expect(DB::table('production_batches')->count())->toBe(2);
});

it('n’admet qu’un producteur laitier actif, rattaché à un site qui fabrique des produits laitiers', function () {
    Fixtures::central();
    $director = dairyAs('directeur');
    $current = (string) DB::table('users')->where('email', 'laitier@paindore.demo')->value('id');
    $other = Fixtures::user('driver', dairySite('SITE-01'));
    $assign = fn (string $user, string $site) => fn () => app(AssignRole::class)->handle($director, $user, dairySite($site), 'dairy_producer');

    expect($assign($other, 'SITE-01'))->toThrow(BusinessRuleViolation::class, 'déjà un producteur laitier')
        ->and(fn () => app(SaveSite::class)->update($director, dairySite('SITE-01'), new SiteData('Unité', 'production', producesBakery: true, producesPastry: true)))
        ->toThrow(BusinessRuleViolation::class, 'est cochée');

    app(DeactivateUser::class)->handle($director, $current);
    expect($assign($other, 'SITE-02'))->toThrow(BusinessRuleViolation::class, 'est cochée');
    $assign($other, 'SITE-01')();
    expect(fn () => app(ReactivateUser::class)->handle($director, $current))->toThrow(BusinessRuleViolation::class, 'déjà un producteur laitier')
        ->and(DB::table('users')->where('id', $current)->value('is_active'))->toBeFalse();
});
