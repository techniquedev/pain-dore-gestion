<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\StockEvolution;
use App\Modules\Inventory\Domain\MovementType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
