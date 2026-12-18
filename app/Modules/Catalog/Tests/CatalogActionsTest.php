<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\Actions\ChangeProductPrice;
use App\Modules\Catalog\Application\Actions\ChangeReferenceCost;
use App\Modules\Catalog\Application\Actions\CreateCategory;
use App\Modules\Catalog\Application\Actions\CreateProduct;
use App\Modules\Catalog\Application\Actions\CreateRecipeVersion;
use App\Modules\Catalog\Application\Actions\UpdateProduct;
use App\Modules\Catalog\Application\CatalogQueries;
use App\Modules\Catalog\Application\Data\ProductData;
use App\Modules\Catalog\Application\Data\ProductSheet;
use App\Modules\Catalog\Application\Data\RecipeData;
use App\Modules\Catalog\Database\Seeders\DemoSeeder;
use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

/** Catalogue de la maquette + un directeur et une caissière. */
function catalogFixture(): array
{
    $f = Fixtures::bakery();
    Fixtures::central();
    (new DemoSeeder)->run();

    return $f;
}

function productId(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

function unitId(string $code): string
{
    return (string) DB::table('units')->where('code', $code)->value('id');
}

/** @return array<string, mixed> */
function finished(string $sku): array
{
    return collect(app(CatalogQueries::class)->finishedProducts())->firstWhere('sku', $sku);
}

it('calcule le coût de revient des produits de la maquette depuis leurs fiches', function () {
    catalogFixture();

    expect(finished('PF-0001'))->toMatchArray(['retail_price' => 150, 'wholesale_price' => 130, 'recipe_code' => 'REC-0001', 'cost' => 57])
        ->and(finished('PF-0002')['cost'])->toBe(38)
        ->and(finished('PF-0003')['cost'])->toBe(19)
        ->and(finished('PF-0004')['cost'])->toBe(44)
        ->and(finished('PF-0005')['cost'])->toBe(140)
        ->and(finished('PF-0011')['cost'])->toBe(78)
        ->and(finished('PF-0009'))->toMatchArray(['wholesale_price' => null, 'recipe_code' => null, 'cost' => null]);

    $recipe = app(CatalogQueries::class)->recipe('REC-0001');
    expect($recipe['eps'])->toBe('547.95')
        ->and($recipe['batch_cost'])->toBe(30540)
        ->and(collect($recipe['products'])->pluck('expected_pieces', 'sku')->all())
        ->toBe(['PF-0001' => '533', 'PF-0002' => '800', 'PF-0003' => '1600', 'PF-0004' => '695']);
});

it('recalcule le coût de revient quand le coût de référence d’une matière change', function () {
    $f = catalogFixture();

    app(ChangeReferenceCost::class)->handle($f['admin'], productId('MP-0001'), 30000);

    // 30 540 + 1 500 = 32 040 F par sac ; × 150 g ÷ 80 000 g = 60,075
    expect(finished('PF-0001')['cost'])->toBe(60)
        ->and(DB::table('product_costs')->where('product_id', productId('MP-0001'))->count())->toBe(2)
        ->and(DB::table('product_costs')->where('product_id', productId('MP-0001'))->whereNull('valid_to')->value('amount'))->toBe(30000);
});

it('historise les prix détail et gros sans jamais les modifier', function () {
    $f = catalogFixture();
    $id = productId('PF-0001');

    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Retail, 175);
    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Retail, 180);
    app(ChangeProductPrice::class)->handle($f['admin'], $id, PriceType::Wholesale, null);

    $retail = DB::table('product_prices')->where('product_id', $id)->where('price_type', 'retail')->orderBy('valid_from')->get();
    expect($retail->pluck('amount')->all())->toBe([150, 175, 180])
        ->and($retail->whereNull('valid_to')->pluck('amount')->all())->toBe([180])
        ->and(finished('PF-0001'))->toMatchArray(['retail_price' => 180, 'wholesale_price' => null])
        ->and(app(CatalogQueries::class)->product($id)['price_history'])->toHaveCount(4)
        ->and(DB::table('audit_logs')->where('action', 'catalog.price.changed')->count())->toBe(3);
});

it('réserve les prix et coûts à la direction', function () {
    $f = catalogFixture();

    expect(fn () => app(ChangeProductPrice::class)->handle($f['cashier'], productId('PF-0001'), PriceType::Retail, 175))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeReferenceCost::class)->handle($f['cashier'], productId('MP-0001'), 1))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ChangeProductPrice::class)->handle($f['admin'], productId('MP-0001'), PriceType::Retail, 175))->toThrow(BusinessRuleViolation::class, 'produits finis')
        ->and(fn () => app(ChangeProductPrice::class)->handle($f['admin'], productId('PF-0001'), PriceType::Retail, 150))->toThrow(BusinessRuleViolation::class, 'inchangé');
});

it('modifie une fiche produit avec verrouillage optimiste', function () {
    $f = catalogFixture();
    $id = productId('MP-0002');
    $version = (int) DB::table('products')->where('id', $id)->value('version');
    $data = fn (string $min) => new ProductSheet('Levure sèche', purchaseUnitId: unitId('CRT-LEV'), minimum: $min);

    app(UpdateProduct::class)->handle($f['admin'], $id, $version, $data('25'));
    expect(DB::table('products')->where('id', $id)->first())
        ->name->toBe('Levure sèche')->alert_threshold->toBe('25.000')->version->toBe($version + 1);

    // Un second écran ouvert avant la modification envoie l'ancienne version.
    expect(fn () => app(UpdateProduct::class)->handle($f['admin'], $id, $version, $data('30')))
        ->toThrow(BusinessRuleViolation::class, 'Ce produit a été modifié entre-temps, rechargez la page.');
    expect(DB::table('products')->where('id', $id)->value('alert_threshold'))->toBe('25.000');
});

it('refuse une unité d’achat non convertible et une modification sans permission', function () {
    $f = catalogFixture();
    $id = productId('MP-0001');
    $version = (int) DB::table('products')->where('id', $id)->value('version');

    expect(fn () => app(UpdateProduct::class)->handle($f['admin'], $id, $version, new ProductSheet('Farine', purchaseUnitId: unitId('PLT30'))))
        ->toThrow(BusinessRuleViolation::class, 'ne se convertit pas')
        ->and(fn () => app(UpdateProduct::class)->handle($f['cashier'], $id, $version, new ProductSheet('Farine')))
        ->toThrow(AuthorizationException::class);
});

it('ajoute une catégorie sans doublon', function () {
    $f = catalogFixture();

    app(CreateCategory::class)->handle($f['admin'], 'Traiteur');

    expect(DB::table('product_categories')->where('name', 'Traiteur')->first())->kind->toBe('finished')->code->toBe('CAT-'.sprintf('%04d', count(DemoSeeder::CATEGORIES) + 1))
        ->and(fn () => app(CreateCategory::class)->handle($f['admin'], 'traiteur'))->toThrow(BusinessRuleViolation::class, 'existe déjà')
        ->and(fn () => app(CreateCategory::class)->handle($f['cashier'], 'Snacks'))->toThrow(AuthorizationException::class);
});

it('versionne les fiches techniques : la version précédente reste consultable', function () {
    $f = catalogFixture();
    $lines = [
        ['ingredient_id' => productId('MP-0005'), 'quantity' => '1.5', 'unit_id' => unitId('kg')],
        ['ingredient_id' => productId('MP-0004'), 'quantity' => '2', 'unit_id' => unitId('kg')],
        ['ingredient_id' => productId('MP-0010'), 'quantity' => '100', 'unit_id' => unitId('pc')],
    ];

    $created = app(CreateRecipeVersion::class)->handle($f['admin'], new RecipeData('rec-0003', 'Yaourt vanille plus sucré', 'standard', '1 cuve (100 pots)', $lines, expectedPieces: '100'));

    expect($created['revision'])->toBe(2)
        ->and(app(CatalogQueries::class)->recipe('REC-0003')['name'])->toBe('Yaourt vanille plus sucré')
        ->and(app(CatalogQueries::class)->recipe('REC-0003', 1)['name'])->toBe('Yaourt vanille')
        ->and(app(CatalogQueries::class)->recipe('REC-0003', 1)['is_latest'])->toBeFalse()
        ->and(count(app(CatalogQueries::class)->recipe('REC-0003', 1)['lines']))->toBe(4)
        ->and(finished('PF-0011')['cost'])->toBe(81)                  // 4 320 + 1 280 + 2 500 = 8 100 / 100
        ->and(DB::table('audit_logs')->where('action', 'catalog.recipe.version_created')->count())->toBe(1);
});

it('applique RG-01 : une recette EPS donne au moins 400 EPS par sac', function () {
    $f = catalogFixture();
    $lines = [['ingredient_id' => productId('MP-0001'), 'quantity' => '1', 'unit_id' => unitId('SAC50')]];
    $eps = fn (string $dough) => new RecipeData(null, 'Pain de mie', 'eps', '1 sac de farine (50 kg)', $lines, doughWeightGrams: $dough);

    expect(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $eps('58000')))
        ->toThrow(BusinessRuleViolation::class, 'sous le minimum de 400');

    $created = app(CreateRecipeVersion::class)->handle($f['admin'], $eps('58400'));
    expect($created)->toMatchArray(['code' => 'REC-0004', 'revision' => 1])
        ->and(app(CatalogQueries::class)->recipe('REC-0004')['eps'])->toBe('400');
});

it('refuse une fiche invalide : unité incompatible, matière en double, sans permission', function () {
    $f = catalogFixture();
    $flour = productId('MP-0001');
    $recipe = fn (array $lines) => new RecipeData(null, 'Test', 'standard', '1 fournée', $lines, expectedPieces: '10');

    expect(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $recipe([['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('L')]])))
        ->toThrow(BusinessRuleViolation::class, 'ne se convertit pas')
        ->and(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], $recipe([
            ['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('kg')],
            ['ingredient_id' => $flour, 'quantity' => '2', 'unit_id' => unitId('kg')],
        ])))->toThrow(BusinessRuleViolation::class, 'deux fois')
        ->and(fn () => app(CreateRecipeVersion::class)->handle($f['cashier'], $recipe([['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('kg')]])))
        ->toThrow(AuthorizationException::class);
    expect(DB::table('recipes')->where('name', 'Test')->exists())->toBeFalse()
        ->and(fn () => app(CreateRecipeVersion::class)->handle($f['admin'], new RecipeData('REC-9999', 'Test', 'standard', '1 fournée',
            [['ingredient_id' => $flour, 'quantity' => '1', 'unit_id' => unitId('kg')]], expectedPieces: '10')))
        ->toThrow(BusinessRuleViolation::class, 'inconnue');
});

it('crée un produit avec un code automatique, un conditionnement et ses prix ; le stock reste à 0', function () {
    $f = catalogFixture();
    $create = app(CreateProduct::class);

    $raw = $create->handle($f['admin'], new ProductData('raw', unitId('kg'), new ProductSheet('Chocolat', description: 'Pépites',
        packagingName: 'Carton', packagingQuantity: '12,5', minimum: '25', isPerishable: true), referenceCost: 40000));
    $pf = $create->handle($f['admin'], new ProductData('finished', unitId('pc'), new ProductSheet('Pain choco', format: '80 g', recipeCode: 'REC-0001'),
        retailPrice: 300, wholesalePrice: 250));

    expect($raw['sku'])->toBe('MP-0013')->and($pf['sku'])->toBe('PF-0017')
        ->and(app(CatalogQueries::class)->product($raw['id']))->toMatchArray([
            'description' => 'Pépites', 'is_perishable' => true, 'purchase_unit_label' => 'Carton de 12,5 kg', 'purchase_factor' => '12.5',
            'minimum' => '25', 'reference_cost' => 40000,
        ])
        ->and(finished('PF-0017'))->toMatchArray(['retail_price' => 300, 'wholesale_price' => 250, 'format' => '80 g'])
        ->and(DB::table('stock_levels')->whereIn('product_id', [$raw['id'], $pf['id']])->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'catalog.product.created')->count())->toBe(2);
});

it('ne réutilise jamais un code, et annule tout si un prix est refusé', function () {
    $f = catalogFixture();
    $create = app(CreateProduct::class);
    $sheet = new ProductSheet('Essai');
    $other = new ProductSheet('Autre essai');

    $first = $create->handle($f['admin'], new ProductData('raw', unitId('kg'), $sheet));
    DB::table('products')->where('id', $first['id'])->delete();
    expect($create->handle($f['admin'], new ProductData('raw', unitId('kg'), $sheet))['sku'])->toBe('MP-0014');

    $storekeeper = Fixtures::user('central_storekeeper', $f['site']);
    expect($create->handle($storekeeper, new ProductData('raw', unitId('kg'), $other))['sku'])->toBe('MP-0015')
        ->and(fn () => $create->handle($storekeeper, new ProductData('raw', unitId('kg'), $sheet, referenceCost: 100)))->toThrow(AuthorizationException::class)
        ->and(fn () => $create->handle($f['cashier'], new ProductData('raw', unitId('kg'), $sheet)))->toThrow(AuthorizationException::class)
        ->and(DB::table('products')->where('sku', 'MP-0016')->exists())->toBeFalse();
});
