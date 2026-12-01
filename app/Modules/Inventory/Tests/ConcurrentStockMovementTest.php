<?php

declare(strict_types=1);

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures;

/*
 * Test de concurrence exigé par l'architecture : sorties simultanées sur le
 * même produit, dans des processus séparés (vraies connexions MariaDB).
 * Stock initial 20, 25 caisses vendent 1 en même temps :
 * exactement 20 réussissent, 5 sont refusées, niveau final 0, jamais négatif.
 */
uses(DatabaseTruncation::class);

/*
 * DatabaseTruncation vide la base AVANT le test, pas après : ses données
 * validées (site COT01, emplacements, produits) restaient visibles des tests
 * suivants en RefreshDatabase, qui ne font que des transactions annulées.
 * On laisse donc la base vide derrière nous (toutes les tables sauf migrations).
 */
afterEach(function () {
    $tables = array_diff(
        Schema::getTableListing(DB::getDatabaseName(), schemaQualified: false),
        ['migrations'],
    );

    Schema::withoutForeignKeyConstraints(function () use ($tables) {
        foreach ($tables as $table) {
            DB::table($table)->truncate();
        }
    });
});

it('reste exact sous 25 sorties simultanées', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Extension pcntl requise (Linux / CI).');
    }

    $f = Fixtures::bakery();
    app(RecordStockMovement::class)->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], MovementType::In, '20')]);

    $dir = sys_get_temp_dir().'/paindore-concurrency-'.uniqid();
    mkdir($dir);
    DB::disconnect(); // aucun socket partagé entre parent et enfants

    $pids = [];
    for ($n = 0; $n < 25; $n++) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            $outcome = 'ok';
            try {
                DB::reconnect();
                app(CurrentSite::class)->set($f['site']);
                app(RecordStockMovement::class)->handle($f['admin'], [
                    new MovementLine($f['warehouse'], $f['product'], MovementType::Out, '1'),
                ]);
            } catch (BusinessRuleViolation) {
                $outcome = 'refused';
            } catch (Throwable $e) {
                $outcome = 'error: '.$e->getMessage();
            }
            file_put_contents("{$dir}/{$n}", $outcome);
            posix_kill(posix_getpid(), SIGKILL); // pas de destructeurs ni de shutdown PHPUnit dans l'enfant
        }
        $pids[] = $pid;
    }
    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }
    DB::reconnect();

    $outcomes = array_map(fn ($file) => file_get_contents($file), glob("{$dir}/*"));
    array_map('unlink', glob("{$dir}/*"));
    rmdir($dir);

    $counts = array_count_values($outcomes);
    ksort($counts);

    expect($counts)->toBe(['ok' => 20, 'refused' => 5])
        ->and(Fixtures::level($f['warehouse'], $f['product']))->toBe('0.000')
        ->and(DB::table('stock_movements')->where('type', 'out')->count())->toBe(20);

    $this->artisan('inventory:verify')->assertSuccessful();
})->group('concurrency');
