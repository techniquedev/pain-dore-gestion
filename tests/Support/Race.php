<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Shared\Domain\BusinessRuleViolation;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Concurrence réelle pour vérifier l'isolation (le I d'ACID) : des processus séparés, chacun avec sa propre
 * connexion PostgreSQL, partent au même signal et jouent la même opération.
 *
 * Les données doivent être validées avant la course (DatabaseTruncation, pas RefreshDatabase : une
 * transaction de test resterait invisible des autres connexions). Appeler Race::cleanUp() après le test.
 */
final class Race
{
    /**
     * @param  Closure(int): mixed  $work  reçoit le numéro du processus
     * @return array<string, int> nombre de processus par issue : ok ou refused (toute autre erreur fait échouer le test)
     */
    public static function run(int $processes, Closure $work): array
    {
        if (! function_exists('pcntl_fork')) {
            Assert::markTestSkipped('Extension pcntl requise (Linux / CI).');
        }

        $dir = sys_get_temp_dir().'/paindore-race-'.uniqid();
        mkdir($dir);
        DB::disconnect();
        $pids = [];
        for ($n = 0; $n < $processes; $n++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $outcome = 'ok';
                try {
                    DB::reconnect();
                    DB::select('SELECT 1');                 // connexion ouverte avant le départ
                    while (! file_exists("{$dir}/go")) {
                        usleep(1000);
                    }
                    $work($n);
                } catch (BusinessRuleViolation) {
                    $outcome = 'refused';
                } catch (Throwable $e) {
                    $outcome = 'error: '.$e::class.' '.$e->getMessage();
                }
                file_put_contents("{$dir}/{$n}", $outcome);
                posix_kill(posix_getpid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        usleep(200_000);
        touch("{$dir}/go");
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();

        $files = glob("{$dir}/[0-9]*") ?: [];
        $counts = array_count_values(array_map(fn (string $file) => (string) file_get_contents($file), $files));
        array_map('unlink', [...$files, "{$dir}/go"]);
        rmdir($dir);
        ksort($counts);

        Assert::assertSame($processes, array_sum($counts), 'Un processus n’a pas rendu son issue.');
        $errors = array_filter(array_keys($counts), fn (string $outcome) => str_starts_with($outcome, 'error'));
        Assert::assertSame([], array_values($errors), 'Erreur inattendue dans un processus (interblocage, contrainte…).');

        return $counts;
    }

    /** Vide toute la base, sauf migrations : DatabaseTruncation ne nettoie qu'avant le test. */
    public static function cleanUp(): void
    {
        $tables = array_diff(Schema::getTableListing(schemaQualified: false), ['migrations']);
        Schema::withoutForeignKeyConstraints(function () use ($tables) {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }
        });
    }
}
