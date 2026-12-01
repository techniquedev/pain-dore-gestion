<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Shared\Domain\Id;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function overviewUser(string $email): User
{
    return User::query()->findOrFail((string) Id::fromBytes(DB::table('users')->where('email', $email)->value('id')));
}

it('protège le tableau de bord DG : visiteur, caissière, contrôleur', function () {
    $this->seed(DemoSeeder::class);

    $this->get('/overview')->assertRedirect('/login');
    $this->actingAs(overviewUser('caissiere@paindore.demo'))->get('/overview')->assertForbidden();
    $this->actingAs(overviewUser('controleur@paindore.demo'))->get('/overview')->assertOk();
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
        ->where('siteRows.0.code', 'SITE1')
        ->where('siteRows.0.value', fn ($v) => $v > 1759900)
        ->has('movements', 10));

    $site2 = (string) Id::fromBytes(DB::table('sites')->where('code', 'SITE2')->value('id'));
    $this->get("/overview?site={$site2}&mode=month&date=2026-10-26")->assertInertia(fn (Assert $page) => $page
        ->where('selectedSite', $site2)
        ->where('period.label', 'octobre 2026')
        ->has('siteRows', 1)
        ->has('movements', 0));       // aucun mouvement en octobre 2026
});
