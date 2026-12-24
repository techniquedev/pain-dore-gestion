<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\CloseCashSession;
use App\Modules\Sales\Application\Actions\ConfirmHandover;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Domain\CashCount;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Race;

/*
 * Isolation de la caisse : la même opération jouée au même instant par plusieurs processus (vraies connexions
 * PostgreSQL). Une seule passe quand une seule doit passer, et les totaux restent justes (sales:verify).
 */

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(DatabaseTruncation::class)->group('concurrency');

beforeEach(function () {
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    shelve('PF-0001', '100');
});

afterEach(fn () => Race::cleanUp());

it('n’ouvre qu’une caisse par site quand deux vendeurs ouvrent ensemble', function () {
    $sellers = [saleUser('caissiere'), saleUser('boutiquier')];

    $counts = Race::run(6, fn (int $n) => app(OpenCashSession::class)->handle($sellers[$n % 2], saleSite(), 10000));

    expect($counts)->toBe(['ok' => 1, 'refused' => 5])
        ->and(DB::table('cash_sessions')->where('status', 'open')->count())->toBe(1);
});

it('n’annule un ticket qu’une fois, et ne rend son stock qu’une fois', function () {
    openRegister();
    $sale = sellCash('PF-0001', 10, 1500);

    $counts = Race::run(4, fn () => app(CancelSale::class)->handle(saleUser('gerant'), $sale, 'Doublon'));

    expect($counts)->toBe(['ok' => 1, 'refused' => 3])
        ->and(DB::table('stock_levels')->where('warehouse_id', shelf())->where('product_id', saleSku('PF-0001'))->value('quantity'))->toBe('100.000');
});

it('garde des totaux justes quand la clôture croise des ventes', function () {
    openRegister();

    // Sept vendeurs enchaînent chacun des ventes ; la clôture tombe au milieu de la rafale.
    $counts = Race::run(8, function (int $n) {
        if ($n === 0) {
            usleep(30_000);

            return app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1]));
        }
        for ($i = 0; $i < 12; $i++) {
            sellCash('PF-0001', 1, 150);
        }
    });

    // Les ventes validées avant la clôture y sont toutes comptées ; les suivantes sont refusées.
    $session = DB::table('cash_sessions')->sole();
    $sold = DB::table('sales')->count();
    expect($counts['refused'] ?? 0)->toBeGreaterThan(0)
        ->and($sold)->toBeGreaterThan(0)
        ->and($session->status)->toBe('blocked')
        ->and((int) $session->sales_count)->toBe($sold)
        ->and((int) $session->cash_total)->toBe($sold * 150)
        ->and(DB::table('sales')->where('created_at', '>', $session->closed_at)->count())->toBe(0)
        ->and(Artisan::call('sales:verify'))->toBe(0)
        ->and(Artisan::call('inventory:verify'))->toBe(0);
});

it('ne confirme une remise qu’une fois quand le gérant valide deux fois', function () {
    openRegister();
    sellCash('PF-0001', 10, 1500);
    app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1, '500' => 3]), 10000);
    $handover = (string) DB::table('cash_handovers')->value('id');

    $counts = Race::run(3, fn () => app(ConfirmHandover::class)->handle(saleUser('gerant'), $handover, 1500));

    expect($counts)->toBe(['ok' => 1, 'refused' => 2])
        ->and(DB::table('audit_logs')->where('entity_id', $handover)->where('action', 'like', '%confirmed%')->count())->toBe(1);
});
