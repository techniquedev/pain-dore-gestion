<?php

declare(strict_types=1);

use App\Modules\Catalog\Database\Seeders\DemoSeeder as CatalogDemoSeeder;
use App\Modules\Identity\Database\Seeders\DemoSeeder as IdentityDemoSeeder;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Inventory\Database\Seeders\DemoSeeder as InventoryDemoSeeder;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\Actions\CloseCashSession;
use App\Modules\Sales\Application\Actions\ConfirmHandover;
use App\Modules\Sales\Application\Actions\ConfirmRemittance;
use App\Modules\Sales\Application\Actions\ExplainCashBlock;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\ReleaseCashBlock;
use App\Modules\Sales\Application\Actions\RemitToDirection;
use App\Modules\Sales\Domain\BlockReason;
use App\Modules\Sales\Domain\CashCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Faults;

/*
 * Atomicité de la caisse : chaque Action est interrompue après chacune de ses écritures, et la base doit
 * revenir à l'identique (voir Tests\Support\Faults). Les règles métier sont testées ailleurs.
 */

require_once dirname(__DIR__, 4).'/tests/Support/sales.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([IdentitySeeder::class, IdentityDemoSeeder::class, CatalogDemoSeeder::class, InventoryDemoSeeder::class]);
    shelve('PF-0001', '100', [['L-A', inDays(1), '4'], ['L-B', inDays(3), '96']]);
    openRegister();
});

function salesAtomicSession(): string
{
    return (string) DB::table('cash_sessions')->value('id');
}

it('vend tout ou rien : ticket, lignes, sorties de stock par lot, audit et outbox', function () {
    Faults::assertAtomic(fn () => sellCash('PF-0001', 10, 1500));

    expect(DB::table('sales')->count())->toBe(1)
        ->and(DB::table('stock_lots')->where('lot_number', 'L-A')->value('quantity'))->toBe('0.000');
});

it('annule un ticket tout ou rien, stock rendu à ses lots', function () {
    $sale = sellCash('PF-0001', 10, 1500);

    Faults::assertAtomic(fn () => app(CancelSale::class)->handle(saleUser('gerant'), $sale, 'Erreur de saisie'));

    expect(salesAtomicLevel('PF-0001'))->toBe('100.000');
});

it('clôture juste et remet la recette tout ou rien, puis confirmations et versement', function () {
    sellCash('PF-0001', 10, 1500);

    Faults::assertAtomic(fn () => expect(app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1, '500' => 3]), 10000))->toBeTrue());
    $handover = (string) DB::table('cash_handovers')->value('id');

    Faults::assertAtomic(fn () => app(ConfirmHandover::class)->handle(saleUser('gerant'), $handover, 1500));
    Faults::assertAtomic(fn () => app(RemitToDirection::class)->handle(saleUser('gerant'), saleSite()));
    $remittance = (string) DB::table('cash_remittances')->value('id');
    Faults::assertAtomic(fn () => app(ConfirmRemittance::class)->handle(saleUser('directeur'), $remittance, 1500));

    expect(DB::table('cash_sessions')->value('status'))->toBe('closed')
        ->and(DB::table('cash_remittances')->count())->toBe(1);
});

it('fait confirmer la remise par la direction tout ou rien', function () {
    sellCash('PF-0001', 10, 1500);
    app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1, '500' => 3]), 10000);

    Faults::assertAtomic(fn () => app(ConfirmHandover::class)->handle(saleUser('directeur'), (string) DB::table('cash_handovers')->value('id'), 1400));

    expect(DB::table('alerts')->where('type', 'handover_gap')->count())->toBe(1);
});

it('bloque, fait expliquer et débloque la caisse tout ou rien', function () {
    sellCash('PF-0001', 10, 1500);

    Faults::assertAtomic(fn () => expect(app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1, '500' => 2]), 10000))->toBeFalse());
    expect(DB::table('cash_sessions')->value('status'))->toBe('blocked');

    Faults::assertAtomic(fn () => app(ExplainCashBlock::class)->handle(saleUser('caissiere'), salesAtomicSession(), BlockReason::Counting, 'Une pièce oubliée'));
    Faults::assertAtomic(fn () => app(ReleaseCashBlock::class)->handle(saleUser('controleur.site2'), salesAtomicSession(), 'Pièce sous le tiroir', 'Recompté à deux', 11500));

    expect(DB::table('cash_sessions')->value('status'))->not->toBe('blocked');
});

it('ouvre une caisse au fond différent tout ou rien, alerte comprise', function () {
    app(CloseCashSession::class)->handle(saleUser('caissiere'), CashCount::of(['10000' => 1]), 10000);

    Faults::assertAtomic(fn () => app(OpenCashSession::class)->handle(saleUser('boutiquier'), saleSite(), 9500));

    expect(DB::table('alerts')->where('type', 'opening_gap')->count())->toBe(1);
});

function salesAtomicLevel(string $sku): string
{
    return (string) DB::table('stock_levels')->where('warehouse_id', shelf())->where('product_id', saleSku($sku))->value('quantity');
}
