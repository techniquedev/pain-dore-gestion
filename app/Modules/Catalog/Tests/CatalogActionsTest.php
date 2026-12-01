<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\Actions\ChangeProductPrice;
use App\Modules\Catalog\Application\Actions\ChangeReferenceCost;
use App\Modules\Catalog\Application\Actions\CreateCategory;
use App\Modules\Catalog\Application\Actions\CreateRecipeVersion;
use App\Modules\Catalog\Application\Actions\UpdateProduct;
use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Catalog\Application\Data\ProductUpdateData;
use App\Modules\Catalog\Application\Data\RecipeData;
use App\Modules\Catalog\Database\Seeders\DemoSeeder;
use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** Catalogue de la maquette + un directeur et une caissière. */
function catalogFixture(): array
{
    $f = Fixtures::bakery();
    (new DemoSeeder)->run();

    return $f;
}

function productId(string $sku): string
{
    return (string) Id::fromBytes(DB::table('products')->where('sku', $sku)->value('id'));
}

function unitId(string $code): string
{
    return (string) Id::fromBytes(DB::table('units')->where('code', $code)->value('id'));
}

/** @return array<string, mixed> */
function finished(string $sku): array
{
    return collect(app(CatalogQueries::class)->finishedProducts())->firstWhere('sku', $sku);
}

it('calcule le coût de revient des produits de la maquette depuis leurs fiches', function () {
    catalogFixture();

    expect(finished('PF-01'))->toMatchArray(['retail_price' => 150, 'wholesale_price' => 130, 'recipe_code' => 'R-BOUL-01', 'cost' => 57])
        ->and(finished('PF-02')['cost'])->toBe(38)
        ->and(finished('PF-03')['cost'])->toBe(19)
        ->and(finished('PF-04')['cost'])->toBe(44)
        ->and(finished('PF-05')['cost'])->toBe(140)
        ->and(finished('PF-11')['cost'])->toBe(78)
        ->and(finished('PF-09'))->toMatchArray(['wholesale_price' => null, 'recipe_code' => null, 'cost' => null]);

    $recipe = app(CatalogQueries::class)->recipe('R-BOUL-01');
    expect($recipe['eps'])->toBe('547.95')
        ->and($recipe['batch_cost'])->toBe(30540)
        ->and(collect($recipe['products'])->pluck('expected_pieces', 'sku')->all())
        ->toBe(['PF-01' => '533', 'PF-02' => '800', 'PF-03' => '1600', 'PF-04' => '695']);
});

it('recalcule le coût de revient quand le coût de référence d’une matière change', function () {
    $f = catalogFixture();

    app(ChangeReferenceCost::class)->handle($f['admin'], productId('MP-01'), 30000);

    // 30 540 + 1 500 = 32 040 F par sac ; × 150 g ÷ 80 000 g = 60,075
    expect(finished('PF-01')['cost'])->toBe(60)
        ->and(DB::table('product_costs')->where('product_id', Id::toBytes(productId('MP-01')))->count())->toBe(2)
        ->and(DB::table('product_costs')->where('product_id', Id::toBytes(productId('MP-01')))->whereNull('valid_to')->value('amount'))->toBe(30000);
});

it('historise les prix détail et gros sans jamais les modifier', function () {
    $f = catalogFixture();
    $id = productId('PF-01');

    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Retail, 175);
    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Retail, 180);
    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Wholesale, null);

    $retail = DB::table('product_prices')->where('product_id', Id::toBytes($id))->where('price_type', 'retail')->orderBy('valid_from')->get();
    expect($retail->pluck('amount')->all())->toBe([150, 175, 180])
        ->and($retail->whereNull('valid_to')->pluck('amount')->all())->toBe([180])
        ->and(finished('PF-01'))->toMatchArray(['retail_price' => 180, 'wholesale_price' => null])
        ->and(app(CatalogQueries::class)->product($id)['history'])->toHaveCount(4)
        ->and(DB::table('audit_logs')->where('action', 'catalog.price.changed')->count())->toBe(3);
});

it('réserve les prix et coûts à la direction', function () {
    $f = catalogFixture();

    expect(fn () => app(ChangeProductPrice::class)->handle($f['cashier'], productId('PF-01'), PriceType::Retail, 175))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeReferenceCost::class)->handle($f['cashier'], productId('MP-01'), 1))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeProductPrice::class)->handle($f['admin'], productId('MP-01'), PriceType::Retail, 175))->toThrow(BusinessRuleViolation::class, 'produits finis')
        ->and(fn () => app(ChangeProductPrice::class)->handle($f['admin'], productId('PF-01'), PriceType::Retail, 150))->toThrow(BusinessRuleViolation::class, 'inchangé');
});

it('modifie une fiche produit avec verrouillage optimiste', function () {
    $f = catalogFixture();
    $id = productId('MP-02');
    $version = (int) DB::table('products')->where('id', Id::toBytes($id))->value('version');
    $data = fn (int $v, string $min) => new ProductUpdateData($v, 'Levure sèche', null, purchaseUnitId: unitId('CRT-LEV'), minimum: $min);

    app(UpdateProduct::class)->handle($f['admin'], $id, $data($version, '25'));
    expect(DB::table('products')->where('id', Id::toBytes($id))->first())
        ->name->toBe('Levure sèche')->alert_threshold->toBe('25.000')->version->toBe($version + 1);

    // Un second écran ouvert avant la modification envoie l'ancienne version.
    expect(fn () => app(UpdateProduct::class)->handle($f['admin'], $id, $data($version, '30')))
        ->toThrow(BusinessRuleViolation::class, 'Ce produit a été modifié entre-temps, rechargez la page.');
    expect(DB::table('products')->where('id', Id::toBytes($id))->value('alert_threshold'))->toBe('25.000');
});

it('refuse une unité d’achat non convertible et une modification sans permission', function () {
    $f = catalogFixture();
    $id = productId('MP-01');
    $version = (int) DB::table('products')->where('id', Id::toBytes($id))->value('version');

    expect(fn () => app(UpdateProduct::class)->handle($f['admin'], $id, new ProductUpdateData($version, 'Farine', null, purchaseUnitId: unitId('PLT30'))))
        ->toThrow(BusinessRuleViolation::class, 'ne se convertit pas')
        ->and(fn () => app(UpdateProduct::class)->handle($f['cashier'], $id, new ProductUpdateData($version, 'Farine', null)))
        ->toThrow(AuthorizationException::class);
});

it('ajoute une catégorie sans doublon', function () {
    $f = catalogFixture();

    app(CreateCategory::class)->handle($f['admin'], 'Traiteur');

    expect(DB::table('product_categories')->where('name', 'Traiteur')->value('kind'))->toBe('finished')
        ->and(fn () => app(CreateCategory::class)->handle($f['admin'], 'traiteur'))->toThrow(BusinessRuleViolation::class, 'existe déjà')
        ->and(fn () => app(CreateCategory::class)->handle($f['cashier'], 'Snacks'))->toThrow(AuthorizationException::class);
});

it('versionne les fiches techniques : la version précédente reste consultable', function () {
    $f = catalogFixture();
    $lines = [
        ['ingredient_id' => productId('MP-05'), 'quantity' => '1.5', 'unit_id' => unitId('kg')],
        ['ingredient_id' => productId('MP-04'), 'quantity' => '2', 'unit_id' => unitId('kg')],
        ['ingredient_id' => productId('MP-10'), 'quantity' => '100', 'unit_id' => unitId('pc')],
    ];

    $created = app(CreateRecipeVersion::class)->handle($f['admin'], new RecipeData('r-yao-01', 'Yaourt vanille plus sucré', 'standard', '1 cuve (100 pots)', $lines, expectedPieces: '100'));

    expect($created['revision'])->toBe(2)
        ->and(app(CatalogQueries::class)->recipe('R-YAO-01')['name'])->toBe('Yaourt vanille plus sucré')
        ->and(app(CatalogQueries::class)->recipe('R-YAO-01', 1)['name'])->toBe('Yaourt vanille')
        ->and(app(CatalogQueries::class)->recipe('R-YAO-01', 1)['is_latest'])->toBeFalse()
        ->and(count(app(CatalogQueries::class)->recipe('R-YAO-01', 1)['lines']))->toBe(4)
        ->and(finished('PF-11')['cost'])->toBe(81)                  // 4 320 + 1 280 + 2 500 = 8 100 / 100
        ->and(DB::table('audit_logs')->where('action', 'catalog.recipe.version_created')->count())->toBe(1);
});

it('applique RG-01 : une recette EPS donne au moins 400 EPS par sac', function () {
    $f = catalogFixture();
    $lines = [['ingredient_id' => productId('MP-01'), 'quantity' => '1', 'unit_id' => unitId('SAC50')]];
    $eps = fn (string $dough) => new RecipeData('R-BOUL-02', 'Pain de mie', 'eps', '1 sac de farine (50 kg)', $lines, doughWeightGrams: $dough);

    expect(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $eps('58000')))
        ->toThrow(BusinessRuleViolation::class, 'sous le minimum de 400');

    $created = app(CreateRecipeVersion::class)->handle($f['admin'], $eps('58400'));
    expect($created['revision'])->toBe(1)
        ->and(app(CatalogQueries::class)->recipe('R-BOUL-02')['eps'])->toBe('400');
});

it('refuse une fiche invalide : unité incompatible, matière en double, sans permission', function () {
    $f = catalogFixture();
    $flour = productId('MP-01');
    $recipe = fn (array $lines) => new RecipeData('R-TEST-01', 'Test', 'standard', '1 fournée', $lines, expectedPieces: '10');

    expect(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $recipe([['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('L')]])))
        ->toThrow(BusinessRuleViolation::class, 'ne se convertit pas')
        ->and(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $recipe([
            ['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('kg')],
            ['ingredient_id' => $flour, 'quantity' => '2', 'unit_id' => unitId('kg')],
        ])))->toThrow(BusinessRuleViolation::class, 'deux fois')
        ->and(fn () => app(CreateRecipeVersion::class)->handle($f['cashier'], $recipe([['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('kg')]])))
        ->toThrow(AuthorizationException::class);
    expect(DB::table('recipes')->where('code', 'R-TEST-01')->exists())->toBeFalse();
});
