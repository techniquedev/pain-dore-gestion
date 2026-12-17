<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Shared\Domain\Id;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function overviewUser(string $email): User
{
    return User::query()->findOrFail((string) DB::table('users')->where('email', $email)->value('id'));
}

it('protège le tableau de bord DG : visiteur, caissière, directeur', function () {
    $this->seed(DemoSeeder::class);

    $this->get('/overview')->assertRedirect('/login');
    $this->actingAs(overviewUser('caissiere@paindore.demo'))->get('/overview')->assertForbidden();
    $this->actingAs(overviewUser('directeur@paindore.demo'))->get('/overview')->assertOk();
});

it('affiche le stock réel, les sites et les derniers mouvements de la période', function () {
    $this->seed(DemoSeeder::class);
    $this->actingAs(overviewUser('directeur@paindore.demo'));
    $today = now('Africa/Porto-Novo')->format('Y-m-d');

    $this->get('/overview')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('overview')
        ->where('period.mode', 'day')
        ->where('period.date', $today)
        ->has('sites', 3)
        ->where('selectedSite', null)
        ->where('stock.below_count', fn ($n) => $n >= 1)
        ->has('siteRows', 3)
        ->where('siteRows.0.code', 'SITE-01')
        ->where('siteRows.0.value', fn ($v) => $v > 1759900)
        ->where('alerts.open_count', 7)->where('alerts.latest.0.status', 'new')
        ->where('production.minimum', '400')->where('production.yield', fn ($v) => (float) $v > 400)->where('production.bags', '4')
        ->has('production.rows', 3)->where('production.rows.0.kneadings', 1)->where('production.rows.1.kneadings', 1)->where('production.rows.2.kneadings', 0)
        ->has('movements', 10));

    $site2 = (string) DB::table('sites')->where('code', 'SITE-02')->value('id');
    $this->get("/overview?site={$site2}&mode=month&date=2026-10-26")->assertInertia(fn (Assert $page) => $page
        ->where('selectedSite', $site2)
        ->where('period.label', 'octobre 2026')
        ->has('siteRows', 1)
        ->has('movements', 0));       // aucun mouvement en octobre 2026
});

it('liste tous les sites actifs Production et Boutique, même sans magasin matières', function () {
    $this->seed(DemoSeeder::class);
    $now = now('UTC');
    DB::table('sites')->insert([
        ['id' => Id::generate(), 'code' => 'SITE-05', 'name' => 'Boutique C', 'type' => 'shop', 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now],
        ['id' => Id::generate(), 'code' => 'SITE-06', 'name' => 'Boutique fermée', 'type' => 'shop', 'is_active' => false, 'version' => 1, 'created_at' => $now, 'updated_at' => $now],
    ]);

    $this->actingAs(overviewUser('directeur@paindore.demo'))->get('/overview')->assertInertia(fn (Assert $page) => $page
        ->has('sites', 4)
        ->where('sites.3.code', 'SITE-05')
        ->has('siteRows', 4)
        ->where('siteRows.3.has_stock', false)
        ->where('siteRows.3.value', null)
        ->where('siteRows.3.below_count', null));

    // Magasin & stocks garde les seuls sites ayant un magasin matières.
    $this->get('/stocks')->assertInertia(fn (Assert $page) => $page->has('sites', 3));
});

it('donne la quantité des mouvements en unité d’achat quand la matière en a une', function () {
    $this->seed(DemoSeeder::class);

    $this->actingAs(overviewUser('directeur@paindore.demo'))->get('/stocks/movements?type=in')->assertInertia(fn (Assert $page) => $page
        ->where('history.rows', fn ($rows) => collect($rows)->contains(fn ($m) => $m['purchase_unit_short'] !== null && $m['quantity_purchase'] !== null)
            && collect($rows)->every(fn ($m) => array_key_exists('quantity_purchase', $m))));
});
