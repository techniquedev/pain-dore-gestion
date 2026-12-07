<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\StockEvolution;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

it('calcule stock début, entrées, sorties et stock fin par mois de Porto-Novo', function () {
    $f = Fixtures::bakery();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'UTC'));
    $move = fn (MovementType $type, string $q, string $at) => app(RecordStockMovement::class)
        ->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], $type, $q)], null, CarbonImmutable::parse($at, 'UTC'));
    $move(MovementType::In, '100', '2026-10-10 08:00');
    $move(MovementType::Out, '30', '2026-10-31 22:30');     // 23 h 30 à Porto-Novo : octobre
    $move(MovementType::In, '5', '2026-10-31 23:30');       // 0 h 30 le 1er novembre à Porto-Novo
    $move(MovementType::Out, '15', '2026-12-01 08:00');

    expect(app(StockEvolution::class)->build(null, $f['product']))->toBe([
        ['month' => '2026-10', 'opening' => '0', 'entries' => '100', 'exits' => '30', 'closing' => '70', 'values' => null],
        ['month' => '2026-11', 'opening' => '70', 'entries' => '5', 'exits' => '0', 'closing' => '75', 'values' => null],
        ['month' => '2026-12', 'opening' => '75', 'entries' => '0', 'exits' => '15', 'closing' => '60', 'values' => null],
    ])->and(app(StockEvolution::class)->build([Fixtures::site('SITE-92')], $f['product']))->toBe([]);

    // Plus de 12 mois : le premier mois affiché part du stock accumulé avant.
    $this->travelTo(CarbonImmutable::parse('2027-11-15 10:00', 'UTC'));
    $later = app(StockEvolution::class)->build(null, $f['product']);
    expect($later)->toHaveCount(12)->and($later[0])->toMatchArray(['month' => '2026-12', 'opening' => '75', 'closing' => '60']);
});

it('ouvre l’évolution aux rôles qui voient le stock, la refuse aux autres', function () {
    $f = Fixtures::bakery();

    $this->get('/stocks/evolution')->assertRedirect('/login');
    $this->actingAs(User::query()->findOrFail($f['cashier']))->get('/stocks/evolution')->assertForbidden();
    $this->actingAs(User::query()->findOrFail(Fixtures::user('sales_agent', $f['site'])))->get('/stocks/evolution')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('stocks/evolution')->where('filters.product', $f['product'])->where('can.view_values', false));
});

/** Bon réel : 100 envoyés en octobre, 90 reçus en novembre par SITE-92. */
function evolutionDelivery(array $f, string $status = 'received'): array
{
    Fixtures::central();
    $shop = Fixtures::site('SITE-92');
    $common = ['version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC')];
    $to = Id::generate();
    DB::table('warehouses')->insert(['id' => $to, 'site_id' => $shop, 'code' => 'SITE-92-E01', 'name' => 'Boutique', 'type' => 'raw_materials', 'is_active' => true] + $common);
    $bon = Id::generate();
    DB::table('stock_transfers')->insert(['id' => $bon, 'number' => 'BL-T', 'site_id' => $f['site'], 'from_warehouse_id' => $f['warehouse'], 'to_site_id' => $shop,
        'to_warehouse_id' => $to, 'status' => $status, 'sent_at' => '2026-10-30 08:00', 'received_at' => $status === 'received' ? '2026-11-02 08:00' : null] + $common);
    $move = fn (string $warehouse, MovementType $type, string $q, string $at, bool $ref = true) => app(RecordStockMovement::class)
        ->handle($f['admin'], [new MovementLine($warehouse, $f['product'], $type, $q)], $ref ? ['type' => 'transfer', 'id' => $bon] : null, CarbonImmutable::parse($at, 'UTC'));
    $move($f['warehouse'], MovementType::In, '500', '2026-10-10 08:00', false);
    $move($f['warehouse'], MovementType::TransferOut, '100', '2026-10-30 08:00');
    if ($status === 'received') {
        $move($to, MovementType::TransferIn, '90', '2026-11-02 08:00');
    }
    if ($status === 'cancelled') {
        $move($f['warehouse'], MovementType::TransferIn, '100', '2026-10-31 08:00');
    }

    return [$shop, $to];
}

it('neutralise les livraisons en vue consolidée et les sépare en vue d’un site', function () {
    $f = Fixtures::bakery();
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00', 'UTC'));
    [$shop, $to] = evolutionDelivery($f);
    $build = fn (mixed ...$args) => array_map(fn (array $m) => array_diff_key($m, ['values' => 1]), app(StockEvolution::class)->build(...$args));

    // Consolidé : en route fin octobre, seul l'écart de 10 sort en novembre.
    $consolidated = [
        ['month' => '2026-10', 'opening' => '0', 'entries' => '500', 'exits' => '0', 'closing' => '500'],
        ['month' => '2026-11', 'opening' => '500', 'entries' => '0', 'exits' => '10', 'closing' => '490'],
    ];
    expect($build(null, $f['product']))->toBe($consolidated)
        ->and($build([$f['site'], $shop], $f['product']))->toBe($consolidated)
        ->and($build([$f['site']], $f['product'], null, true, true))->toBe([
            ['month' => '2026-10', 'opening' => '0', 'entries' => '500', 'received' => '0', 'exits' => '0', 'sent' => '100', 'closing' => '400'],
            ['month' => '2026-11', 'opening' => '400', 'entries' => '0', 'received' => '0', 'exits' => '0', 'sent' => '0', 'closing' => '400'],
        ])
        ->and($build([$shop], $f['product'], null, true))->toBe([
            ['month' => '2026-11', 'opening' => '0', 'entries' => '0', 'received' => '90', 'exits' => '0', 'closing' => '90'],
        ])
        ->and($build(null, $f['product'], $to))->toBe([
            ['month' => '2026-11', 'opening' => '0', 'entries' => '90', 'exits' => '0', 'closing' => '90'],
        ]);
});

it('ne compte pas un bon en route ou annulé en vue consolidée', function (string $status, string $sent, string $closing) {
    $f = Fixtures::bakery();
    $this->travelTo(CarbonImmutable::parse('2026-10-31 10:00', 'UTC'));
    evolutionDelivery($f, $status);

    expect(app(StockEvolution::class)->build(null, $f['product'])[0])->toMatchArray(['entries' => '500', 'exits' => '0', 'closing' => '500'])
        ->and(app(StockEvolution::class)->build([$f['site']], $f['product'], null, true, true)[0])
        ->toMatchArray(['entries' => '500', 'received' => '0', 'exits' => '0', 'sent' => $sent, 'closing' => $closing]);
})->with([['sent', '100', '400'], ['cancelled', '0', '500']]);

it('valorise chaque mois au coût de référence en vigueur à la fin du mois', function () {
    $this->seed(DemoSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-02-15 10:00', 'UTC'));
    $id = fn (string $sku) => (string) DB::table('products')->where('sku', $sku)->value('id');
    $flour = $id('MP-0001');
    // Sac de 50 kg : 20 000 F jusqu'au 10 janvier 2027, puis 30 000 F.
    DB::table('product_costs')->where('product_id', $flour)->update(['amount' => 20000, 'valid_from' => '2026-01-01', 'valid_to' => '2027-01-10']);
    DB::table('product_costs')->where('product_id', '<>', $flour)->update(['valid_from' => '2026-01-01']);
    DB::table('product_costs')->insert(['id' => Id::generate(), 'product_id' => $flour, 'amount' => 30000, 'valid_from' => '2027-01-10',
        'version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

    foreach (collect(app(StockEvolution::class)->build(null, $flour))->whereIn('month', ['2026-12', '2027-01', '2027-02']) as $m) {
        expect($m['values']['closing'])->toBe((int) round((float) $m['closing'] * ($m['month'] === '2026-12' ? 400 : 600)), $m['month']);
    }
    // Produit fini : la recette suit le coût de ses matières.
    $bread = collect(app(StockEvolution::class)->build(null, $id('PF-0001')))->keyBy('month');
    expect($bread['2027-01']['values']['closing'])->toBeGreaterThan($bread['2026-12']['values']['closing'])
        ->and($bread['2027-01']['closing'])->toBe($bread['2026-12']['closing']);

    // Sans coût connu à la fin du mois : pas de montant.
    DB::table('product_costs')->where('product_id', $flour)->where('amount', 20000)->delete();
    expect(collect(app(StockEvolution::class)->build(null, $flour))->firstWhere('month', '2026-12')['values'])->toBeNull();
});
