<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Faults;

/*
 * Atomicité du stock et des bons de livraison : chaque opération est interrompue après chacune de ses
 * écritures, et la base doit revenir à l'identique (voir Tests\Support\Faults). Les pannes remontent
 * jusqu'au test, contrôleur compris : sans gestionnaire d'exceptions.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->withoutVite()->withoutExceptionHandling();
});

function inventoryAtomicAs(string $name): string
{
    $id = (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
    test()->actingAs(User::query()->findOrFail($id));

    return $id;
}

function inventoryAtomicId(string $table, string $column, string $value): string
{
    return (string) DB::table($table)->where($column, $value)->value('id');
}

function inventoryAtomicVersion(string $delivery): int
{
    return (int) DB::table('stock_transfers')->where('id', $delivery)->value('version');
}

/** Bon de 2 sacs de farine et 5 kg de levure, du magasin général vers SITE-02. */
function inventoryAtomicDelivery(): string
{
    inventoryAtomicAs('directeur');
    test()->post('/stocks/deliveries', [
        'to_site_id' => inventoryAtomicId('sites', 'code', 'SITE-02'), 'from_warehouse_id' => inventoryAtomicId('warehouses', 'code', 'SITE-01-E01'),
        'lines' => [
            ['product_id' => inventoryAtomicId('products', 'sku', 'MP-0001'), 'quantity' => '2', 'unit' => 'purchase'],
            ['product_id' => inventoryAtomicId('products', 'sku', 'MP-0002'), 'quantity' => '5', 'unit' => 'stock'],
        ],
    ]);

    return (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');
}

it('enregistre un mouvement de plusieurs lignes et lots tout ou rien', function () {
    $actor = inventoryAtomicId('users', 'email', 'directeur@paindore.demo');
    $place = inventoryAtomicId('warehouses', 'code', 'SITE-02-E01');

    Faults::assertAtomic(fn () => app(RecordStockMovement::class)->handle($actor, [
        new MovementLine($place, inventoryAtomicId('products', 'sku', 'PF-0001'), MovementType::In, '30',
            lots: [['lot_number' => 'AT-1', 'expires_on' => now()->addDays(2)->format('Y-m-d'), 'quantity' => '30']]),
        new MovementLine($place, inventoryAtomicId('products', 'sku', 'PF-0002'), MovementType::In, '12'),
    ]));

    expect(DB::table('stock_lots')->where('lot_number', 'AT-1')->value('quantity'))->toBe('30.000');
});

it('crée, envoie et réceptionne un bon avec écart tout ou rien', function () {
    Faults::assertAtomic(fn () => inventoryAtomicDelivery());
    $delivery = (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');

    inventoryAtomicAs('magasinier.central');
    Faults::assertAtomic(fn () => test()->post("/stocks/deliveries/{$delivery}/send", ['version' => inventoryAtomicVersion($delivery)])->assertSessionHasNoErrors());

    inventoryAtomicAs('agent.site2');
    $lines = DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->orderBy('position')->get();
    $reception = [
        'driver_name' => 'Koffi', 'received_at' => now('Africa/Porto-Novo')->format('Y-m-d\TH:i'),
        'lines' => $lines->map(fn ($l, $i) => ['id' => $l->id, 'unit' => 'stock', 'received' => $i === 0 ? '90' : (string) $l->sent_quantity]
            + ($l->lot_number === null ? [] : ['lot_number' => $l->lot_number, 'expires_on' => $l->expires_on]))->all(),
    ];
    Faults::assertAtomic(fn () => test()->post("/stocks/deliveries/{$delivery}/receive", $reception)->assertSessionHasNoErrors());

    expect(DB::table('stock_transfers')->where('id', $delivery)->value('status'))->toBe('received')
        ->and(DB::table('alerts')->where('subject_id', $delivery)->count())->toBe(1);
});

it('annule un bon envoyé tout ou rien, stock rendu au départ', function () {
    $delivery = inventoryAtomicDelivery();
    inventoryAtomicAs('magasinier.central');
    test()->post("/stocks/deliveries/{$delivery}/send", ['version' => inventoryAtomicVersion($delivery)]);

    inventoryAtomicAs('directeur');
    Faults::assertAtomic(fn () => test()->post("/stocks/deliveries/{$delivery}/cancel", ['version' => inventoryAtomicVersion($delivery), 'reason' => 'Camion en panne'])->assertSessionHasNoErrors());

    expect(DB::table('stock_transfers')->where('id', $delivery)->value('status'))->toBe('cancelled');
});

it('laisse les stocks cohérents avec le journal après toutes ces pannes', function () {
    $delivery = inventoryAtomicDelivery();
    inventoryAtomicAs('magasinier.central');
    Faults::assertAtomic(fn () => test()->post("/stocks/deliveries/{$delivery}/send", ['version' => inventoryAtomicVersion($delivery)]));

    $this->artisan('inventory:verify')->assertSuccessful();
});
