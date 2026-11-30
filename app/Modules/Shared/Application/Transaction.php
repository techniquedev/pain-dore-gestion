<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Point d'entrée unique pour les transactions des Actions.
 * Laravel rejoue la transaction en cas d'interblocage ou d'erreur de
 * concurrence (SQLSTATE 40001 / 1213) : 3 tentatives au total.
 */
final class Transaction
{
    public const ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        return DB::transaction($callback, self::ATTEMPTS);
    }

    /** Exécute après validation (mail, PDF, appel réseau). Jamais dans la transaction. */
    public static function afterCommit(Closure $callback): void
    {
        DB::afterCommit($callback);
    }
}
