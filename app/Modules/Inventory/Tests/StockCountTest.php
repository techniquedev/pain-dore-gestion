<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Fixtures::central();
    $this->withoutVite();
    $this->seed(CatalogDemoSeeder::class);
    Artisan::call('site:pilote', ['--domaine' => 'paindore.test']);
});

function countAs(string $who): mixed
{
    return test()->actingAs(User::query()->where('email', "{$who}@paindore.test")->firstOrFail());
}

function countPlace(string $type): string
{
    return (string) DB::table('warehouses')->where('type', $type)->value('id');
}

function countBread(): string
{
    return (string) DB::table('products')->where('sku', 'PF-0001')->value('id');
}

/** @return float|null stock du pain à l'emplacement */
function countLevel(string $type): ?float
{
    $value = DB::table('stock_levels')->where('warehouse_id', countPlace($type))->where('product_id', countBread())->value('quantity');

    return $value === null ? null : (float) $value;
}

function countSubmit(string $type, string $quantity, string $who = 'magasinier'): mixed
{
    return countAs($who)->post('/stocks/counts', ['warehouse_id' => countPlace($type), 'lines' => [['product_id' => countBread(), 'quantity' => $quantity]]]);
}

it('compte le magasin puis un rayon ; la direction voit l’écart et valide, ce qui met le stock à jour', function () {
    countSubmit('central_store', '40')->assertSessionHasNoErrors();
    countSubmit('bakery_pastry', '12')->assertSessionHasNoErrors();
    expect(countLevel('central_store') ?? 0.0)->toBe(0.0);

    // À l'aveugle : ni théorique ni écart pour le magasinier.
    countAs('magasinier')->get('/stocks/counts')->assertInertia(fn (Assert $page) => $page->component('stocks/counts')
        ->has('form.warehouses', 4)->has('counts', 2)->where('counts.0.can_validate', false)->missing('counts.0.lines.0.gap')->missing('counts.0.lines.0.expected'));
    countAs('directrice')->get('/stocks/counts')->assertInertia(fn (Assert $page) => $page
        ->where('counts.0.can_validate', true)->where('counts.0.lines.0.expected', '0'));

    foreach (DB::table('stock_counts')->pluck('id') as $id) {
        countAs('directrice')->post("/stocks/counts/{$id}/validate")->assertSessionHasNoErrors();
    }
    expect(countLevel('central_store'))->toBe(40.0)
        ->and(countLevel('bakery_pastry'))->toBe(12.0)
        ->and(DB::table('stock_movements')->where('type', 'count')->count())->toBe(2)
        ->and(DB::table('stock_counts')->where('status', 'validated')->count())->toBe(2);
    expect(Artisan::call('inventory:verify'))->toBe(0);
});

it('garde les ventes faites entre le comptage et la validation', function () {
    countSubmit('bakery_pastry', '12')->assertSessionHasNoErrors();
    countAs('directrice')->post('/stocks/counts/'.DB::table('stock_counts')->value('id').'/validate');

    countSubmit('bakery_pastry', '10')->assertSessionHasNoErrors();
    countAs('caissiere')->post('/shop/register/open', ['site_id' => DB::table('sites')->value('id'), 'opening_amount' => 0])->assertSessionHasNoErrors();
    countAs('caissiere')->post('/shop/sales', [
        'request_id' => Id::generate(), 'lines' => [['product_id' => countBread(), 'quantity' => 3]], 'total' => 450, 'method' => 'cash', 'received' => 450,
    ])->assertSessionHasNoErrors();
    $open = DB::table('stock_counts')->where('status', 'open')->value('id');
    countAs('directrice')->post("/stocks/counts/{$open}/validate")->assertSessionHasNoErrors();

    expect(countLevel('bakery_pastry'))->toBe(7.0); // 12 − 3 vendus − 2 manquants au comptage
});

it('refuse un double envoi, une pièce fractionnée et la validation par qui ne valide pas', function () {
    countSubmit('central_store', '2,5')->assertSessionHasErrors('action');
    countSubmit('central_store', '-1')->assertSessionHasErrors();
    countSubmit('central_store', '5', 'caissiere')->assertForbidden();
    countSubmit('central_store', '5')->assertSessionHasNoErrors();
    countSubmit('central_store', '6')->assertSessionHasErrors('action');

    $id = DB::table('stock_counts')->value('id');
    countAs('magasinier')->post("/stocks/counts/{$id}/validate")->assertForbidden();
    countAs('gerant')->get('/stocks/counts')->assertForbidden();
    countAs('magasinier')->post("/stocks/counts/{$id}/cancel")->assertSessionHasNoErrors();
    countAs('directrice')->post("/stocks/counts/{$id}/validate")->assertSessionHasErrors('action');
    expect(countLevel('central_store') ?? 0.0)->toBe(0.0);
});
