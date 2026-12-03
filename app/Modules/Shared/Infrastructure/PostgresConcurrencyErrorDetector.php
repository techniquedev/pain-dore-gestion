<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure;

use Illuminate\Database\ConcurrencyErrorDetector;
use PDOException;
use Throwable;

/**
 * Erreurs de concurrence à rejouer (Transaction::run) : sérialisation (40001)
 * et interblocage (40P01), reconnus au SQLSTATE et non au message, que
 * PostgreSQL traduit selon lc_messages (« blocage mortel détecté »).
 */
final class PostgresConcurrencyErrorDetector extends ConcurrencyErrorDetector
{
    private const SQLSTATES = ['40001', '40P01'];

    public function causedByConcurrencyError(Throwable $e): bool
    {
        if ($e instanceof PDOException && in_array((string) $e->getCode(), self::SQLSTATES, true)) {
            return true;
        }

        return parent::causedByConcurrencyError($e);
    }
}
