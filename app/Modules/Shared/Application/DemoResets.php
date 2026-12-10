<?php

declare(strict_types=1);

namespace App\Modules\Shared\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jetons DEMO_RESET déjà appliqués (table demo_resets), lus et écrits par la commande demo:reset.
 */
final class DemoResets
{
    public function applied(string $token): bool
    {
        return Schema::hasTable('demo_resets') && DB::table('demo_resets')->where('token', $token)->exists();
    }

    public function record(string $token): void
    {
        DB::table('demo_resets')->insert(['token' => $token, 'reset_at' => now()]);
    }
}
