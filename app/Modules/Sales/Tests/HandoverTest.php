<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

/** Caisse de la caissière : fond 10 000, ventes en espèces 1 500, Mobile Money 300. Rend l'identifiant de la session. */
function soldSession(): string
{
    shelve('PF-0001', '100');
    openRegister();
    sellCash('PF-0001', 10, 1500);
    saleAs('caissiere');
    postSale('PF-0001', 2, 300, ['method' => 'mobile_money', 'received' => null, 'operator' => 'moov', 'reference' => 'X1'])->assertSessionHasNoErrors();

    return (string) DB::table('cash_sessions')->value('id');
}

/** Clôturée par la caissière, 11 500 comptés : compte juste. */
function closedSession(): string
{
    $id = soldSession();
    test()->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 3]])->assertSessionHasNoErrors();

    return $id;
}

/** @return list<string> */
function rowKeys(mixed $row): array
{
    return array_keys(collect($row)->all());
}

/** SITE-02, où vendent la caissière et le boutiquier, et dont « gerant » est le gérant. */
function handoverSite(): string
{
    return (string) DB::table('sites')->where('code', 'SITE-02')->value('id');
}

/** Caisse de la caissière comptée juste (11 500), remise avec un fond de 10 000 : 1 500 remis. Rend l'identifiant de la remise. */
function handoverDeclared(): string
{
    $session = closedSession();
    test()->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();

    return (string) DB::table('cash_handovers')->where('session_id', $session)->value('id');
}

function closeOther(string $session, int $coins = 3, string $reason = 'Vendeuse partie'): TestResponse
{
    return test()->post("/shop/sessions/{$session}/close", ['counts' => ['10000' => 1, '500' => $coins], 'reason' => $reason]);
}

it('remet la recette au gérant, qui confirme sans connaître le montant remis', function () {
    $session = soldSession();
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 0])->assertSessionHasErrors('action');     // pas encore comptée
    $this->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 3]])->assertSessionHasNoErrors();
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->component('shop/handovers')->has('sessions', 1)
        ->where('sessions.0.counted_amount', 11500)->where('sessions.0.opening_amount', 10000));

    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 11501])->assertSessionHasErrors('action');
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 0])->assertSessionHasErrors('action');
    $handover = DB::table('cash_handovers')->sole();
    expect($handover)->number->toStartWith('RR-')->status->toBe('pending')->declared_amount->toBe(1500)->kept_amount->toBe(10000);
    // Historique : qui et quand, sans montant pour la caissière.
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('sessions', 0)->where('handovers.0.can_confirm', false)
        ->where('handovers.0', fn ($h) => array_intersect(rowKeys($h), ['declared_amount', 'kept_amount', 'received_amount', 'gap_amount']) === []));
    $this->post("/shop/handovers/{$handover->id}/confirm", ['received_amount' => 1500])->assertForbidden();

    saleAs('gerant.site1');
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('handovers', 0));
    $this->post("/shop/handovers/{$handover->id}/confirm", ['received_amount' => 1500])->assertForbidden();

    saleAs('gerant');
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('pendingHandovers', 1));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.can_confirm', true)
        ->where('handovers.0', fn ($h) => array_intersect(rowKeys($h), ['declared_amount', 'kept_amount', 'received_amount', 'gap_amount']) === []));
    $this->post("/shop/handovers/{$handover->id}/confirm", ['received_amount' => 1500])->assertSessionHasNoErrors();
    $this->post("/shop/handovers/{$handover->id}/confirm", ['received_amount' => 1400])->assertSessionHasErrors('action');
    expect(DB::table('cash_handovers')->sole())->status->toBe('confirmed')->received_by->toBe(saleUser('gerant'))->gap_amount->toBe(0)->needs_remittance->toBeTrue()
        ->and(DB::table('alerts')->count())->toBe(0);
});

it('ouvre une alerte à la direction sur un écart de remise, avec le même message pour le gérant, qui ne voit pas les montants', function () {
    $session = closedSession();
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();
    $handover = (string) DB::table('cash_handovers')->value('id');
    saleAs('gerant');
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 1000])->assertSessionHas('success', 'Montant reçu enregistré.');
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.remittance.status', 'to_remit')
        ->where('handovers.0', fn ($h) => array_intersect(rowKeys($h), ['declared_amount', 'kept_amount', 'received_amount', 'gap_amount']) === []));
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 0));

    expect(DB::table('alerts')->sole())->type->toBe('handover_gap')->detail->toContain('manquant de 500 F CFA');
    saleAs('directeur');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->where('alerts.0.type_label', 'Écart de remise des recettes'));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.gap_amount', -500)->where('handovers.0.declared_amount', 1500));
});

it('laisse le gérant du site clôturer une caisse oubliée, avec un motif, puis remettre à une autre personne', function () {
    $session = soldSession();
    foreach (['caissiere', 'boutiquier', 'gerant.site1'] as $name) {
        saleAs($name);
        closeOther($session)->assertForbidden();
    }
    saleAs('gerant');
    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->where('sessions.0.can_close', true)->where('can.close', true));
    closeOther($session, reason: ' ')->assertSessionHasErrors('reason');
    closeOther($session, 2)->assertSessionHasNoErrors();
    closeOther($session)->assertSessionHasErrors('action');
    expect(DB::table('cash_sessions')->sole())->status->toBe('closed')->closed_by->toBe(saleUser('gerant'))->close_reason->toBe('Vendeuse partie')
        ->cashier_id->toBe(saleUser('caissiere'))->gap_amount->toBe(-500)
        ->and(DB::table('alerts')->sole())->type->toBe('cash_gap')->detail->toContain('Vendeuse partie');

    // La caissière voit qui a clôturé et pourquoi, pas le comptage ; elle n'a rien à remettre et peut rouvrir.
    saleAs('caissiere');
    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->where('sessions.0.close_reason', 'Vendeuse partie')->missing('sessions.0.counted_amount'));
    $this->get("/shop/sessions/{$session}/report")->assertNotFound();
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 0])->assertForbidden();
    openRegister();

    // Le gérant a déjà l'argent : l'étape 1 est confirmée d'office, il le verse à la direction.
    saleAs('gerant');
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 0])->assertSessionHasNoErrors();
    expect(DB::table('cash_handovers')->sole())->status->toBe('confirmed')->received_by->toBe(saleUser('gerant'))->received_amount->toBe(11000)
        ->needs_remittance->toBeTrue();
    $handover = (string) DB::table('cash_handovers')->value('id');
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 11000])->assertSessionHasErrors('action');
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('to_remit.0.remit_amount', 11000));
    $this->post('/shop/remittances/sites/'.handoverSite())->assertSessionHasNoErrors();
    expect(DB::table('cash_remittances')->sole())->declared_amount->toBe(11000)->declared_by->toBe(saleUser('gerant'));
});

it('confirme d’office la remise quand la direction clôture elle-même', function () {
    $session = soldSession();
    saleAs('directeur');
    closeOther($session)->assertSessionHasNoErrors();
    expect(DB::table('cash_handovers')->sole())->status->toBe('confirmed')->received_amount->toBe(11500)->kept_amount->toBe(0)->received_by->toBe(saleUser('directeur'));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('sessions', 0));
});

it('imprime le rapport de clôture, avec l’écart pour la direction seulement', function () {
    $session = soldSession();
    $this->get("/shop/sessions/{$session}/report")->assertNotFound();
    $this->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 2]])->assertSessionHasNoErrors();

    $this->get("/shop/sessions/{$session}/report")->assertInertia(fn (Assert $page) => $page->component('shop/report')
        ->where('report.sales_amount', 1800)->where('report.cash_sales', 1500)->where('report.mobile_sales', 300)->where('report.operators.0.total', 300)
        ->where('report.counted', fn ($c) => collect($c)->toArray() === [['denomination' => 10000, 'count' => 1], ['denomination' => 500, 'count' => 2]])
        ->where('report.counted_amount', 11000)->missing('report.gap_amount')->missing('report.expected_amount'));
    foreach (['gerant', 'boutiquier'] as $name) {
        saleAs($name);
        $this->get("/shop/sessions/{$session}/report")->assertNotFound();
    }
    saleAs('directeur');
    $this->get("/shop/sessions/{$session}/report")->assertInertia(fn (Assert $page) => $page->where('report.expected_amount', 11500)->where('report.gap_amount', -500));
});

it('n’ouvre pas d’alerte dans la tolérance, réglée par la direction pour tous ou par site', function (?string $site, int $coins, int $alerts) {
    soldSession();
    saleAs('gerant');
    $this->post('/production/thresholds', ['max_cash_gap' => '500'])->assertForbidden();
    saleAs('directeur');
    $this->post('/production/thresholds', ['max_cash_gap' => '10.5'])->assertSessionHasErrors('max_cash_gap');
    $this->post('/production/thresholds', [
        'site_id' => $site === null ? null : DB::table('sites')->where('code', $site)->value('id'), 'max_cash_gap' => '500',
    ])->assertSessionHasNoErrors();

    saleAs('caissiere');
    $this->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => $coins]])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->count())->toBe($alerts);
})->with([
    'tous les sites, 500 de manquant' => [null, 2, 0],
    'tous les sites, 1 000 de manquant' => [null, 1, 1],
    'ce site, 500 d’excédent' => ['SITE-02', 4, 0],
    'un autre site' => ['SITE-01', 2, 1],
]);

it('refuse l’étape 1 à la direction quand le site a un gérant actif, et la lui laisse sinon', function () {
    $handover = handoverDeclared();
    saleAs('directeur');
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('pendingHandovers', 0));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.can_confirm', false)->where('handovers.0.declared_amount', 1500));
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 1500])->assertForbidden();
    expect(DB::table('cash_handovers')->sole())->status->toBe('pending');

    // Plus de gérant actif sur SITE-02 : la direction reçoit elle-même, sans versement à suivre.
    DB::table('users')->where('id', saleUser('gerant'))->update(['is_active' => false]);
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('pendingHandovers', 1));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.can_confirm', true));
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 1500])->assertSessionHasNoErrors();
    expect(DB::table('cash_handovers')->sole())->status->toBe('confirmed')->received_by->toBe(saleUser('directeur'))->needs_remittance->toBeFalse();
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('handovers.0.remittance.status', 'direct'));
});

it('fait verser au gérant ses remises reçues, que la direction confirme à l’aveugle', function () {
    $handover = handoverDeclared();
    saleAs('gerant');
    $this->post('/shop/remittances/sites/'.handoverSite())->assertSessionHasErrors('action');     // rien de reçu
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 1400])->assertSessionHasNoErrors();
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('pendingHandovers', 1));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('to_remit', 1)->where('to_remit.0.remit_amount', 1400)
        ->where('to_remit.0.handovers.0.number', fn ($n) => str_starts_with((string) $n, 'RR-')));
    $this->post('/shop/remittances/sites/'.handoverSite())->assertSessionHasNoErrors();
    $this->post('/shop/remittances/sites/'.handoverSite())->assertSessionHasErrors('action');
    $remittance = DB::table('cash_remittances')->sole();
    expect($remittance)->number->toStartWith('VR-')->status->toBe('pending')->declared_amount->toBe(1400)
        ->and(DB::table('cash_handovers')->sole()->remittance_id)->toBe($remittance->id);
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('to_remit', 0)->where('remittances.0.can_confirm', false)
        ->where('remittances.0', fn ($r) => array_intersect(rowKeys($r), ['declared_amount', 'received_amount', 'gap_amount']) === [])
        ->where('handovers.0.remittance.status', 'pending'));
    $this->post("/shop/remittances/{$remittance->id}/confirm", ['received_amount' => 1400])->assertForbidden();

    saleAs('directeur');
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('pendingHandovers', 1));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('remittances.0.can_confirm', true)->where('remittances.0.declared_amount', 1400));
    $this->post("/shop/remittances/{$remittance->id}/confirm", ['received_amount' => 1300])->assertSessionHas('success', 'Montant reçu enregistré.');
    $this->post("/shop/remittances/{$remittance->id}/confirm", ['received_amount' => 1300])->assertSessionHasErrors('action');
    expect(DB::table('cash_remittances')->sole())->status->toBe('confirmed')->received_by->toBe(saleUser('directeur'))->gap_amount->toBe(-100)
        ->and(DB::table('alerts')->orderBy('type')->pluck('type')->all())->toBe(['handover_gap', 'remittance_gap']);
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('remittances.0.gap_amount', -100)
        ->where('handovers.0.remittance.status', 'confirmed')->where('handovers.0.remittance.received_by', 'Directeur Général (démo)')
        ->where('handovers.0.gap_amount', -100));
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->where('alerts.0.type_label', 'Écart de versement à la direction')
        ->where('alerts.0.subject_type', 'cash_remittance'));
});

it('ne montre au gérant ni les écarts ni les alertes d’écart, aux deux étapes', function () {
    $handover = handoverDeclared();
    saleAs('gerant');
    $this->post("/shop/handovers/{$handover}/confirm", ['received_amount' => 1000])->assertSessionHas('success', 'Montant reçu enregistré.');
    $this->post('/shop/remittances/sites/'.handoverSite())->assertSessionHasNoErrors();
    saleAs('directeur');
    $this->post('/shop/remittances/'.DB::table('cash_remittances')->value('id').'/confirm', ['received_amount' => 800])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->count())->toBe(2);

    saleAs('gerant');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page
        ->where('handovers.0', fn ($h) => array_intersect(rowKeys($h), ['declared_amount', 'kept_amount', 'received_amount', 'gap_amount']) === [])
        ->where('remittances.0', fn ($r) => array_intersect(rowKeys($r), ['declared_amount', 'received_amount', 'gap_amount']) === []));
});
