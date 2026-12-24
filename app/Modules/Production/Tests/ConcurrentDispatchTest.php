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
use App\Modules\Production\Application\Actions\DispatchBatch;
use App\Modules\Production\Application\Actions\ReceiveDispatch;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Data\MaterialInput;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Race;

/*
 * Isolation de la répartition des pains : plusieurs processus répartissent le même lot, ou confirment la même
 * réception, au même instant. Jamais plus de pièces réparties que de pièces cuites, jamais de stock en double.
 */

uses(DatabaseTruncation::class)->group('concurrency');

beforeEach(function () {
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    $this->withoutVite();
});

afterEach(fn () => Race::cleanUp());

function concurrentDispatchAs(string $name): string
{
    $id = (string) DB::table('users')->where('email', "{$name}@paindore.demo")->value('id');
    test()->actingAs(User::query()->findOrFail($id));

    return $id;
}

function concurrentDispatchSite(string $code): string
{
    return (string) DB::table('sites')->where('code', $code)->value('id');
}

/** Lot de 400 pains de SITE-02, cuit et prêt à répartir. Rend [lot, ligne du lot]. */
function concurrentDispatchBaked(): array
{
    $workshop = (string) DB::table('warehouses')->where('type', 'workshop_bakery')->where('site_id', concurrentDispatchSite('SITE-02'))->value('id');
    $flour = (string) DB::table('products')->where('sku', 'MP-0001')->value('id');
    app(RecordStockMovement::class)->handle(concurrentDispatchAs('directeur'), [new MovementLine($workshop, $flour, MovementType::In, '50')]);
    $batch = app(RecordKneading::class)->handle(concurrentDispatchAs('boulanger.site2'), $workshop, [new MaterialInput($flour, '50')],
        [(string) DB::table('products')->where('sku', 'PF-0001')->value('id') => 400])['id'];
    $line = (string) DB::table('production_batch_lines')->where('batch_id', $batch)->value('id');
    test()->post("/production/batches/{$batch}/hand")->assertSessionHasNoErrors();
    concurrentDispatchAs('enfourneur.site2');
    test()->post("/production/batches/{$batch}/receive", ['lines' => [['id' => $line, 'quantity' => 400]]])->assertSessionHasNoErrors();
    test()->post("/production/batches/{$batch}/bake", ['lines' => [['id' => $line, 'good' => 400]]])->assertSessionHasNoErrors();

    return [$batch, $line];
}

it('ne répartit jamais plus de pains que le lot quand deux répartitions partent ensemble', function () {
    [$batch, $line] = concurrentDispatchBaked();
    $oven = concurrentDispatchAs('enfourneur.site2');

    $counts = Race::run(4, fn (int $n) => app(DispatchBatch::class)->handle($oven, $batch, [
        concurrentDispatchSite($n % 2 === 0 ? 'SITE-02' : 'SITE-03') => [$line => 250],
    ]));

    expect($counts)->toBe(['ok' => 1, 'refused' => 3])
        ->and((int) DB::table('production_dispatch_lines')->sum('sent_quantity'))->toBe(250);
});

it('ne met les pains en stock qu’une fois quand le site confirme plusieurs fois', function () {
    [$batch, $line] = concurrentDispatchBaked();
    app(DispatchBatch::class)->handle(concurrentDispatchAs('enfourneur.site2'), $batch, [concurrentDispatchSite('SITE-03') => [$line => 100]]);
    $arrival = DB::table('production_dispatch_lines')->first(['id', 'dispatch_id']);
    $agent = concurrentDispatchAs('agent.site3');

    $counts = Race::run(4, fn () => app(ReceiveDispatch::class)->handle($agent, (string) $arrival->dispatch_id, [(string) $arrival->id => 100]));

    expect($counts)->toBe(['ok' => 1, 'refused' => 3])
        ->and((int) DB::table('stock_movements')->where('reference_type', 'production_dispatch')->sum('quantity'))->toBe(100)
        ->and(Artisan::call('inventory:verify'))->toBe(0);
});
