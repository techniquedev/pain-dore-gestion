<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Production\Application\Actions\RecordBaking;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\Data\ScrapEntry;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    $this->withoutVite();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
});

function prodUser(string $name): string
{
    return (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
}

function prodAs(string $name): void
{
    test()->actingAs(User::query()->findOrFail(prodUser($name)));
}

function prodSku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

function prodWarehouse(string $suffix, string $site = 'SITE-01'): string
{
    return (string) DB::table('warehouses')->where('code', "{$site}-{$suffix}")->value('id');
}

/** @param array<string, string> $quantities sku => quantité entrée dans l'emplacement */
function prodStock(string $suffix, array $quantities): void
{
    app(RecordStockMovement::class)->handle(prodUser('directeur'), array_map(
        fn (string $sku, string $q) => new MovementLine(prodWarehouse($suffix), prodSku($sku), MovementType::In, $q), array_keys($quantities), $quantities,
    ));
}

function prodLevel(string $suffix, string $sku): ?string
{
    return Fixtures::level(prodWarehouse($suffix), prodSku($sku));
}

/** Pétrissée de $bags sacs dans l'atelier approvisionné. @return string id du lot */
function prodKnead(array $shaped, string $bags = '1'): string
{
    prodStock('E04', ['MP-0001' => '500', 'MP-0002' => '10', 'MP-0003' => '10']);
    prodAs('boulanger');
    test()->post('/production/kneading', [
        'workshop_id' => prodWarehouse('E04'),
        'materials' => [
            ['product_id' => prodSku('MP-0001'), 'quantity' => $bags, 'unit' => 'purchase'],
            ['product_id' => prodSku('MP-0002'), 'quantity' => '0,5', 'unit' => 'stock'],
        ],
        'products' => array_map(fn (string $sku, int $n) => ['product_id' => prodSku($sku), 'quantity' => $n], array_keys($shaped), $shaped),
    ])->assertSessionHasNoErrors()->assertRedirect('/production/oven');

    return (string) DB::table('production_batches')->orderByDesc('number')->value('id');
}

function prodLine(string $batch, int $position = 0): string
{
    return (string) DB::table('production_batch_lines')->where('batch_id', $batch)->where('position', $position)->value('id');
}

/** @param list<array<string, mixed>> $lines */
function prodBake(string $batch, array $lines): TestResponse
{
    return test()->post("/production/batches/{$batch}/bake", ['lines' => $lines]);
}

function prodScrap(int $quantity, string $reason = 'burnt'): array
{
    return ['quantity' => $quantity, 'reason' => $reason, 'photo' => UploadedFile::fake()->createWithContent('r.png', (string) file_get_contents(app_path('Modules/Production/Database/Seeders/demo-rebut.png')))];
}

function prodIssue(string $workshop = 'E04', array $lines = ['MP-0001' => '100']): TestResponse
{
    return test()->post('/stocks/issues', [
        'from_warehouse_id' => prodWarehouse('E02'), 'workshop_id' => prodWarehouse($workshop),
        'lines' => array_map(fn (string $sku, string $q) => ['product_id' => prodSku($sku), 'quantity' => $q, 'unit' => 'stock'], array_keys($lines), $lines),
    ]);
}

it('sort les matières vers un atelier en double validation (US-20)', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.site1');
    prodIssue()->assertSessionHasNoErrors();
    $issue = DB::table('workshop_issues')->first();
    expect($issue->number)->toBe('BS-'.now('Africa/Porto-Novo')->format('Y').'-0001')->and($issue->status)->toBe('issued')
        ->and(prodLevel('E02', 'MP-0001'))->toBe('150.000')->and(prodLevel('E04', 'MP-0001'))->toBeNull();

    // Ni le magasinier, ni la direction, ni la pâtissière ne confirment pour la boulangerie.
    foreach (['magasinier.site1', 'directeur', 'patissiere'] as $name) {
        prodAs($name);
        $this->post("/production/materials/{$issue->id}/confirm")->assertForbidden();
    }

    prodAs('boulanger');
    $this->get('/production/materials')->assertInertia(fn (Assert $p) => $p->component('production/materials')->where('issues.0.can_decide', true)->where('issues.0.lines.0.quantity', '100'));
    $this->post("/production/materials/{$issue->id}/confirm")->assertSessionHasNoErrors();
    expect(prodLevel('E02', 'MP-0001'))->toBe('50.000')->and(prodLevel('E04', 'MP-0001'))->toBe('100.000')
        ->and(DB::table('stock_movements')->where('reference_type', 'workshop_issue')->pluck('type')->sort()->values()->all())->toBe(['transfer_in', 'transfer_out'])
        ->and(DB::table('audit_logs')->where('entity', 'workshop_issues')->count())->toBe(2)
        ->and(DB::table('sync_outbox')->where('entity', 'workshop_issues')->count())->toBe(2);
    // Une seule fois.
    $this->post("/production/materials/{$issue->id}/confirm")->assertSessionHasErrors('action');
    expect(prodLevel('E04', 'MP-0001'))->toBe('100.000');
});

it('refuse un bon de sortie avec un motif, sans mouvement', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.site1');
    prodIssue('E04', ['MP-0001' => '200'])->assertSessionHasErrors('action');   // plus que le stock
    prodIssue('E07')->assertSessionHasErrors('action');                          // pas un atelier
    prodIssue()->assertSessionHasNoErrors();
    $id = DB::table('workshop_issues')->value('id');

    prodAs('boulanger');
    $this->post("/production/materials/{$id}/refuse", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/production/materials/{$id}/refuse", ['reason' => 'Sac ouvert'])->assertSessionHasNoErrors();
    expect(DB::table('workshop_issues')->first())->status->toBe('refused')->refusal_reason->toBe('Sac ouvert')
        ->and(prodLevel('E02', 'MP-0001'))->toBe('150.000');
});

it('enregistre une pétrissée : stock d’atelier, rendement, lot créé (RG-01)', function () {
    $batch = prodKnead(['PF-0001' => 400, 'PF-0002' => 200]);
    $run = DB::table('production_runs')->first();

    expect(DB::table('production_batches')->first())->number->toBe('LOT-'.now('Africa/Porto-Novo')->format('Y').'-0001')
        ->status->toBe('created')->shaped_total->toBe(600)->kneaded_by->toBe(prodUser('boulanger'))->baked_by->toBeNull()
        ->and($run->dough_grams)->toBe('80000.000')->and($run->eps)->toBe('547.95')
        ->and($run->flour_bags)->toBe('1.000')->and($run->yield_per_bag)->toBe('547.95')
        ->and(prodLevel('E04', 'MP-0001'))->toBe('450.000')->and(prodLevel('E04', 'MP-0002'))->toBe('9.500')
        ->and(DB::table('alerts')->count())->toBe(0);

    $this->post("/production/batches/{$batch}/oven")->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('in_oven');
    $this->post("/production/batches/{$batch}/oven")->assertSessionHasErrors('action');
});

it('ouvre une alerte sous le seuil de rendement, réglable par site', function () {
    prodKnead(['PF-0001' => 300]);                                                  // 308 EPS par sac
    expect(DB::table('alerts')->sole())->type->toBe('low_yield')->subject_number->toStartWith('LOT-')
        ->detail->toContain('308,2 EPS par sac, seuil 400');

    prodAs('directeur');
    $site = (string) DB::table('sites')->where('code', 'SITE-01')->value('id');
    $this->post('/production/thresholds', ['site_id' => $site, 'min_eps_per_bag' => '300'])->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', 'production.thresholds.changed')->count())->toBe(1);
    prodKnead(['PF-0001' => 300]);
    expect(DB::table('alerts')->count())->toBe(1);

    prodAs('boulanger');
    $this->post('/production/thresholds', ['min_eps_per_bag' => '1'])->assertForbidden();
});

it('refuse une pétrissée sans farine, au-delà du stock d’atelier ou hors catégorie', function () {
    prodStock('E04', ['MP-0001' => '50', 'MP-0002' => '5']);
    $knead = fn (array $materials, array $shaped) => fn () => app(RecordKneading::class)->handle(prodUser('boulanger'), prodWarehouse('E04'), $materials, $shaped);

    expect($knead([new MaterialInput(prodSku('MP-0002'), '1')], [prodSku('PF-0001') => 100]))->toThrow(BusinessRuleViolation::class, 'farine')
        ->and($knead([new MaterialInput(prodSku('MP-0001'), '2', 'purchase')], [prodSku('PF-0001') => 800]))->toThrow(BusinessRuleViolation::class, 'Stock insuffisant')
        ->and($knead([new MaterialInput(prodSku('MP-0001'), '50')], [prodSku('PF-0011') => 100]))->toThrow(BusinessRuleViolation::class, 'ne se fabrique pas')
        ->and(fn () => app(RecordKneading::class)->handle(prodUser('directeur'), prodWarehouse('E04'), [new MaterialInput(prodSku('MP-0001'), '50')], [prodSku('PF-0001') => 400]))
        ->toThrow(AuthorizationException::class)
        ->and(DB::table('production_batches')->count())->toBe(0)
        ->and(prodLevel('E04', 'MP-0001'))->toBe('50.000');
});

it('exige l’égalité façonnées = conformes + rebuts (RG-02)', function () {
    $batch = prodKnead(['PF-0001' => 400, 'PF-0002' => 200]);
    $this->post("/production/batches/{$batch}/oven");
    $second = ['id' => prodLine($batch, 1), 'good' => 200];

    prodBake($batch, [['id' => prodLine($batch), 'good' => 399], $second])->assertSessionHasErrors('action');
    prodBake($batch, [['id' => prodLine($batch), 'good' => 399, 'scraps' => [prodScrap(2)]], $second])->assertSessionHasErrors('action');
    prodBake($batch, [['id' => prodLine($batch), 'good' => 400]])->assertSessionHasErrors('action');    // format oublié
    expect(DB::table('production_batches')->value('status'))->toBe('in_oven')
        ->and(DB::table('production_scraps')->count())->toBe(0)
        ->and(Storage::allFiles('production'))->toBe([])
        ->and(prodLevel('E07', 'PF-0001'))->toBeNull();

    // Un autre boulanger du site déclare la cuisson.
    $colleague = Fixtures::user('baker', (string) DB::table('sites')->where('code', 'SITE-01')->value('id'));
    $this->actingAs(User::query()->findOrFail($colleague));
    prodBake($batch, [['id' => prodLine($batch), 'good' => 395, 'scraps' => [prodScrap(3), prodScrap(2, 'dropped')]], $second])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->first())->status->toBe('closed')->good_total->toBe(595)->scrap_total->toBe(5)
        ->kneaded_by->toBe(prodUser('boulanger'))->baked_by->toBe($colleague)
        ->and(prodLevel('E07', 'PF-0001'))->toBe('395.000')->and(prodLevel('E07', 'PF-0002'))->toBe('200.000')
        ->and(Storage::allFiles('production'))->toHaveCount(2)
        ->and(DB::table('audit_logs')->where('entity', 'production_batches')->orderBy('created_at')->orderBy('id')->pluck('action')->all())
        ->toBe(['production.batch.created', 'production.batch.in_oven', 'production.batch.baked', 'production.batch.stocked', 'production.batch.closed'])
        ->and(DB::table('alerts')->count())->toBe(0);                                  // 0,8 %
});

it('exige un motif et une photo pour chaque rebut', function () {
    $batch = prodKnead(['PF-0001' => 400]);
    $this->post("/production/batches/{$batch}/oven");
    $line = prodLine($batch);
    $with = fn (array $scrap) => prodBake($batch, [['id' => $line, 'good' => 399, 'scraps' => [$scrap]]]);

    $with(array_diff_key(prodScrap(1), ['photo' => 1]))->assertSessionHasErrors('lines.0.scraps.0.photo');
    $with(array_diff_key(prodScrap(1), ['reason' => 1]))->assertSessionHasErrors('lines.0.scraps.0.reason');
    $with(prodScrap(1, 'other'))->assertSessionHasErrors('lines.0.scraps.0.note');
    // L'Action le vérifie aussi, sans passer par l'écran.
    expect(fn () => app(RecordBaking::class)->handle(prodUser('boulanger'), $batch, [$line => new BakingEntry(399, [new ScrapEntry(1, ScrapReason::Burnt, null)])]))
        ->toThrow(BusinessRuleViolation::class, 'photo')
        ->and(DB::table('production_batches')->value('status'))->toBe('in_oven');
});

it('ouvre une alerte au-dessus du seuil de rebut, pas au seuil', function () {
    $atLimit = prodKnead(['PF-0001' => 400]);
    $this->post("/production/batches/{$atLimit}/oven");
    prodBake($atLimit, [['id' => prodLine($atLimit), 'good' => 392, 'scraps' => [prodScrap(8)]]])->assertSessionHasNoErrors();   // 2 % pile
    expect(DB::table('alerts')->count())->toBe(0);

    $above = prodKnead(['PF-0001' => 400]);
    $this->post("/production/batches/{$above}/oven");
    prodBake($above, [['id' => prodLine($above), 'good' => 391, 'scraps' => [prodScrap(9)]]])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->sole())->type->toBe('scrap_rate')->subject_id->toBe($above)->detail->toContain('2,25 %', 'Brûlé : 9');
});

it('fabrique des yaourts : un lot par produit, DLC, stock, écart avec la recette', function () {
    prodStock('E06', ['MP-0004' => '10', 'MP-0005' => '10', 'MP-0009' => '1', 'MP-0010' => '500']);
    $produce = function (string $milk, array $products) {
        return $this->post('/production/run', [
            'workshop_id' => prodWarehouse('E06'),
            'materials' => array_map(fn (string $sku, string $q) => ['product_id' => prodSku($sku), 'quantity' => $q, 'unit' => 'stock'],
                ['MP-0004', 'MP-0005', 'MP-0009', 'MP-0010'], ['1', $milk, '0.05', '100']),
            'products' => array_map(fn (string $sku, int $n) => ['product_id' => prodSku($sku), 'quantity' => $n], array_keys($products), $products),
        ]);
    };
    prodAs('patissiere');
    $produce('1.65', ['PF-0011' => 100])->assertSessionHasNoErrors();                  // recette 1,5 kg : +10 % pile
    $today = now('Africa/Porto-Novo');
    expect(DB::table('production_batches')->sole())->status->toBe('closed')->category->toBe('Yaourt')
        ->manufactured_on->toBe($today->format('Y-m-d'))->expires_on->toBe($today->addDays(21)->format('Y-m-d'))
        ->and(prodLevel('E07', 'PF-0011'))->toBe('100.000')->and(prodLevel('E06', 'MP-0005'))->toBe('8.350')
        ->and(DB::table('alerts')->count())->toBe(0);

    $produce('2', ['PF-0011' => 100])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->sole())->type->toBe('recipe_gap')->detail->toContain('Lait en poudre : recette 1,5 kg, consommé 2 kg');

    // Produit sans recette dans la production : deux lots, aucune comparaison.
    $produce('3', ['PF-0011' => 60, 'PF-0012' => 40])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->count())->toBe(4)->and(DB::table('alerts')->count())->toBe(1);

    $produce('1', ['PF-0011' => 60, 'PF-0014' => 40])->assertSessionHasErrors('action');   // deux catégories
    DB::table('products')->where('sku', 'PF-0011')->update(['shelf_life_days' => null]);
    $produce('1', ['PF-0011' => 60])->assertSessionHasErrors('action');
});

it('contrôle en fin de journée les matières sorties et consommées, sans doublon', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.site1');
    prodIssue();
    prodAs('boulanger');
    $this->post('/production/materials/'.DB::table('workshop_issues')->value('id').'/confirm')->assertSessionHasNoErrors();
    app(RecordKneading::class)->handle(prodUser('boulanger'), prodWarehouse('E04'), [new MaterialInput(prodSku('MP-0001'), '60')], [prodSku('PF-0001') => 500]);

    $this->artisan('production:check-consumption')->assertSuccessful();
    $this->artisan('production:check-consumption')->assertSuccessful();
    expect(DB::table('alerts')->sole())->type->toBe('consumption_gap')->subject_type->toBe('workshop_day')
        ->detail->toContain('Farine de blé type 55 : sorti 100 kg, consommé 60 kg, écart 40 kg');

    // Sans activité, aucun écart.
    $this->artisan('production:check-consumption --date=2026-01-15')->expectsOutputToContain('0 alerte')->assertSuccessful();
});

it('ouvre chaque écran au bon rôle, sans montant ni alerte pour les opérateurs', function () {
    $batch = prodKnead(['PF-0001' => 300]);                                          // sous le seuil : une alerte existe
    $baker = ['/production/materials', '/production/kneading', '/production/oven', '/production/my-batches', '/production/scraps', '/production/yields', "/production/batches/{$batch}"];
    $pastry = ['/production/run', '/production/expiries', '/production/stock'];
    $view = ['/production', "/production/batches/{$batch}"];
    $allowed = [
        'boulanger' => $baker, 'patissiere' => ['/production/materials', ...$pastry], 'magasinier.site1' => ['/stocks/issues'],
        'directeur' => [...$view, '/stocks/issues'], 'gerant.site1' => $view, 'caissiere' => [], 'achats' => [], 'magasinier.central' => [],
        'gerant' => ['/production'],                                                 // autre site
    ];
    $forbidden = [...MoneyGuard::FIELDS, 'amount', 'low_yield', 'high_scrap', 'minimum', 'expected', 'alerts', 'thresholds'];
    foreach ($allowed as $name => $urls) {
        prodAs($name);
        foreach (array_unique([...$baker, ...$pastry, ...$view, '/stocks/issues']) as $url) {
            $response = $this->get($url);
            if (! in_array($url, $urls, true)) {
                expect($response->status())->toBeIn([403, 404], "{$name} {$url}");

                continue;
            }
            $response->assertOk();
            if ($name !== 'directeur') {
                $response->assertInertia(function (Assert $page) use ($forbidden, $name, $url) {
                    $props = array_filter($page->toArray()['props'], fn ($v) => $v !== null);
                    $keys = [];
                    array_walk_recursive($props, function ($v, $k) use (&$keys) {
                        $keys[$k] = true;
                    });
                    expect(array_values(array_intersect([...array_keys($keys), ...array_keys($props)], $forbidden)))->toBe([], "{$name} {$url}");
                });
            }
        }
    }
    prodAs('gerant');
    $this->get('/production')->assertInertia(fn (Assert $p) => $p->has('batches', 0)->has('totals.site', 1));
    prodAs('directeur');
    $this->get('/production')->assertInertia(fn (Assert $p) => $p->where('batches.0.low_yield', true)->has('totals.day', 1)->has('totals.baker', 1)->has('thresholds'));
});

it('réserve les photos de rebut à qui voit le lot', function () {
    $batch = prodKnead(['PF-0001' => 400]);
    $this->post("/production/batches/{$batch}/oven");
    prodBake($batch, [['id' => prodLine($batch), 'good' => 399, 'scraps' => [prodScrap(1)]]]);
    $url = "/production/batches/{$batch}/scraps/".DB::table('production_scraps')->value('id').'/photo';

    foreach (['boulanger' => 200, 'directeur' => 200, 'gerant.site1' => 200, 'gerant' => 404, 'patissiere' => 404, 'caissiere' => 404] as $name => $status) {
        prodAs($name);
        $this->get($url)->assertStatus($status);
    }
});
