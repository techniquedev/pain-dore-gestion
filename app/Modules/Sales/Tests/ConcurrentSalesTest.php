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
 * Mouvements simultanés dans des processus séparés : 6 ventes d'une pièce à la caisse, prises dans deux
 * emplacements (3 pièces chacun), contre 4 sorties du premier emplacement. Il y a 6 pièces en tout. Voir ConcurrentStockMovementTest pour le nettoyage de la base.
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

it('ne vend que les pièces en stock quand ventes et sorties se disputent les emplacements', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Extension pcntl requise (Linux / CI).');
    }

    $f = Fixtures::bakery(allowNegative: true);
    Fixtures::central();
    DB::table('warehouses')->where('id', $f['warehouse'])->update(['type' => 'bakery_pastry']);
    DB::table('products')->where('id', $f['product'])->update([
        'type' => 'finished', 'locations' => '["bakery_pastry","grocery"]', 'main_location' => 'bakery_pastry',
    ]);
    $second = Id::generate();
    DB::table('warehouses')->insert(['id' => $second, 'site_id' => $f['site'], 'code' => 'SITE-90-E02', 'name' => 'Alimentation générale', 'type' => 'grocery', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
    DB::table('product_prices')->insert([
        'id' => Id::generate(), 'product_id' => $f['product'], 'price_type' => 'retail', 'amount' => 150,
        'valid_from' => now('UTC'), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
    ]);
    app(RecordStockMovement::class)->handle($f['admin'], array_map(
        fn (string $w) => new MovementLine($w, $f['product'], MovementType::In, '3'), [$f['warehouse'], $second],
    ));
    app(OpenCashSession::class)->handle($f['cashier'], $f['site'], 0);

    $dir = sys_get_temp_dir().'/paindore-sales-'.uniqid();
    mkdir($dir);
    DB::disconnect();
    $pids = [];
    for ($n = 0; $n < 10; $n++) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            $outcome = 'ok';
            try {
                DB::reconnect();
                if ($n % 5 < 3) {
                    app(RecordSale::class)->handle($f['cashier'], Id::generate(), [$f['product'] => 1], Payment::cash(150), 150);
                } else {
                    app(RecordStockMovement::class)->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], MovementType::Out, '1', neverNegative: true)]);
                }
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

    // Quel que soit l'ordre : une vente passe tant qu'il reste une pièce dans l'un des deux emplacements.
    $out = -(int) DB::table('stock_movements')->where('type', 'out')->whereNull('reference_type')->sum('quantity');
    expect($counts)->toBe(['ok' => 6, 'refused' => 4])
        ->and(Fixtures::level($f['warehouse'], $f['product']))->toBe('0.000')
        ->and(Fixtures::level($second, $f['product']))->toBe('0.000')
        ->and(DB::table('sales')->distinct()->count('number'))->toBe(6 - $out);
})->group('concurrency');
