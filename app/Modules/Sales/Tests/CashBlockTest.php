<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

/* Comptage différent de l'attendu : caisse bloquée jusqu'au passage du contrôleur du site (18/12/2026). */

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

/** Caisse de la caissière : 11 500 attendus, 11 000 saisis. Rend l'identifiant de la session. */
function cashBlockMade(bool $explained = true): string
{
    shelve('PF-0001', '100');
    openRegister();
    sellCash('PF-0001', 10, 1500);
    saleAs('caissiere');
    test()->post('/shop/register/close', ['counts' => ['10000' => 1, '500' => 2], 'kept_amount' => 10000])
        ->assertSessionHasNoErrors()->assertSessionMissing('success')->assertRedirect('/shop/register');
    $id = (string) DB::table('cash_sessions')->value('id');
    if ($explained) {
        cashBlockExplain($id)->assertSessionHasNoErrors();
    }

    return $id;
}

function cashBlockExplain(string $session, string $kind = 'counting', string $text = 'Une pièce de 500 oubliée'): TestResponse
{
    return test()->post("/shop/sessions/{$session}/explanation", ['kind' => $kind, 'explanation' => $text]);
}

/** @param array<string, mixed> $override */
function cashBlockRelease(string $session, array $override = []): TestResponse
{
    return test()->post("/shop/sessions/{$session}/release", $override + ['cause' => 'Pièce sous le tiroir', 'resolution' => 'Recompté à deux', 'final_amount' => 11500]);
}

it('bloque la caisse dès 1 FCFA d’écart, sans remettre la recette, et demande l’explication', function () {
    openRegister(amount: 10001);
    saleAs('caissiere');
    $this->post('/shop/register/close', ['counts' => ['10000' => 1], 'kept_amount' => 20000])->assertSessionHasNoErrors()->assertRedirect('/shop/register');
    $session = DB::table('cash_sessions')->sole();
    expect($session)->status->toBe('blocked')->gap_amount->toBe(-1)
        ->and(DB::table('cash_handovers')->count())->toBe(0)
        ->and(DB::table('alerts')->sole())->type->toBe('cash_gap')->detail->toContain('Manquant de 1 F CFA')->toContain('Caisse bloquée');

    // Ni attendu ni écart pour la vendeuse.
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->where('session', null)->has('sites', 0)->has('reasons', 3)
        ->where('blocked.0.mine', true)->where('blocked.0.to_explain', true)->where('blocked.0.counted_amount', 10000)
        ->missing('blocked.0.expected_amount')->missing('blocked.0.gap_amount'));
    cashBlockExplain($session->id, text: ' ')->assertSessionHasErrors('explanation');
    cashBlockExplain($session->id, 'vol')->assertSessionHasErrors('kind');
    saleAs('boutiquier');
    cashBlockExplain($session->id)->assertForbidden();
    saleAs('caissiere');
    cashBlockExplain($session->id, 'typing', 'Mal saisi')->assertSessionHasNoErrors();
    cashBlockExplain($session->id, 'other', 'Autre version')->assertSessionHasErrors('action');
    expect(DB::table('cash_blocks')->sole())->explanation_kind->toBe('typing')->explanation->toBe('Mal saisi');
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->where('blocked.0.to_explain', false));
});

it('refuse ouverture, vente, annulation, remise et nouvelle clôture sur une caisse bloquée', function () {
    $session = cashBlockMade();
    $sale = (string) DB::table('sales')->value('id');

    foreach (['caissiere', 'boutiquier'] as $name) {
        saleAs($name);
        $this->post('/shop/register/open', ['site_id' => saleSite(), 'opening_amount' => 10000])->assertSessionHasErrors('action');
        $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->has('sites', 0)->has('blocked', 1)->where('blocked.0.mine', $name === 'caissiere'));
    }
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->missing('blocked.0.counted_amount'));
    expect(fn () => sellCash('PF-0001', 1, 150))->toThrow(BusinessRuleViolation::class, 'Caisse bloquée')
        ->and(fn () => app(CancelSale::class)->handle(saleUser('gerant'), $sale, 'Erreur'))->toThrow(BusinessRuleViolation::class, 'Caisse bloquée');
    saleAs('caissiere');
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 0])->assertSessionHasErrors('action');
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->has('sessions', 0));
    $this->get("/shop/sessions/{$session}/report")->assertNotFound();
    saleAs('gerant');
    $this->post("/shop/sessions/{$session}/close", ['counts' => ['10000' => 1], 'reason' => 'Essai'])->assertSessionHasErrors('action');
    $this->get("/shop/sales/{$sale}")->assertInertia(fn (Assert $page) => $page->where('sale.cancel_block', 'Caisse bloquée : annulation impossible.'));

    // Les autres sites continuent.
    app(OpenCashSession::class)->handle(saleUser('caissiere.site3'), saleSite('SITE-03'), 0);
    expect(DB::table('cash_sessions')->where('status', 'open')->count())->toBe(1);
});

it('réserve le déblocage au contrôleur, à la direction et au gérant du site, après l’explication, avec un rapport et le montant final', function () {
    $session = cashBlockMade(explained: false);
    foreach (['caissiere', 'controleur.site1', 'gerant.site1'] as $name) {
        saleAs($name);
        cashBlockRelease($session)->assertForbidden();
    }
    // Direction et gérant du site ont le droit (24/12/2026) : seule l'explication manque.
    foreach (['directeur', 'gerant'] as $name) {
        saleAs($name);
        cashBlockRelease($session)->assertSessionHasErrors('action');
    }
    saleAs('controleur.site2');
    $this->get('/shop/blocks')->assertInertia(fn (Assert $page) => $page->where('blocks.0.can_release', false)->where('blocks.0.explanation', null));
    cashBlockRelease($session)->assertSessionHasErrors('action');
    saleAs('caissiere');
    cashBlockExplain($session)->assertSessionHasNoErrors();

    saleAs('controleur.site2');
    cashBlockRelease($session, ['cause' => ' ', 'resolution' => '', 'final_amount' => null])->assertSessionHasErrors(['cause', 'resolution', 'final_amount']);
    cashBlockRelease($session, ['final_amount' => -1])->assertSessionHasErrors('final_amount');
    expect(DB::table('cash_sessions')->value('status'))->toBe('blocked');
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('blockedRegisters', 1)->where('openCashAlerts', 1));
    cashBlockRelease($session)->assertSessionHasNoErrors();
    cashBlockRelease($session)->assertSessionHasErrors('action');
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('blockedRegisters', 0));
});

it('débloque sans explication si le compte de la personne qui a compté est désactivé', function () {
    $session = cashBlockMade(explained: false);
    DB::table('users')->where('id', saleUser('caissiere'))->update(['is_active' => false]);
    saleAs('controleur.site2');
    cashBlockRelease($session)->assertSessionHasNoErrors();
    expect(DB::table('cash_sessions')->value('status'))->toBe('closed');
});

it('calcule la recette sur le montant final, garde le montant saisi et libère la caisse', function (int $final, int $gap) {
    $session = cashBlockMade();
    saleAs('controleur.site2');
    cashBlockRelease($session, ['final_amount' => $final])->assertSessionHasNoErrors();
    expect(DB::table('cash_sessions')->sole())->status->toBe('closed')->counted_amount->toBe($final)->expected_amount->toBe(11500)->gap_amount->toBe($gap)
        ->closed_by->toBe(saleUser('caissiere'))
        ->and(DB::table('cash_blocks')->sole())->counted_amount->toBe(11000)->gap_amount->toBe(-500)->final_amount->toBe($final)->released_by->toBe(saleUser('controleur.site2'))
        ->and(DB::table('audit_logs')->whereIn('action', ['sales.session.blocked', 'sales.block.explained', 'sales.block.released'])->count())->toBe(3)
        ->and(DB::table('alerts')->count())->toBe(1);

    saleAs('caissiere');
    $this->get('/shop/sessions')->assertInertia(fn (Assert $page) => $page->where('sessions.0.counted_amount', $final)->where('sessions.0.entered_amount', 11000)->missing('sessions.0.gap_amount'));
    $this->get("/shop/sessions/{$session}/report")->assertInertia(fn (Assert $page) => $page->where('report.counted_amount', $final)->where('report.entered_amount', 11000)->has('report.counted', 0));
    $this->get('/shop/handovers')->assertInertia(fn (Assert $page) => $page->where('sessions.0.counted_amount', $final));
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();
    expect(DB::table('cash_handovers')->value('declared_amount'))->toBe($final - 10000);

    // Nouvelle ouverture normale : le fond est compté et comparé au fond laissé.
    saleAs('boutiquier');
    $this->get('/shop/register')->assertInertia(fn (Assert $page) => $page->has('sites', 1)->has('blocked', 0));
    $this->post('/shop/register/open', ['site_id' => saleSite(), 'opening_amount' => 10000])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->where('type', 'opening_gap')->count())->toBe(0);
})->with(['compte juste' => [11500, 0], 'vrai manquant' => [11200, -300]]);

it('montre tout à la direction, au contrôleur et au gérant du site, et rien aux autres', function () {
    $session = cashBlockMade();
    saleAs('controleur.site2');
    cashBlockRelease($session)->assertSessionHasNoErrors();

    foreach (['controleur.site2', 'directeur', 'gerant'] as $name) {
        saleAs($name);
        $this->get('/shop/blocks')->assertInertia(fn (Assert $page) => $page->component('shop/blocks')->has('blocks', 1)->where('can.release', true)
            ->where('blocks.0.expected_amount', 11500)->where('blocks.0.counted_amount', 11000)->where('blocks.0.gap_amount', -500)
            ->where('blocks.0.explanation.kind', 'Erreur de comptage')->where('blocks.0.explanation.text', 'Une pièce de 500 oubliée')
            ->where('blocks.0.report.cause', 'Pièce sous le tiroir')->where('blocks.0.report.resolution', 'Recompté à deux')->where('blocks.0.report.final_amount', 11500)
            ->where('blocks.0.report.by', 'Contrôleur Boutique A (démo)')->where('blocks.0.counted_by', 'Caissière Boutique A (démo)')->where('blocks.0.can_release', false));
    }
    saleAs('controleur.site1');
    $this->get('/shop/blocks')->assertInertia(fn (Assert $page) => $page->has('blocks', 0));
    foreach (['caissiere', 'boutiquier', 'agent.site2'] as $name) {
        saleAs($name);
        $this->get('/shop/blocks')->assertForbidden();
    }
});

it('donne au contrôleur les écarts de clôture, de fond et de remise de son site, en lecture', function () {
    $session = cashBlockMade();
    saleAs('controleur.site2');
    cashBlockRelease($session)->assertSessionHasNoErrors();
    saleAs('caissiere');
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();
    openRegister('boutiquier', 9000);
    saleAs('gerant');
    $this->post('/shop/handovers/'.DB::table('cash_handovers')->value('id').'/confirm', ['received_amount' => 1000])->assertSessionHasNoErrors();

    saleAs('controleur.site2');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 3)->where('can.manage', false)->where('can.cash', true)
        ->where('alerts', fn ($alerts) => collect($alerts)->pluck('type')->sort()->values()->all() === ['cash_gap', 'handover_gap', 'opening_gap']
            && collect($alerts)->every(fn ($a) => $a['can_handle'] === false)));
    $this->post('/alerts/'.DB::table('alerts')->value('id').'/take')->assertForbidden();
    foreach (['/shop/register', '/shop/sales', '/shop/sessions', '/shop/handovers', '/stocks', '/overview'] as $url) {
        $this->get($url)->assertForbidden();
    }
    saleAs('controleur.site1');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
});

it('rend aux caisses bloquées leur état d’avant si la migration est annulée, et la rejoue', function () {
    cashBlockMade();
    $migration = require base_path('app/Modules/Sales/Database/migrations/2026_12_18_620000_cash_blocks.php');
    $migration->down();
    expect(DB::table('cash_sessions')->sole())->status->toBe('closed')->gap_amount->toBe(-500);
    $migration->up();
    expect(DB::table('cash_blocks')->count())->toBe(0);
});
