<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

/* Fond trouvé à l'ouverture contre fond laissé à la clôture précédente de la caisse du site (16/12/2026). */

beforeEach(function () {
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 07:00', 'UTC'));
});

/** La caissière ouvre avec 10 000 à 8 h, clôture à 14 h 05 (heure de Porto-Novo) et laisse le fond donné. */
function openingFundLeft(int $kept = 10000): void
{
    openRegister();
    test()->travelTo(CarbonImmutable::parse('2026-12-16 13:05', 'UTC'));
    saleAs('caissiere');
    test()->post('/shop/register/close', ['counts' => ['10000' => 1], 'kept_amount' => $kept])->assertSessionHasNoErrors();
    test()->travelTo(CarbonImmutable::parse('2026-12-16 13:30', 'UTC'));
}

/** Ouverture à 14 h 30 par le boutiquier, depuis l'écran. */
function openingFundFound(int $amount): void
{
    saleAs('boutiquier');
    test()->post('/shop/register/open', ['site_id' => saleSite(), 'opening_amount' => $amount])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message) => ! str_contains(mb_strtolower($message), 'écart'));
}

/** @return list<string> */
function openingFundAlerts(): array
{
    return DB::table('alerts')->where('type', 'opening_gap')->orderBy('number')->pluck('detail')->all();
}

it('alerte le gérant du site et la direction quand le fond trouvé diffère du fond laissé', function () {
    openingFundLeft();
    openingFundFound(9500);

    $alert = DB::table('alerts')->sole();
    expect($alert)->type->toBe('opening_gap')->severity->toBe('high')
        ->subject_number->toBe(DB::table('cash_sessions')->where('cashier_id', saleUser('boutiquier'))->value('number'))
        ->and(str_replace(["\u{202F}", "\u{A0}"], ' ', $alert->detail))->toContain(
            'Manquant de 500 F CFA', '10 000 F CFA', '9 500 F CFA', 'Caissière Boutique A (démo)', 'Boutiquier Boutique A (démo)',
            '16/12/2026 à 14:05', '16/12/2026 à 14:30',
        );

    saleAs('gerant');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 1)->where('can.manage', false)
        ->where('alerts.0.type_label', 'Écart de fond à l’ouverture')->where('alerts.0.detail', $alert->detail));
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('openOpeningGaps', 1));
    $this->post("/alerts/{$alert->id}/take")->assertForbidden();
    saleAs('directeur');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 1)->where('can.manage', true));

    // Ni le gérant d'un autre site, ni les vendeuses.
    saleAs('gerant.site1');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 0));
    $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('openOpeningGaps', 0));
    foreach (['caissiere', 'boutiquier'] as $seller) {
        saleAs($seller);
        $this->get('/alerts')->assertForbidden();
        $this->get('/home')->assertInertia(fn (Assert $page) => $page->where('openOpeningGaps', 0));
    }
});

it('signale aussi un excédent', function () {
    openingFundLeft(9000);
    openingFundFound(10000);

    expect(openingFundAlerts())->toHaveCount(1)->and(openingFundAlerts()[0])->toContain('Excédent');
});

it('n’alerte pas si le fond est le bon, ni à la toute première ouverture', function () {
    openingFundLeft();
    openingFundFound(10000);

    expect(openingFundAlerts())->toBe([]);
});

it('ne compare ni à un autre site, ni à un fond déjà repris par une autre vendeuse', function () {
    openingFundLeft();
    app(App\Modules\Sales\Application\Actions\OpenCashSession::class)->handle(saleUser('caissiere.site3'), saleSite('SITE-03'), 300);
    openingFundFound(10000);
    $this->travel(5)->minutes();
    saleAs('boutiquier');
    $this->post('/shop/register/close', ['counts' => ['10000' => 1]])->assertSessionHasNoErrors();
    $this->travel(5)->minutes();
    openRegister('caissiere', 2500);      // la dernière clôture est celle du boutiquier, dont le fond n'est pas encore déclaré

    expect(openingFundAlerts())->toBe([]);
});

it('contrôle une caisse oubliée quand son fond est déclaré après l’ouverture suivante', function () {
    openRegister();
    $session = (string) DB::table('cash_sessions')->value('id');
    $this->travel(6)->hours();
    saleAs('gerant');
    $this->post("/shop/sessions/{$session}/close", ['counts' => ['10000' => 1], 'reason' => 'Vendeuse partie'])->assertSessionHasNoErrors();
    $this->travel(10)->minutes();
    openingFundFound(8000);
    expect(openingFundAlerts())->toBe([]);

    saleAs('gerant');
    $this->post("/shop/sessions/{$session}/handover", ['kept_amount' => 10000])->assertSessionHasNoErrors();
    expect(openingFundAlerts())->toHaveCount(1)
        ->and(openingFundAlerts()[0])->toContain('Manquant', 'comptée par Gérant Boutique A (démo)');
});
