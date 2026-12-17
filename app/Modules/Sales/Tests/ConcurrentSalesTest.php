<?php

declare(strict_types=1);

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\Payment;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;

/*
 * Ventes simultanées dans des processus séparés : 10 caisses vendent la même pièce,
 * il en reste 6. Voir ConcurrentStockMovementTest pour le nettoyage de la base.
 */
uses(DatabaseTruncation::class);

afterEach(function () {
    $tables = array_diff(Schema::getTableListing(schemaQualified: false), ['migrations']);
    Schema::withoutForeignKeyConstraints(function () use ($tables) {
        foreach ($tables as $table) {
            DB::table($table)->truncate();
        }
    });
});

it('ne vend que les pièces en stock quand 10 caisses encaissent en même temps', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Extension pcntl requise (Linux / CI).');
    }

    $f = Fixtures::bakery(allowNegative: true);
    Fixtures::central();
    DB::table('warehouses')->where('id', $f['warehouse'])->update(['type' => 'bakery_pastry']);
    DB::table('products')->where('id', $f['product'])->update(['type' => 'finished']);
    DB::table('product_prices')->insert([
        'id' => Id::generate(), 'product_id' => $f['product'], 'price_type' => 'retail', 'amount' => 150,
        'valid_from' => now('UTC'), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
    ]);
    app(RecordStockMovement::class)->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], MovementType::In, '6')]);
    $cashiers = [];
    for ($n = 0; $n < 10; $n++) {
        $cashiers[$n] = Fixtures::user('cashier', $f['site']);
        app(OpenCashSession::class)->handle($cashiers[$n], $f['warehouse'], 0);
    }

    $dir = sys_get_temp_dir().'/paindore-sales-'.uniqid();
    mkdir($dir);
    DB::disconnect();
    $pids = [];
    foreach ($cashiers as $n => $cashier) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            $outcome = 'ok';
            try {
                DB::reconnect();
                app(RecordSale::class)->handle($cashier, Id::generate(), [$f['product'] => 1], Payment::cash(150), 150);
            } catch (BusinessRuleViolation) {
                $outcome = 'refused';
            } catch (Throwable $e) {
                $outcome = 'error: '.$e->getMessage();
            }
            file_put_contents("{$dir}/{$n}", $outcome);
            posix_kill(posix_getpid(), SIGKILL);
        }
        $pids[] = $pid;
    }
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }
    DB::reconnect();

    $files = glob("{$dir}/*") ?: [];
    $counts = array_count_values(array_map(fn ($file) => (string) file_get_contents($file), $files));
    array_map('unlink', $files);
    rmdir($dir);
    ksort($counts);

    expect($counts)->toBe(['ok' => 6, 'refused' => 4])
        ->and(Fixtures::level($f['warehouse'], $f['product']))->toBe('0.000')
        ->and(DB::table('sales')->distinct()->count('number'))->toBe(6);
})->group('concurrency');
