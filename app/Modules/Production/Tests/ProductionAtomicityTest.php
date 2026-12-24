<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Data\MaterialInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Faults;
use Tests\Support\Fixtures;

/*
 * Atomicité du circuit de production, de la demande de matières à la réception des pains sur les sites :
 * chaque étape est interrompue après chacune de ses écritures, et la base doit revenir à l'identique
 * (voir Tests\Support\Faults). Les pannes remontent jusqu'au test, contrôleur compris.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    $this->withoutVite()->withoutExceptionHandling();
});

function productionAtomicAs(string $name): string
{
    $id = (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
    test()->actingAs(User::query()->findOrFail($id));

    return $id;
}

function productionAtomicSku(string $sku): string
{
    return (string) DB::table('products')->where('sku', $sku)->value('id');
}

function productionAtomicSite(string $code): string
{
    return (string) DB::table('sites')->where('code', $code)->value('id');
}

function productionAtomicPlace(string $type, string $site = 'SITE-02'): string
{
    return (string) DB::table('warehouses')->where('type', $type)->where('site_id', productionAtomicSite($site))->value('id');
}

it('sert un atelier tout ou rien : demande, bon du magasin général, confirmation par l’atelier', function () {
    $central = productionAtomicPlace('central_store', 'SITE-01');
    $workshop = productionAtomicPlace('workshop_bakery');
    app(RecordStockMovement::class)->handle(productionAtomicAs('directeur'), [new MovementLine($central, productionAtomicSku('MP-0001'), MovementType::In, '150')]);

    productionAtomicAs('responsable.production.site2');
    Faults::assertAtomic(fn () => test()->post('/production/requests', [
        'workshop_id' => $workshop, 'needed_on' => now('Africa/Porto-Novo')->format('Y-m-d'), 'days' => 1,
        'lines' => [['product_id' => productionAtomicSku('MP-0001'), 'quantity' => '100', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors());
    $request = (string) DB::table('material_requests')->value('id');

    productionAtomicAs('magasinier.central');
    Faults::assertAtomic(fn () => test()->post('/stocks/issues', [
        'from_warehouse_id' => $central, 'workshop_id' => $workshop, 'request_id' => $request, 'days' => 1,
        'lines' => [['product_id' => productionAtomicSku('MP-0001'), 'quantity' => '80', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors());
    $issue = (string) DB::table('workshop_issues')->value('id');

    productionAtomicAs('boulanger.site2');
    Faults::assertAtomic(fn () => test()->post("/production/materials/{$issue}/confirm")->assertSessionHasNoErrors());

    expect(Fixtures::level($central, productionAtomicSku('MP-0001')))->toBe('70.000')
        ->and(Fixtures::level($workshop, productionAtomicSku('MP-0001')))->toBe('80.000');
});

it('fait les pains tout ou rien : pétrissée, remise, cuisson, répartition et réception avec écarts', function () {
    $workshop = productionAtomicPlace('workshop_bakery');
    app(RecordStockMovement::class)->handle(productionAtomicAs('directeur'), [new MovementLine($workshop, productionAtomicSku('MP-0001'), MovementType::In, '50')]);
    $baker = productionAtomicAs('boulanger.site2');

    Faults::assertAtomic(fn () => app(RecordKneading::class)->handle($baker, $workshop, [new MaterialInput(productionAtomicSku('MP-0001'), '50')], [productionAtomicSku('PF-0001') => 400]));
    $batch = (string) DB::table('production_batches')->value('id');
    $line = (string) DB::table('production_batch_lines')->where('batch_id', $batch)->value('id');

    Faults::assertAtomic(fn () => test()->post("/production/batches/{$batch}/hand")->assertSessionHasNoErrors());

    productionAtomicAs('enfourneur.site2');
    Faults::assertAtomic(fn () => test()->post("/production/batches/{$batch}/receive", ['lines' => [['id' => $line, 'quantity' => 398]]])->assertSessionHasNoErrors());
    Faults::assertAtomic(fn () => test()->post("/production/batches/{$batch}/bake", ['lines' => [['id' => $line, 'good' => 398]]])->assertSessionHasNoErrors());
    Faults::assertAtomic(fn () => test()->post("/production/batches/{$batch}/dispatch", ['sites' => [
        ['site_id' => productionAtomicSite('SITE-02'), 'lines' => [['id' => $line, 'quantity' => 300]]],
        ['site_id' => productionAtomicSite('SITE-03'), 'lines' => [['id' => $line, 'quantity' => 98]]],
    ]])->assertSessionHasNoErrors());

    productionAtomicAs('agent.site3');
    $arrival = DB::table('production_dispatch_lines as l')->join('production_dispatches as d', 'd.id', '=', 'l.dispatch_id')
        ->where('d.to_site_id', productionAtomicSite('SITE-03'))->first(['l.id', 'l.dispatch_id']);
    Faults::assertAtomic(fn () => test()->post("/production/dispatches/{$arrival->dispatch_id}/receive", ['lines' => [['id' => $arrival->id, 'quantity' => 95]]])->assertSessionHasNoErrors());

    expect(DB::table('alerts')->orderBy('type')->pluck('type')->all())->toBe(['dispatch_gap', 'dough_gap'])
        ->and(Fixtures::level(productionAtomicPlace('bakery_pastry', 'SITE-03'), productionAtomicSku('PF-0001')))->toBe('95.000');
    $this->artisan('inventory:verify')->assertSuccessful();
});
