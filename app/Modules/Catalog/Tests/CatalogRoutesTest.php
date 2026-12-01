<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function catalogRoutesFixture(): array
{
    $f = Fixtures::bakery();
    (new DemoSeeder)->run();
    $f['pf01'] = (string) Id::fromBytes(DB::table('products')->where('sku', 'PF-01')->value('id'));
    $f['mp01'] = (string) Id::fromBytes(DB::table('products')->where('sku', 'MP-01')->value('id'));

    return $f;
}

function actAs(string $userId): void
{
    test()->actingAs(User::query()->findOrFail($userId));
}

it('redirige les visiteurs et refuse la caissière sur chaque écran du catalogue', function () {
    $f = catalogRoutesFixture();
    $pages = ['/admin/products', "/admin/products/{$f['pf01']}", '/admin/recipes/R-BOUL-01', '/admin/recipes/create', '/admin/recipes/R-BOUL-01/new-version'];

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
    $this->post('/admin/recipes', ['code' => 'R-X'])->assertForbidden();
});

it('affiche Produits & tarifs avec les colonnes de la maquette', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get('/admin/products')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/products/index')
        ->where('tab', 'finished')
        ->has('products', 16)
        ->where('products.0.sku', 'PF-01')
        ->where('products.0.format', '150 g')
        ->where('products.0.category', 'Boulangerie')
        ->where('products.0.retail_price', 150)
        ->where('products.0.wholesale_price', 130)
        ->where('products.0.recipe_label', 'R-BOUL-01 (EPS) · Pain standard (EPS)')
        ->where('products.0.cost', 57)
        ->where('can.price', true));

    $this->get('/admin/products?tab=raw')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'raw')
        ->where('materials.1.sku', 'MP-01')                 // MP-01 après FAR-T55 de la fixture
        ->where('materials.1.purchase_unit_label', 'Sac de 50 kg')
        ->where('materials.1.purchase_factor', '50')
        ->where('materials.1.minimum_purchase', '10')
        ->where('materials.1.reference_cost', 28500));
});

it('ouvre le catalogue en lecture au contrôleur, sans droit de modifier les prix', function () {
    $f = catalogRoutesFixture();
    actAs(Fixtures::user('controller', $f['site']));

    $this->get('/admin/products')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.price', false)->where('can.update', false));
    $this->get('/admin/recipes/R-BOUL-01')->assertOk();
    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'retail', 'amount' => 10])->assertForbidden();
});

it('modifie un produit, ses prix et le coût de référence d’une matière', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get("/admin/products/{$f['pf01']}")->assertInertia(fn (Assert $page) => $page
        ->component('admin/products/show')->where('product.sku', 'PF-01')->has('product.history', 2));

    $this->put("/admin/products/{$f['pf01']}", ['version' => 1, 'name' => 'Pain standard 150', 'format' => '150 g', 'unit_weight_grams' => '150', 'recipe_code' => 'R-BOUL-01'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Produit enregistré.');
    $this->from("/admin/products/{$f['pf01']}")->put("/admin/products/{$f['pf01']}", ['version' => 1, 'name' => 'Conflit'])
        ->assertSessionHasErrors(['action' => 'Ce produit a été modifié entre-temps, rechargez la page.']);

    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'retail', 'amount' => 160])->assertSessionHas('success', 'Prix détail enregistré.');
    $this->post("/admin/products/{$f['pf01']}/prices", ['price_type' => 'wholesale', 'amount' => ''])->assertSessionHas('success', 'Prix gros enregistré.');
    $this->post("/admin/products/{$f['mp01']}/reference-cost", ['amount' => 29000])->assertSessionHas('success', 'Coût de référence enregistré.');
    $this->post("/admin/products/{$f['mp01']}/reference-cost", ['amount' => ''])->assertSessionHasErrors('amount');
    $this->post('/admin/categories', ['name' => 'Traiteur'])->assertSessionHas('success', 'Catégorie ajoutée.');

    expect(DB::table('products')->where('sku', 'PF-01')->value('name'))->toBe('Pain standard 150');
});

it('consulte une fiche technique et en crée une nouvelle version', function () {
    $f = catalogRoutesFixture();
    actAs($f['admin']);

    $this->get('/admin/recipes/R-BOUL-01')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/recipes/show')->where('recipe.eps', '547.95')->has('recipe.lines', 5)->has('recipe.products', 4));
    $this->get('/admin/recipes/R-BOUL-01/new-version')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/recipes/form')->where('recipe.code', 'R-BOUL-01'));
    $this->get('/admin/recipes/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/recipes/form')->where('recipe', null));
    $this->get('/admin/recipes/R-INCONNU')->assertNotFound();

    $kg = (string) Id::fromBytes(DB::table('units')->where('code', 'kg')->value('id'));
    $this->post('/admin/recipes', [
        'code' => 'R-BOUL-01', 'name' => 'Pain standard (EPS)', 'kind' => 'eps', 'batch_label' => '1 sac de farine (50 kg)',
        'dough_weight_grams' => '82000', 'lines' => [['ingredient_id' => $f['mp01'], 'quantity' => '50', 'unit_id' => $kg]],
    ])->assertRedirect('/admin/recipes/R-BOUL-01')->assertSessionHas('success', 'Version 2 enregistrée.');

    $this->post('/admin/recipes', ['code' => 'R-X', 'name' => 'X', 'kind' => 'standard', 'batch_label' => 'x', 'lines' => []])
        ->assertSessionHasErrors(['expected_pieces', 'lines']);
});
