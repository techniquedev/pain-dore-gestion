<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Injection de panne pour vérifier l'atomicité d'une Action (le A d'ACID).
 *
 * L'Action est jouée plusieurs fois : la première échoue juste après sa 1re écriture SQL (insert, update,
 * delete), la deuxième après sa 2e, et ainsi de suite. Après chaque échec, toute la base doit être identique,
 * table par table, à l'état d'avant : rien d'écrit à moitié, ni mouvement sans niveau, ni vente sans ligne,
 * ni audit ou outbox orphelin, ni numéro de pièce consommé. Le dernier passage, sans panne, doit réussir.
 *
 * Une écriture faite hors de la transaction de l'Action serait détectée : elle resterait après l'échec.
 */
final class Faults
{
    /** @return int nombre d'écritures de l'Action réussie */
    public static function assertAtomic(Closure $action, int $max = 500): int
    {
        $state = (object) ['armed' => false, 'writes' => 0, 'target' => 0];
        DB::listen(function (QueryExecuted $query) use ($state) {
            if (! $state->armed || preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) !== 1) {
                return;
            }
            if (++$state->writes === $state->target) {
                $state->armed = false;
                throw new InjectedFault("Panne injectée après l'écriture {$state->target} : {$query->sql}");
            }
        });

        $before = self::snapshot();
        for ($state->target = 1; $state->target <= $max; $state->target++) {
            $state->writes = 0;
            $state->armed = true;
            try {
                $action();
            } catch (InjectedFault) {
                Assert::assertSame($before, self::snapshot(), "Écriture partielle restée en base après une panne à l'écriture {$state->target}.");

                continue;
            } finally {
                $state->armed = false;
            }

            Assert::assertGreaterThan(0, $state->writes, "L'Action n'a rien écrit : le test ne prouve rien.");

            return $state->writes;
        }

        Assert::fail("L'Action dépasse {$max} écritures.");
    }

    /**
     * Empreinte de chaque table : le contenu entier, trié, haché.
     *
     * @return array<string, string>
     */
    public static function snapshot(): array
    {
        $tables = array_values(array_diff(Schema::getTableListing(schemaQualified: false), ['migrations']));
        sort($tables);
        $sql = implode(' UNION ALL ', array_map(
            fn (string $t) => "SELECT '{$t}' AS t, md5(coalesce(string_agg(x::text, E'\\n' ORDER BY x::text), '')) AS h FROM \"{$t}\" x",
            $tables,
        ));

        return collect(DB::select($sql))->mapWithKeys(fn ($r) => [(string) $r->t => (string) $r->h])->all();
    }
}

final class InjectedFault extends RuntimeException {}
