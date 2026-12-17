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
    prodStock('E05', ['MP-0001' => '500', 'MP-0002' => '10', 'MP-0003' => '10']);
    prodAs('boulanger');
    test()->post('/production/kneading', [
        'workshop_id' => prodWarehouse('E05'),
        'materials' => [
            ['product_id' => prodSku('MP-0001'), 'quantity' => $bags, 'unit' => 'purchase'],
            ['product_id' => prodSku('MP-0002'), 'quantity' => '0,5', 'unit' => 'stock'],
        ],
        'products' => array_map(fn (string $sku, int $n) => ['product_id' => prodSku($sku), 'quantity' => $n], array_keys($shaped), $shaped),
    ])->assertSessionHasNoErrors()->assertRedirect('/production/my-batches');

    return (string) DB::table('production_batches')->orderByDesc('number')->value('id');
}

function prodLine(string $batch, int $position = 0): string
{
    return (string) DB::table('production_batch_lines')->where('batch_id', $batch)->where('position', $position)->value('id');
}

/** Remise par le boulanger, puis pâtons comptés justes par l'enfourneur, qui reste connecté. */
function prodOven(string $batch): void
{
    prodAs('boulanger');
    test()->post("/production/batches/{$batch}/hand")->assertSessionHasNoErrors();
    prodAs('enfourneur');
    $lines = DB::table('production_batch_lines')->where('batch_id', $batch)->orderBy('position')->get(['id', 'shaped_quantity']);
    test()->post("/production/batches/{$batch}/receive", ['lines' => $lines->map(fn ($l) => ['id' => $l->id, 'quantity' => $l->shaped_quantity])->all()])->assertSessionHasNoErrors();
}

/** Tout le lot part vers SITE-01, reçu juste par son gérant. */
function prodStore(string $batch, string $sender): void
{
    prodAs($sender);
    $lines = DB::table('production_batch_lines')->where('batch_id', $batch)->where('good_quantity', '>', 0)->get(['id', 'good_quantity']);
    test()->post("/production/batches/{$batch}/dispatch", ['sites' => [[
        'site_id' => (string) DB::table('sites')->where('code', 'SITE-01')->value('id'), 'lines' => $lines->map(fn ($l) => ['id' => $l->id, 'quantity' => $l->good_quantity])->all(),
    ]]])->assertSessionHasNoErrors();
    $dispatch = DB::table('production_dispatches')->where('batch_id', $batch)->value('id');
    prodAs('gerant.site1');
    test()->post("/production/dispatches/{$dispatch}/receive", ['lines' => DB::table('production_dispatch_lines')->where('dispatch_id', $dispatch)->get()
        ->map(fn ($l) => ['id' => $l->id, 'quantity' => $l->sent_quantity])->all()])->assertSessionHasNoErrors();
}

/** Yaourts et glaces : aucun rôle ne porte encore ce droit (bloc 4) ; on le donne à la pâtissière pour éprouver l'atelier. */
function prodGrantDairy(): void
{
    DB::table('role_permission')->insert(['role_id' => DB::table('roles')->where('code', 'pastry_operator')->value('id'),
        'permission_id' => DB::table('permissions')->where('name', 'production.dairy.operate')->value('id')]);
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

function prodIssue(string $workshop = 'E05', array $lines = ['MP-0001' => '100'], int $days = 1): TestResponse
{
    return test()->post('/stocks/issues', [
        'from_warehouse_id' => prodWarehouse('E02'), 'workshop_id' => prodWarehouse($workshop), 'days' => $days,
        'lines' => array_map(fn (string $sku, string $q) => ['product_id' => prodSku($sku), 'quantity' => $q, 'unit' => 'stock'], array_keys($lines), $lines),
    ]);
}

it('sort les matières vers un atelier en double validation (US-20)', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.central');
    prodIssue()->assertSessionHasNoErrors();
    $issue = DB::table('workshop_issues')->first();
    expect($issue->number)->toBe('BS-'.now('Africa/Porto-Novo')->format('Y').'-0001')->and($issue->status)->toBe('issued')
        ->and(prodLevel('E02', 'MP-0001'))->toBe('150.000')->and(prodLevel('E05', 'MP-0001'))->toBeNull();

    // Ni le magasinier, ni la direction, ni la pâtissière ne confirment pour la boulangerie.
    foreach (['magasinier.central', 'directeur', 'patissiere'] as $name) {
        prodAs($name);
        $this->post("/production/materials/{$issue->id}/confirm")->assertForbidden();
    }

    prodAs('boulanger');
    $this->get('/production/materials')->assertInertia(fn (Assert $p) => $p->component('production/materials')->where('issues.0.can_decide', true)->where('issues.0.lines.0.quantity', '100'));
    $this->post("/production/materials/{$issue->id}/confirm")->assertSessionHasNoErrors();
    expect(prodLevel('E02', 'MP-0001'))->toBe('50.000')->and(prodLevel('E05', 'MP-0001'))->toBe('100.000')
        ->and(DB::table('stock_movements')->where('reference_type', 'workshop_issue')->pluck('type')->sort()->values()->all())->toBe(['transfer_in', 'transfer_out'])
        ->and(DB::table('audit_logs')->where('entity', 'workshop_issues')->count())->toBe(2)
        ->and(DB::table('sync_outbox')->where('entity', 'workshop_issues')->count())->toBe(2);
    // Une seule fois.
    $this->post("/production/materials/{$issue->id}/confirm")->assertSessionHasErrors('action');
    expect(prodLevel('E05', 'MP-0001'))->toBe('100.000');
});

it('refuse un bon de sortie avec un motif, sans mouvement', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.central');
    prodIssue('E05', ['MP-0001' => '200'])->assertSessionHasErrors('action');   // plus que le stock
    prodIssue('E03')->assertSessionHasErrors('action');                          // pas un atelier
    prodIssue()->assertSessionHasNoErrors();
    $id = DB::table('workshop_issues')->value('id');

    prodAs('boulanger');
    $this->post("/production/materials/{$id}/refuse", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/production/materials/{$id}/refuse", ['reason' => 'Sac ouvert'])->assertSessionHasNoErrors();
    expect(DB::table('workshop_issues')->first())->status->toBe('refused')->refusal_reason->toBe('Sac ouvert')
        ->and(prodLevel('E02', 'MP-0001'))->toBe('150.000');
});

it('part d’un bon confirmé pour préremplir la pétrissée, sur plusieurs jours si le bon les couvre', function () {
    prodStock('E02', ['MP-0001' => '100']);
    prodAs('magasinier.central');
    prodIssue(lines: ['MP-0001' => '100'], days: 2)->assertSessionHasNoErrors();
    $issue = DB::table('workshop_issues')->sole();
    expect($issue->days)->toBe(2);
    $flour = prodSku('MP-0001');
    $knead = fn (string $quantity, int $count) => $this->post('/production/kneading', [
        'workshop_id' => prodWarehouse('E05'), 'issue_id' => $issue->id,
        'materials' => [['product_id' => $flour, 'quantity' => $quantity, 'unit' => 'stock']], 'products' => [['product_id' => prodSku('PF-0001'), 'quantity' => $count]],
    ]);

    prodAs('boulanger');
    $knead('50', 520)->assertSessionHasErrors('action');                             // pas encore confirmé
    $this->post("/production/materials/{$issue->id}/confirm")->assertSessionHasNoErrors();
    $this->get('/production/kneading')->assertInertia(fn (Assert $p) => $p->where('issues.0.days', 2)
        ->where('issues.0.materials.0.quantity', '50')->where('issues.0.expected.'.prodSku('PF-0001'), 533));

    // Le boulanger déclare ce qu'il a vraiment utilisé et fait ; le rendement se calcule tout de suite.
    $knead('60', 620)->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->sole())->status->toBe('created')->shaped_total->toBe(620)
        ->and(DB::table('production_runs')->sole())->workshop_issue_id->toBe($issue->id)->expected_pieces->toBe(640)->yield_per_bag->toBe('530.82')
        ->and(prodLevel('E05', 'MP-0001'))->toBe('40.000');

    // Le lendemain, le reste ; ensuite le bon est fini.
    $this->get('/production/kneading')->assertInertia(fn (Assert $p) => $p->where('issues.0.materials.0.quantity', '40'));
    $knead('40', 420)->assertSessionHasNoErrors();
    $this->get('/production/kneading')->assertInertia(fn (Assert $p) => $p->has('issues', 0));
});

it('enregistre une pétrissée : stock d’atelier, rendement, lot créé (RG-01)', function () {
    $batch = prodKnead(['PF-0001' => 400, 'PF-0002' => 200]);
    $run = DB::table('production_runs')->first();

    expect(DB::table('production_batches')->first())->number->toBe('LOT-'.now('Africa/Porto-Novo')->format('Y').'-0001')
        ->status->toBe('created')->shaped_total->toBe(600)->kneaded_by->toBe(prodUser('boulanger'))->baked_by->toBeNull()
        ->and($run->dough_grams)->toBe('80000.000')->and($run->eps)->toBe('547.95')
        ->and($run->flour_bags)->toBe('1.000')->and($run->yield_per_bag)->toBe('547.95')
        ->and(prodLevel('E05', 'MP-0001'))->toBe('450.000')->and(prodLevel('E05', 'MP-0002'))->toBe('9.500')
        ->and(DB::table('alerts')->count())->toBe(0);

    $this->post("/production/batches/{$batch}/hand")->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->value('status'))->toBe('handed');
    $this->post("/production/batches/{$batch}/hand")->assertSessionHasErrors('action');
});

it('propose les matières de la recette d’office et toute autre matière du catalogue', function () {
    prodStock('E05', ['MP-0001' => '500', 'MP-0002' => '10', 'MP-0007' => '20']);
    prodAs('boulanger');
    $this->get('/production/kneading')->assertInertia(fn (Assert $p) => $p->component('production/kneading')
        ->where('form.products.0.ingredients', [prodSku('MP-0001'), prodSku('MP-0002'), prodSku('MP-0003'), prodSku('MP-0004'), prodSku('MP-0008')])
        ->where('form.workshops.0.materials.2.id', prodSku('MP-0003'))->where('form.workshops.0.materials.2.stock', '0')   // absente de l'atelier
        ->where('form.workshops.0.materials.6.id', prodSku('MP-0007'))->where('form.workshops.0.materials.6.stock', '20'));

    // Margarine : hors recette, ajoutée par le boulanger. Sortie du stock d'atelier et comptée comme les autres.
    $post = fn (string $quantity) => $this->post('/production/kneading', [
        'workshop_id' => prodWarehouse('E05'),
        'materials' => [['product_id' => prodSku('MP-0001'), 'quantity' => '1', 'unit' => 'purchase'], ['product_id' => prodSku('MP-0007'), 'quantity' => $quantity, 'unit' => 'stock']],
        'products' => [['product_id' => prodSku('PF-0001'), 'quantity' => 500]],
    ]);
    $post('2')->assertSessionHasNoErrors();
    expect(prodLevel('E05', 'MP-0007'))->toBe('18.000')
        ->and(DB::table('production_run_inputs')->where('product_id', prodSku('MP-0007'))->value('quantity'))->toBe('2.000');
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

it('refuse une pétrissée sans farine ou hors catégorie', function () {
    prodStock('E05', ['MP-0001' => '50', 'MP-0002' => '5']);
    $knead = fn (array $materials, array $shaped) => fn () => app(RecordKneading::class)->handle(prodUser('boulanger'), prodWarehouse('E05'), $materials, $shaped);

    expect($knead([new MaterialInput(prodSku('MP-0002'), '1')], [prodSku('PF-0001') => 100]))->toThrow(BusinessRuleViolation::class, 'farine')
        ->and($knead([new MaterialInput(prodSku('MP-0001'), '50')], [prodSku('PF-0011') => 100]))->toThrow(BusinessRuleViolation::class, 'ne se fabrique pas')
        ->and(fn () => app(RecordKneading::class)->handle(prodUser('directeur'), prodWarehouse('E05'), [new MaterialInput(prodSku('MP-0001'), '50')], [prodSku('PF-0001') => 400]))
        ->toThrow(AuthorizationException::class)
        ->and(DB::table('production_batches')->count())->toBe(0)
        ->and(prodLevel('E05', 'MP-0001'))->toBe('50.000');
});

it('suit le lot des pâtons à la réception par le site (RG-02)', function () {
    $batch = prodKnead(['PF-0001' => 400, 'PF-0002' => 200]);
    $this->post("/production/batches/{$batch}/bake", ['lines' => []])->assertForbidden();  // le boulanger n'enfourne plus
    prodOven($batch);
    $second = ['id' => prodLine($batch, 1), 'good' => 200];

    prodBake($batch, [['id' => prodLine($batch), 'good' => 400]])->assertSessionHasErrors('action');    // format oublié
    expect(DB::table('production_batches')->value('status'))->toBe('in_oven')->and(Storage::allFiles('production'))->toBe([]);

    prodBake($batch, [['id' => prodLine($batch), 'good' => 395, 'scraps' => [prodScrap(3), prodScrap(2, 'dropped')]], $second])
        ->assertSessionHasNoErrors()->assertRedirect('/production/dispatch');
    expect(DB::table('production_batches')->first())->status->toBe('baked')->good_total->toBe(595)->scrap_total->toBe(5)
        ->kneaded_by->toBe(prodUser('boulanger'))->oven_by->toBe(prodUser('enfourneur'))->baked_by->toBe(prodUser('enfourneur'))
        ->and(prodLevel('E02', 'PF-0001'))->toBeNull();                                  // le stock attend la réception

    prodStore($batch, 'enfourneur');
    expect(prodLevel('E02', 'PF-0001'))->toBe('395.000')->and(prodLevel('E02', 'PF-0002'))->toBe('200.000')
        ->and(Storage::allFiles('production'))->toHaveCount(2)
        ->and(DB::table('audit_logs')->where('entity', 'production_batches')->orderBy('created_at')->orderBy('id')->pluck('action')->all())
        ->toBe(['production.batch.created', 'production.batch.handed', 'production.batch.in_oven', 'production.batch.baked', 'production.batch.dispatched', 'production.batch.closed'])
        ->and(DB::table('alerts')->count())->toBe(0);                                  // 0,8 %
});

it('exige un motif et une photo pour chaque rebut', function () {
    $batch = prodKnead(['PF-0001' => 400]);
    prodOven($batch);
    $line = prodLine($batch);
    $with = fn (array $scrap) => prodBake($batch, [['id' => $line, 'good' => 399, 'scraps' => [$scrap]]]);

    $with(array_diff_key(prodScrap(1), ['photo' => 1]))->assertSessionHasErrors('lines.0.scraps.0.photo');
    $with(array_diff_key(prodScrap(1), ['reason' => 1]))->assertSessionHasErrors('lines.0.scraps.0.reason');
    $with(prodScrap(1, 'other'))->assertSessionHasErrors('lines.0.scraps.0.note');
    // L'Action le vérifie aussi, sans passer par l'écran.
    expect(fn () => app(RecordBaking::class)->handle(prodUser('enfourneur'), $batch, [$line => new BakingEntry(399, [new ScrapEntry(1, ScrapReason::Burnt, null)])]))
        ->toThrow(BusinessRuleViolation::class, 'photo')
        ->and(DB::table('production_batches')->value('status'))->toBe('in_oven');
});

it('ouvre une alerte au-dessus du seuil de rebut, pas au seuil', function () {
    $atLimit = prodKnead(['PF-0001' => 400]);
    prodOven($atLimit);
    prodBake($atLimit, [['id' => prodLine($atLimit), 'good' => 392, 'scraps' => [prodScrap(8)]]])->assertSessionHasNoErrors();   // 2 % pile
    expect(DB::table('alerts')->count())->toBe(0);

    $above = prodKnead(['PF-0001' => 400]);
    prodOven($above);
    prodBake($above, [['id' => prodLine($above), 'good' => 391, 'scraps' => [prodScrap(9)]]])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->sole())->type->toBe('scrap_rate')->subject_id->toBe($above)->detail->toContain('2,25 %', 'Brûlé : 9');
});

it('fabrique en atelier sans enfourneur : un lot par produit, DLC, écart avec la recette', function () {
    prodGrantDairy();
    prodStock('E07', ['MP-0004' => '10', 'MP-0005' => '10', 'MP-0009' => '1', 'MP-0010' => '500']);
    $produce = function (string $milk, array $products) {
        return $this->post('/production/run', [
            'workshop_id' => prodWarehouse('E07'),
            'materials' => array_map(fn (string $sku, string $q) => ['product_id' => prodSku($sku), 'quantity' => $q, 'unit' => 'stock'],
                ['MP-0004', 'MP-0005', 'MP-0009', 'MP-0010'], ['1', $milk, '0.05', '100']),
            'products' => array_map(fn (string $sku, int $n) => ['product_id' => prodSku($sku), 'good' => $n], array_keys($products), $products),
        ]);
    };
    prodAs('patissiere');
    $produce('1.65', ['PF-0011' => 100])->assertSessionHasNoErrors();                  // recette 1,5 kg : +10 % pile
    $today = now('Africa/Porto-Novo');
    expect(DB::table('production_batches')->sole()->status)->toBe('baked');
    prodStore((string) DB::table('production_batches')->value('id'), 'patissiere');
    expect(DB::table('production_batches')->sole())->status->toBe('closed')->category->toBe('Yaourt')
        ->manufactured_on->toBe($today->format('Y-m-d'))->expires_on->toBe($today->addDays(21)->format('Y-m-d'))
        ->and(prodLevel('E04', 'PF-0011'))->toBe('100.000')->and(prodLevel('E07', 'MP-0005'))->toBe('8.350')
        ->and(DB::table('alerts')->count())->toBe(0);

    prodAs('patissiere');
    $produce('2', ['PF-0011' => 100])->assertSessionHasNoErrors();
    expect(DB::table('alerts')->sole())->type->toBe('recipe_gap')->detail->toContain('Lait en poudre : recette 1,5 kg, consommé 2 kg');

    // Produit sans recette dans la production : deux lots, aucune comparaison.
    $produce('3', ['PF-0011' => 60, 'PF-0012' => 40])->assertSessionHasNoErrors();
    expect(DB::table('production_batches')->count())->toBe(4)->and(DB::table('alerts')->count())->toBe(1);

    $produce('1', ['PF-0011' => 60, 'PF-0014' => 40])->assertSessionHasErrors('action');   // deux catégories
    DB::table('products')->where('sku', 'PF-0011')->update(['shelf_life_days' => null]);
    $produce('1', ['PF-0011' => 60])->assertSessionHasErrors('action');
});

it('accepte une consommation au-delà du stock d’atelier : stock à 0, excédent sur le lot, alerte direction', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.central');
    prodIssue();                                                                     // 100 kg de farine vers E05
    prodAs('boulanger');
    $this->post('/production/materials/'.DB::table('workshop_issues')->value('id').'/confirm')->assertSessionHasNoErrors();
    $this->post('/production/kneading', [
        'workshop_id' => prodWarehouse('E05'),
        'materials' => [
            ['product_id' => prodSku('MP-0001'), 'quantity' => '120', 'unit' => 'stock'],
            ['product_id' => prodSku('MP-0007'), 'quantity' => '3', 'unit' => 'stock'],     // aucune margarine dans l'atelier
        ],
        'products' => [['product_id' => prodSku('PF-0001'), 'quantity' => 1000]],
    ])->assertSessionHasNoErrors();

    $batch = DB::table('production_batches')->sole();
    $input = fn (string $sku) => DB::table('production_run_inputs')->where('product_id', prodSku($sku))->first();
    expect(prodLevel('E05', 'MP-0001'))->toBe('0.000')
        ->and(prodLevel('E05', 'MP-0007'))->toBeNull()
        ->and($input('MP-0001'))->quantity->toBe('120.000')->unissued_quantity->toBe('20.000')
        ->and($input('MP-0007'))->quantity->toBe('3.000')->unissued_quantity->toBe('3.000')
        ->and(DB::table('alerts')->where('type', 'unissued_consumption')->sole())->severity->toBe('high')->subject_number->toBe($batch->number)
        ->detail->toContain("Lot {$batch->number}")->toContain('Boulanger (démo)')
        ->toContain('Farine de blé type 55 : 20 kg consommé sans sortie')->toContain('Margarine');

    $this->get("/production/batches/{$batch->id}")->assertInertia(fn (Assert $p) => $p->where('batch.materials', fn ($materials) => collect($materials)
        ->contains(fn ($m) => $m['name'] === 'Farine de blé type 55' && $m['unissued'] === '20 kg')));

    // Sorti 100 kg, consommé 120 kg dont 20 sans sortie, déjà signalés : pas d'écart de consommation.
    $this->artisan('production:check-consumption')->assertSuccessful();
    expect(DB::table('alerts')->where('type', 'consumption_gap')->count())->toBe(0);
});

it('contrôle en fin de journée les matières sorties et consommées, sans doublon', function () {
    prodStock('E02', ['MP-0001' => '150']);
    prodAs('magasinier.central');
    prodIssue();
    prodAs('boulanger');
    $this->post('/production/materials/'.DB::table('workshop_issues')->value('id').'/confirm')->assertSessionHasNoErrors();
    app(RecordKneading::class)->handle(prodUser('boulanger'), prodWarehouse('E05'), [new MaterialInput(prodSku('MP-0001'), '60')], [prodSku('PF-0001') => 500]);

    $this->artisan('production:check-consumption')->assertSuccessful();
    $this->artisan('production:check-consumption')->assertSuccessful();
    expect(DB::table('alerts')->sole())->type->toBe('consumption_gap')->subject_type->toBe('workshop_day')
        ->detail->toContain('Farine de blé type 55 : sorti 100 kg, consommé 60 kg, écart 40 kg');

    // Sans activité, aucun écart.
    $this->artisan('production:check-consumption --date=2026-01-15')->expectsOutputToContain('0 alerte')->assertSuccessful();
});

it('ouvre chaque écran au bon rôle, sans montant ni alerte pour les opérateurs', function () {
    $batch = prodKnead(['PF-0001' => 300]);                                          // sous le seuil : une alerte existe
    $baker = ['/production/materials', '/production/kneading', '/production/todo', '/production/stock', '/production/my-batches', '/production/scraps', '/production/yields', "/production/batches/{$batch}"];
    $oven = ['/production/oven', '/production/dispatch', '/production/my-batches', '/production/scraps', "/production/batches/{$batch}"];
    $pastry = ['/production/run', '/production/expiries', '/production/stock', '/production/todo', '/production/dispatch', '/production/scraps'];
    $manager = ['/production', "/production/batches/{$batch}", '/production/targets', '/production/orders', '/production/requests'];
    $view = ['/production', "/production/batches/{$batch}"];
    $allowed = [
        'boulanger' => $baker, 'patissiere' => ['/production/materials', ...$pastry], 'magasinier.central' => ['/stocks/issues'],
        'directeur' => [...$manager, '/stocks/issues'], 'gerant.site1' => [...$view, '/stocks/issues', '/production/arrivals'],
        'caissiere' => ['/production/orders'], 'achats' => [], 'enfourneur' => $oven, 'responsable.production' => $manager, 'agent.site3' => ['/production/arrivals'],
        'gerant' => ['/production', '/stocks/issues', '/production/arrivals'],                                                 // autre site
    ];
    $forbidden = [...MoneyGuard::FIELDS, 'amount', 'low_yield', 'high_scrap', 'minimum', 'expected', 'alerts', 'thresholds'];
    foreach ($allowed as $name => $urls) {
        prodAs($name);
        foreach (array_unique([...$baker, ...$oven, ...$pastry, ...$manager, '/production/arrivals', '/stocks/issues']) as $url) {
            $response = $this->get($url);
            if (! in_array($url, $urls, true)) {
                expect($response->status())->toBeIn([403, 404], "{$name} {$url}");

                continue;
            }
            $response->assertOk();
            // Le responsable de production lit les dépassements de seuil.
            if (! in_array($name, ['directeur', 'responsable.production'], true)) {
                $response->assertInertia(function (Assert $page) use ($forbidden, $name, $url) {
                    $props = array_filter($page->toArray()['props'], fn ($v) => $v !== null);
                    unset($props['reasons']);                                         // motifs de rebut : value / label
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
    prodOven($batch);
    prodBake($batch, [['id' => prodLine($batch), 'good' => 399, 'scraps' => [prodScrap(1)]]]);
    $url = "/production/batches/{$batch}/scraps/".DB::table('production_scraps')->value('id').'/photo';

    foreach (['boulanger' => 200, 'directeur' => 200, 'gerant.site1' => 200, 'enfourneur' => 200, 'responsable.production' => 200, 'gerant' => 404, 'patissiere' => 404, 'caissiere' => 404] as $name => $status) {
        prodAs($name);
        $this->get($url)->assertStatus($status);
    }
});

it('propose le lot de la date limite la plus proche pour une sortie, et le suit jusqu’à l’atelier (US-23)', function () {
    app(RecordStockMovement::class)->handle(prodUser('directeur'), [new MovementLine(prodWarehouse('E02'), prodSku('MP-0002'), MovementType::In, '10', lots: [
        ['lot_number' => 'B', 'expires_on' => '2099-02-01', 'quantity' => '5'], ['lot_number' => 'A', 'expires_on' => '2099-01-01', 'quantity' => '5'],
    ])]);
    $lot = fn (string $number) => (string) DB::table('stock_lots')->where('lot_number', $number)->where('warehouse_id', prodWarehouse('E02'))->value('id');
    $left = fn (string $suffix) => DB::table('stock_lots')->where('warehouse_id', prodWarehouse($suffix))->orderBy('lot_number')->pluck('quantity', 'lot_number')->all();
    $issue = fn (array $line) => $this->post('/stocks/issues', [
        'from_warehouse_id' => prodWarehouse('E02'), 'workshop_id' => prodWarehouse('E05'), 'lines' => [$line + ['product_id' => prodSku('MP-0002'), 'quantity' => '2', 'unit' => 'stock']],
    ]);
    $confirm = function () {
        prodAs('boulanger');
        $this->post('/production/materials/'.DB::table('workshop_issues')->where('status', 'issued')->value('id').'/confirm')->assertSessionHasNoErrors();
    };

    prodAs('magasinier.central');
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->where('form.lots.'.prodWarehouse('E02').'.'.prodSku('MP-0002').'.0.lot_number', 'A'));
    $issue([])->assertSessionHasNoErrors();
    $this->get('/stocks/issues')->assertInertia(fn (Assert $p) => $p->where('issues.0.lines.0.lot_number', 'A')->where('issues.0.lines.0.expires_on', '2099-01-01'));
    $confirm();
    expect($left('E02'))->toBe(['A' => '3.000', 'B' => '5.000'])->and($left('E05'))->toBe(['A' => '2.000']);

    prodAs('magasinier.central');
    $issue(['lot_id' => $lot('B')])->assertSessionHasNoErrors();
    $confirm();
    expect($left('E02'))->toBe(['A' => '3.000', 'B' => '3.000'])->and($left('E05'))->toBe(['A' => '2.000', 'B' => '2.000']);

    // Lot périmé : refusé à l'émission, puis à la confirmation s'il se périme entre-temps.
    prodAs('magasinier.central');
    $issue(['lot_id' => $lot('A')])->assertSessionHasNoErrors();
    DB::table('stock_lots')->where('id', $lot('A'))->update(['expires_on' => '2020-01-01']);
    $issue(['lot_id' => $lot('A')])->assertSessionHasErrors('action');
    prodAs('boulanger');
    $this->post('/production/materials/'.DB::table('workshop_issues')->where('status', 'issued')->value('id').'/confirm')->assertSessionHasErrors('action');
    expect($left('E02'))->toBe(['A' => '3.000', 'B' => '3.000']);

    // Sortie manuelle d'un lot choisi.
    prodAs('magasinier.central');
    $this->post('/stocks/movements', ['warehouse_id' => prodWarehouse('E02'), 'type' => 'out', 'reason' => 'Perte', 'lines' => [
        ['product_id' => prodSku('MP-0002'), 'quantity' => '1', 'unit' => 'stock', 'lot_id' => $lot('B')],
    ]])->assertSessionHasNoErrors();
    expect($left('E02'))->toBe(['A' => '3.000', 'B' => '2.000']);
});

it('signale le soir les lots en stock à J-2 et J-1, à la direction et au gérant du site', function () {
    prodGrantDairy();
    prodStock('E07', ['MP-0004' => '10']);
    prodAs('patissiere');
    $this->post('/production/run', [
        'workshop_id' => prodWarehouse('E07'), 'materials' => [['product_id' => prodSku('MP-0004'), 'quantity' => '1', 'unit' => 'stock']],
        'products' => [['product_id' => prodSku('PF-0011'), 'good' => 60]],
    ])->assertSessionHasNoErrors();
    prodStore((string) DB::table('production_batches')->value('id'), 'patissiere');
    $lot = DB::table('stock_lots')->sole();
    $batch = DB::table('production_batches')->sole();
    expect($lot->lot_number)->toBe($batch->number)->and($lot->expires_on)->toBe($batch->expires_on)->and($lot->quantity)->toBe('60.000');
    DB::table('alerts')->delete();

    // Reprise des lots existants par la migration : à l'époque, le stock entrait au nom du lot.
    DB::table('stock_movements')->where('reference_type', 'production_dispatch')->update(['reference_type' => 'production_batch', 'reference_id' => $batch->id]);
    DB::table('stock_lots')->delete();
    DB::statement('ALTER TABLE stock_transfers ADD COLUMN to_warehouse_id uuid');      // schéma de l'époque
    $migration = require base_path('app/Modules/Inventory/Database/migrations/2026_12_08_500000_stock_lots_and_expiry_alerts.php');
    (new ReflectionMethod($migration, 'backfill'))->invoke($migration);
    expect(DB::table('stock_lots')->sole())->lot_number->toBe($batch->number)->quantity->toBe('60.000');

    $evening = fn (int $days) => $this->artisan('production:check-consumption', ['--date' => Carbon\CarbonImmutable::parse($lot->expires_on)->subDays($days)->format('Y-m-d')])->assertSuccessful()->run();
    $types = fn () => DB::table('alerts')->where('subject_type', 'stock_lot')->orderBy('number')->pluck('type')->all();
    $evening(3);
    expect($types())->toBe([]);
    $evening(2);
    $evening(2);
    expect($types())->toBe(['expiry_j2'])
        ->and(DB::table('alerts')->where('type', 'expiry_j2')->value('detail'))->toContain('60 ', '(J-2)', 'SITE-01-E04');
    $evening(1);
    expect($types())->toBe(['expiry_j2', 'expiry_j1']);

    prodAs('directeur');
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->where('can.manage', true)->where('alerts.0.type_label', 'Péremption demain'));
    prodAs('gerant.site1');
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->where('can.manage', false)->has('alerts', 2));
    $this->get('/home')->assertInertia(fn (Assert $p) => $p->where('openExpiries', 2));
    $this->post('/alerts/'.DB::table('alerts')->where('type', 'expiry_j1')->value('id').'/take')->assertForbidden();
    prodAs('gerant');                                                                // autre site
    $this->get('/alerts')->assertInertia(fn (Assert $p) => $p->has('alerts', 0));

    // Lot épuisé : plus d'alerte.
    DB::table('alerts')->where('subject_type', 'stock_lot')->delete();
    app(RecordStockMovement::class)->handle(prodUser('directeur'), [new MovementLine(prodWarehouse('E04'), prodSku('PF-0011'), MovementType::Out, '60')]);
    $evening(1);
    expect($types())->toBe([]);
});
