<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Application\Actions\CreateCategory;
use App\Modules\Catalog\Application\Actions\CreateProduct;
use App\Modules\Catalog\Application\Data\ProductData;
use App\Modules\Catalog\Application\Data\ProductSheet;
use App\Modules\Catalog\Database\Seeders\DemoSeeder;
use App\Modules\Catalog\Domain\ProductName;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** Catalogue de la démo, connecté en direction ; « storekeeper » est le magasinier général. */
function removalFixture(): array
{
    $f = Fixtures::bakery();
    Fixtures::central();
    (new DemoSeeder)->run();
    $f['storekeeper'] = Fixtures::user('central_storekeeper', $f['site']);
    removalAs($f['admin']);

    return $f;
}

function removalAs(string $userId): void
{
    test()->actingAs(User::query()->findOrFail($userId));
}

function removalProduct(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

/** Crée une matière par l'écran. */
function removalCreate(string $name, array $more = [])
{
    return test()->post('/admin/products', $more + ['type' => 'raw', 'name' => $name, 'stock_unit_id' => (string) DB::table('units')->where('code', 'kg')->value('id'),
        'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry']);
}

it('compare les noms sans majuscules, accents ni espaces en trop', function (string $a, string $b, bool $similar) {
    expect(ProductName::similarity($a, $b) > 0)->toBe($similar)->and(ProductName::similarity($b, $a) > 0)->toBe($similar);
})->with([
    'identique' => ['  ŒUFS   Frais ', 'œufs frais', true],
    'contenu' => ['Beurre', 'Margarine / beurre', true],
    'mots communs' => ['Farine complète', 'Farine de blé type 55', true],
    'pluriel' => ['Pépite de chocolat', 'Gros pépites noires', true],
    'milieu d’un mot' => ['Eau', 'Gâteau moyen', false],
    'mot de liaison seul' => ['Riz pour dessert', 'Boîte pour traiteur', false],
    'rien en commun' => ['Beurre', 'Sel alimentaire', false],
]);

it('demande une confirmation pour un nom proche et refuse un nom identique à un article actif', function () {
    removalFixture();

    removalCreate('Levure')->assertSessionHasErrors(['similar' => 'Un article proche existe déjà : Levure boulangère, MP-0002']);
    expect(DB::table('products')->where('name', 'Levure')->exists())->toBeFalse();
    removalCreate('Levure', ['confirm_similar' => 1])->assertSessionHasNoErrors();
    removalCreate('Vinaigre')->assertSessionHasNoErrors();

    // Même confirmé, même d'un autre type.
    $refused = ['action' => 'Un article actif porte déjà ce nom : Œufs frais, MP-0006.'];
    removalCreate(' OEUFS  frais', ['confirm_similar' => 1])->assertSessionHasErrors($refused);
    removalCreate('oeufs frais')->assertSessionHasErrors($refused);
    removalCreate('CROISSANT', ['confirm_similar' => 1])->assertSessionHasErrors('action');
});

it('contrôle le nom au renommage seulement', function () {
    removalFixture();
    $save = fn (string $sku, string $name, array $more = []) => $this->put('/admin/products/'.removalProduct($sku), $more + [
        'version' => DB::table('products')->where('sku', $sku)->value('version'), 'name' => $name, 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry',
    ]);

    // Les « Pain standard » de la démo portent le même nom : leurs fiches restent modifiables.
    $save('PF-0002', 'Pain standard', ['description' => '100 g'])->assertSessionHasNoErrors();
    $save('MP-0003', 'Sucre fin')->assertSessionHasErrors('similar');
    $save('MP-0003', 'Sucre fin', ['confirm_similar' => 1])->assertSessionHasNoErrors();
    $save('MP-0003', 'Sucre en poudre', ['confirm_similar' => 1])->assertSessionHasErrors(['action' => 'Un article actif porte déjà ce nom : Sucre en poudre, MP-0004.']);
});

it('propose des emplacements par catégorie', function () {
    $f = removalFixture();
    app(CreateCategory::class)->handle($f['admin'], 'Desserts lactés', line: 'dairy');
    $this->post('/admin/categories', ['name' => 'Épicerie', 'kind' => 'raw', 'locations' => ['dairy', 'grocery']])->assertSessionHasNoErrors();
    $this->post('/admin/categories', ['name' => 'Cave', 'locations' => ['cave']])->assertSessionHasErrors();
    $this->post('/admin/categories', ['name' => 'Vide', 'locations' => []])->assertSessionHasErrors('locations');

    $this->get('/admin/products')->assertInertia(fn (Assert $page) => $page->where('categories', function ($categories) {
        $proposed = collect($categories)->pluck('default_locations', 'name')->map(fn ($l) => collect($l)->all());

        return $proposed['Matières premières'] === ['bakery_pastry'] && $proposed['Yaourt'] === ['dairy']
            && $proposed['Desserts lactés'] === ['dairy'] && $proposed['Épicerie'] === ['grocery', 'dairy'];
    }));
});

it('supprime réellement un article jamais utilisé, sans réutiliser son code', function () {
    Storage::fake();
    $f = removalFixture();
    removalCreate('Vinaigre', ['reference_cost' => 900, 'photo' => UploadedFile::fake()->image('v.jpg')])->assertSessionHasNoErrors();
    $product = DB::table('products')->where('sku', 'MP-0013')->first();
    $now = now('UTC');
    DB::table('stock_minimums')->insert(['id' => Id::generate(), 'site_id' => $f['site'], 'product_id' => $product->id, 'quantity' => '5', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('stock_levels')->insert(['id' => Id::generate(), 'site_id' => $f['site'], 'warehouse_id' => $f['warehouse'], 'product_id' => $product->id, 'quantity' => '0', 'created_at' => $now, 'updated_at' => $now]);
    Storage::assertExists($product->photo_path);

    removalAs($f['storekeeper']);
    $this->delete("/admin/products/{$product->id}")->assertRedirect('/admin/products?tab=raw')->assertSessionHas('success', 'Article MP-0013 supprimé.');

    $audit = DB::table('audit_logs')->where('action', 'catalog.product.deleted')->first();
    expect(DB::table('products')->where('id', $product->id)->exists())->toBeFalse()
        ->and(DB::table('product_costs')->where('product_id', $product->id)->exists())->toBeFalse()
        ->and($audit)->entity_id->toBe($product->id)->user_id->toBe($f['storekeeper'])
        ->and(json_decode($audit->before, true))->toMatchArray(['sku' => 'MP-0013', 'name' => 'Vinaigre'])
        ->and(DB::table('sync_outbox')->where('entity_id', $product->id)->where('type', 'catalog.product.deleted')->exists())->toBeTrue();
    Storage::assertMissing($product->photo_path);
    removalCreate('Vinaigre')->assertSessionHas('success', 'Produit MP-0014 créé.');
});

it('refuse de supprimer un article utilisé, l’archive à la place, et seule la direction le réactive', function () {
    $f = removalFixture();
    $salt = removalProduct('MP-0003');   // cité par des recettes
    $version = (int) DB::table('products')->where('id', $salt)->value('version');
    removalAs($f['storekeeper']);

    $this->delete("/admin/products/{$salt}")->assertSessionHasErrors('in_use');
    expect(DB::table('products')->where('id', $salt)->value('is_active'))->toBeTrue();
    $this->post("/admin/products/{$salt}/archive")->assertSessionHas('success', 'Article MP-0003 archivé.');

    // Plus dans la liste du magasinier général ni dans les choix ; la fiche et l'historique restent.
    $this->get('/admin/products')->assertInertia(fn (Assert $page) => $page->where('can.delete', true)->where('can.restore', false)
        ->where('materials', fn ($rows) => ! collect($rows)->pluck('sku')->contains('MP-0003')));
    $this->get("/admin/products/{$salt}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('product.is_active', false));
    $this->put("/admin/products/{$salt}", ['version' => $version + 1, 'is_active' => 1, 'name' => 'Sel alimentaire', 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry'])
        ->assertSessionHasErrors('action');
    expect(collect(app(ProductLookup::class)->rawMaterials())->pluck('sku'))->not->toContain('MP-0003')
        ->and(DB::table('recipe_lines')->where('ingredient_id', $salt)->count())->toBe(2);
    $this->post("/admin/products/{$salt}/restore")->assertForbidden();

    removalAs($f['admin']);
    $this->get('/admin/recipes/create')->assertInertia(fn (Assert $page) => $page->where('materials', fn ($rows) => ! collect($rows)->pluck('sku')->contains('MP-0003')));
    $this->get('/admin/products')->assertInertia(fn (Assert $page) => $page->where('materials', fn ($rows) => collect($rows)->firstWhere('sku', 'MP-0003')['is_active'] === false));
    $this->post("/admin/products/{$salt}/restore")->assertSessionHas('success', 'Article MP-0003 réactivé.');
    expect(DB::table('products')->where('id', $salt)->value('is_active'))->toBeTrue()
        ->and(DB::table('audit_logs')->whereIn('action', ['catalog.product.archived', 'catalog.product.restored'])->count())->toBe(2);
});

it('signale un article archivé de même nom, et ne réactive pas un doublon', function () {
    $f = removalFixture();
    $salt = removalProduct('MP-0003');
    $this->post("/admin/products/{$salt}/archive")->assertSessionHasNoErrors();

    removalCreate('Sel alimentaire')->assertSessionHasErrors(['similar' => 'Un article proche existe déjà : Sel alimentaire, MP-0003 (archivé)']);
    removalCreate('Sel alimentaire', ['confirm_similar' => 1])->assertSessionHasNoErrors();
    $this->post("/admin/products/{$salt}/restore")->assertSessionHasErrors(['action' => 'Un article actif porte déjà ce nom : Sel alimentaire, MP-0013.']);

    // Même nom, autre format : les « Pain standard » se réactivent.
    $bread = removalProduct('PF-0002');
    $this->post("/admin/products/{$bread}/archive")->assertSessionHasNoErrors();
    $this->post("/admin/products/{$bread}/restore")->assertSessionHasNoErrors();
});

it('n’archive pas un article qui a encore du stock', function () {
    $f = removalFixture();
    $salt = removalProduct('MP-0003');
    $now = now('UTC');
    DB::table('stock_levels')->insert(['id' => Id::generate(), 'site_id' => $f['site'], 'warehouse_id' => $f['warehouse'], 'product_id' => $salt, 'quantity' => '2', 'created_at' => $now, 'updated_at' => $now]);

    $this->post("/admin/products/{$salt}/archive")->assertSessionHasErrors(['action' => 'Impossible d’archiver cet article pour le moment. Encore en cours : du stock.']);
    DB::table('stock_levels')->where('product_id', $salt)->update(['quantity' => '0']);
    $this->post("/admin/products/{$salt}/archive")->assertSessionHasNoErrors();
});

it('réserve suppression et archivage à la direction et au magasinier général', function (string $role) {
    $f = removalFixture();
    $salt = removalProduct('MP-0003');
    removalAs(Fixtures::user($role, $f['site']));

    $this->delete("/admin/products/{$salt}")->assertForbidden();
    $this->post("/admin/products/{$salt}/archive")->assertForbidden();
    $this->post("/admin/products/{$salt}/restore")->assertForbidden();
})->with(['manager', 'purchasing', 'cashier']);

it('connaît toutes les tables qui citent un article', function () {
    // Une nouvelle table doit être ajoutée à un ProductUsage, ou à ses réglages supprimés avec l'article.
    $known = [
        'product_costs', 'product_prices', 'recipe_lines', 'recipes', 'stock_minimums', 'stock_levels',
        'stock_movements', 'stock_lots', 'stock_count_lines', 'stock_transfer_lines', 'material_request_lines', 'workshop_issue_lines',
        'production_run_inputs', 'production_batch_lines', 'production_dispatch_lines', 'production_targets', 'production_order_lines', 'dairy_request_lines', 'sale_lines',
    ];
    $tables = DB::table('pg_constraint')->where('contype', 'f')->whereRaw("confrelid = 'products'::regclass")
        ->selectRaw('DISTINCT conrelid::regclass::text AS name')->pluck('name')->all();

    expect($tables)->toEqualCanonicalizing($known);
});

it('refuse deux articles actifs de même nom dans l’Action, sans passer par l’écran', function () {
    $f = removalFixture();
    $kg = (string) DB::table('units')->where('code', 'kg')->value('id');

    expect(fn () => app(CreateProduct::class)->handle($f['admin'], new ProductData('raw', $kg, new ProductSheet('SUCRE en poudre'))))
        ->toThrow(BusinessRuleViolation::class, 'porte déjà ce nom');
});
