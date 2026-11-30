<?php

declare(strict_types=1);

use App\Modules\Shared\Domain\Id;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

/** @return array<string, int> */
function demoCounts(): array
{
    return collect(['units', 'product_categories', 'products', 'product_prices', 'warehouses'])
        ->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
}

it('crée le jeu de démonstration et reste idempotent', function () {
    $now = now('UTC');
    $site = Id::generate();
    DB::table('sites')->insert(['id' => Id::toBytes($site), 'code' => 'COT01', 'name' => 'Cotonou', 'created_at' => $now, 'updated_at' => $now]);

    $this->seed(DemoSeeder::class);
    $first = demoCounts();
    $this->seed(DemoSeeder::class);

    expect($first)->toBe([
        'units' => 4, 'product_categories' => 3, 'products' => 9, 'product_prices' => 4, 'warehouses' => 2,
    ])->and(demoCounts())->toBe($first)
        ->and(DB::table('products')->where('type', 'raw')->count())->toBe(5)
        ->and(DB::table('warehouses')->where('site_id', Id::toBytes($site))->pluck('name')->sort()->values()->all())
        ->toBe(['Magasin', 'Vitrine'])
        ->and(DB::table('product_prices as pp')->join('products as p', 'p.id', '=', 'pp.product_id')
            ->where('p.sku', 'PF-BAGUETTE')->value('pp.amount'))->toBe(250);
});

it('ne crée pas d’entrepôt tant qu’aucun site n’existe', function () {
    $this->seed(DemoSeeder::class);

    expect(DB::table('warehouses')->count())->toBe(0)
        ->and(DB::table('products')->count())->toBe(9);
});
