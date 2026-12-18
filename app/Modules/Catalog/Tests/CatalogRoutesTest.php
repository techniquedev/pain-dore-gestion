<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function catalogRoutesFixture(): array
{
    $f = Fixtures::bakery();
    Fixtures::central();
    (new DemoSeeder)->run();
    $f['pf01'] = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');
    $f['mp01'] = (string) DB::table('products')->where('sku', 'MP-0001')->value('id');

    return $f;
}

function actAs(string $userId): void
{
    test()->actingAs(User::query()->findOrFail($userId));
}

it('redirige les visiteurs et refuse la caissière sur chaque écran du catalogue', function () {
    $f = catalogRoutesFixture();
    $pages = ['/admin/products', "/admin/products/{$f['pf01']}", '/admin/recipes/REC-0001', '/admin/recipes/create', '/admin/recipes/REC-0001/new-version'];

    foreach ($pages as $url) {
        $this->get($url)->assertRedirect('/login');
    }
    actAs($f['cashier']);
    foreach ($pages as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->put("/admin/products/{$f['pf01']}", ['version' => 1, 'name' => 'X'])->assertForbidden();
    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'retail', 'amount' => 10])->assertForbidden();
    $this->post("/admin/products/{$f['mp01']}/reference-cost", ['amount' => 10])->assertForbidden();
    $this->post('/admin/categories', ['name' => 'X'])->assertForbidden();
    $this->post('/admin/recipes', ['name' => 'X'])->assertForbidden();
});

it('affiche Produits & tarifs avec les colonnes de la maquette', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get('/admin/products')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/products/index')
        ->where('tab', 'finished')
        ->has('products', 16)
        ->where('products.0.sku', 'PF-0001')
        ->where('products.0.format', '150 g')
        ->where('products.0.category', 'Boulangerie')
        ->where('products.0.retail_price', 150)
        ->where('products.0.wholesale_price', 130)
        ->where('products.0.recipe_label', 'REC-0001 (EPS) · Pain standard (EPS)')
        ->where('products.0.cost', 57)
        ->where('can.price', true));

    $this->get('/admin/products?tab=raw')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'raw')
        ->where('materials.0.sku', 'MP-0001')
        ->where('materials.0.purchase_unit_label', 'Sac de 50 kg')
        ->where('materials.0.purchase_factor', '50')
        ->where('materials.0.minimum_purchase', '10')
        ->where('materials.0.reference_cost', 28500));
});

it('ouvre le catalogue en lecture au gérant, sans aucun montant', function () {
    $f = catalogRoutesFixture();
    actAs(Fixtures::user('manager', $f['site']));

    $this->get('/admin/products')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.price', false)->where('can.update', false)
        ->missing('products.0.retail_price')->missing('products.0.wholesale_price')->missing('products.0.cost')->missing('materials.0.reference_cost'));
    $this->get('/admin/recipes/REC-0001')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->missing('recipe.batch_cost')->missing('recipe.lines.0.line_cost')->missing('recipe.lines.0.reference_cost')->missing('recipe.products.0.cost'));
    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'retail', 'amount' => 10])->assertForbidden();
});

it('modifie un produit, ses prix et le coût de référence d’une matière', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get("/admin/products/{$f['pf01']}")->assertInertia(fn (Assert $page) => $page
        ->component('admin/products/show')->where('product.sku', 'PF-0001')->has('product.price_history', 2));

    $this->put("/admin/products/{$f['pf01']}", ['version' => 1, 'name' => 'Pain standard 150', 'confirm_similar' => 1, 'format' => '150 g', 'unit_weight_grams' => '150', 'recipe_code' => 'REC-0001', 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Produit enregistré.');
    $this->from("/admin/products/{$f['pf01']}")->put("/admin/products/{$f['pf01']}", ['version' => 1, 'name' => 'Conflit', 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry'])
        ->assertSessionHasErrors(['action' => 'Ce produit a été modifié entre-temps, rechargez la page.']);

    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'retail', 'amount' => 160])->assertSessionHas('success', 'Prix détail enregistré.');
    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'wholesale', 'amount' => ''])->assertSessionHas('success', 'Prix gros enregistré.');
    $this->post("/admin/products/{$f['mp01']}/reference-cost", ['amount' => 29000])->assertSessionHas('success', 'Coût de référence enregistré.');
    $this->post("/admin/products/{$f['mp01']}/reference-cost", ['amount' => ''])->assertSessionHasErrors('amount');
    $this->post('/admin/categories', ['name' => 'Traiteur'])->assertSessionHas('success', 'Catégorie ajoutée.');

    expect(DB::table('products')->where('sku', 'PF-0001')->value('name'))->toBe('Pain standard 150');
});

it('consulte une fiche technique et en crée une nouvelle version', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get('/admin/recipes/REC-0001')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/recipes/show')->where('recipe.eps', '547.95')->has('recipe.lines', 5)->has('recipe.products', 4));
    $this->get('/admin/recipes/REC-0001/new-version')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/recipes/form')->where('recipe.code', 'REC-0001'));
    $this->get('/admin/recipes/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/recipes/form')->where('recipe', null));
    $this->get('/admin/recipes/R-INCONNU')->assertNotFound();

    $kg = (string) DB::table('units')->where('code', 'kg')->value('id');
    $this->post('/admin/recipes', [
        'code' => 'REC-0001', 'name' => 'Pain standard (EPS)', 'kind' => 'eps', 'batch_label' => '1 sac de farine (50 kg)',
        'dough_weight_grams' => '82000', 'lines' => [['ingredient_id' => $f['mp01'], 'quantity' => '50', 'unit_id' => $kg]],
    ])->assertRedirect('/admin/recipes/REC-0001')->assertSessionHas('success', 'Version 2 enregistrée.');

    $this->post('/admin/recipes', ['name' => 'X', 'kind' => 'standard', 'batch_label' => 'x', 'lines' => []])
        ->assertSessionHasErrors(['expected_pieces', 'lines']);
});

it('laisse le magasinier général créer et modifier un produit, sans aucun montant saisi ni affiché', function () {
    Storage::fake();
    $f = catalogRoutesFixture();
    actAs(Fixtures::user('central_storekeeper', $f['site']));
    $kg = (string) DB::table('units')->where('code', 'kg')->value('id');
    $payload = ['type' => 'raw', 'name' => 'Cacao', 'confirm_similar' => 1, 'stock_unit_id' => $kg, 'minimum' => '5', 'is_perishable' => '1', 'locations' => ['bakery_pastry', 'dairy'], 'main_location' => 'dairy'];

    $this->post('/admin/products', $payload + ['reference_cost' => 5000])->assertSessionHasErrors('reference_cost');
    $this->post('/admin/products', $payload + ['photo' => UploadedFile::fake()->image('cacao.jpg')])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Produit MP-0013 créé.');
    $product = DB::table('products')->where('sku', 'MP-0013')->first();

    $this->get("/admin/products/{$product->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.update', true)->where('can.price', false)->where('product.has_photo', true)
        ->missing('product.reference_cost')->missing('product.price_history'));
    $this->get("/admin/products/{$product->id}/photo")->assertOk();
    $this->put("/admin/products/{$product->id}", ['version' => 1, 'name' => 'Cacao amer', 'confirm_similar' => 1, 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry'])->assertSessionHas('success', 'Produit enregistré.');
    $this->post("/admin/products/{$product->id}/reference-cost", ['amount' => 10])->assertForbidden();
    expect(DB::table('products')->where('sku', 'MP-0013')->first())->name->toBe('Cacao amer')->photo_path->toBe($product->photo_path);
});

it('crée un produit fini avec ses prix pour la direction ; un code envoyé est ignoré', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);
    $pc = (string) DB::table('units')->where('code', 'pc')->value('id');

    $this->post('/admin/products', ['type' => 'finished', 'code' => 'X', 'sku' => 'X', 'name' => 'Brioche', 'stock_unit_id' => $pc, 'locations' => ['bakery_pastry'], 'main_location' => 'bakery_pastry', 'retail_price' => 500, 'wholesale_price' => 450])
        ->assertSessionHas('success', 'Produit PF-0017 créé.');
    $this->post('/admin/products', ['type' => 'finished', 'name' => '', 'stock_unit_id' => $pc])->assertSessionHasErrors('name');
});

it('demande au moins un emplacement autorisé et un emplacement principal parmi eux', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);
    $kg = (string) DB::table('units')->where('code', 'kg')->value('id');
    $post = fn (array $locations) => $this->post('/admin/products', ['type' => 'raw', 'name' => 'Arôme fraise', 'confirm_similar' => 1, 'stock_unit_id' => $kg] + $locations);

    $post([])->assertSessionHasErrors(['locations', 'main_location']);
    $post(['locations' => [], 'main_location' => 'dairy'])->assertSessionHasErrors('locations');
    $post(['locations' => ['cave'], 'main_location' => 'cave'])->assertSessionHasErrors();
    $post(['locations' => ['dairy']])->assertSessionHasErrors('main_location');
    $post(['locations' => ['dairy'], 'main_location' => 'grocery'])->assertSessionHasErrors();
    expect(DB::table('products')->where('name', 'Arôme fraise')->exists())->toBeFalse();

    $post(['locations' => ['bakery_pastry', 'grocery', 'dairy'], 'main_location' => 'dairy'])->assertSessionHasNoErrors();
    $id = (string) DB::table('products')->where('name', 'Arôme fraise')->value('id');
    $this->get("/admin/products/{$id}")->assertInertia(fn (Assert $page) => $page
        ->where('product.locations', ['bakery_pastry', 'grocery', 'dairy'])->where('product.main_location', 'dairy'));
});

it('refuse de retirer un emplacement où il reste du stock', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);
    $now = now('UTC');
    $warehouse = Id::generate();
    DB::table('warehouses')->insert(['id' => $warehouse, 'site_id' => $f['site'], 'code' => 'SITE-90-E05', 'name' => 'Boulangerie-Pâtisserie', 'type' => 'bakery_pastry', 'created_at' => $now, 'updated_at' => $now]);
    $level = Id::generate();
    DB::table('stock_levels')->insert(['id' => $level, 'site_id' => $f['site'], 'warehouse_id' => $warehouse, 'product_id' => $f['mp01'], 'quantity' => '2', 'created_at' => $now, 'updated_at' => $now]);
    $move = fn () => $this->put("/admin/products/{$f['mp01']}", [
        'version' => DB::table('products')->where('id', $f['mp01'])->value('version'), 'name' => 'Farine de blé type 55', 'locations' => ['grocery'], 'main_location' => 'grocery',
    ]);

    $move()->assertSessionHasErrors(['action' => 'Impossible de retirer « Boulangerie-Pâtisserie » : il y reste du stock, ou une livraison y est attendue.']);
    DB::table('stock_levels')->where('id', $level)->update(['quantity' => '0']);
    $move()->assertSessionHasNoErrors();
    expect(DB::table('products')->where('id', $f['mp01'])->value('main_location'))->toBe('grocery');
});
