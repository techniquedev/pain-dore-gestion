<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La directrice et le gérant débloquent aussi les caisses (décision du 24/12/2026).
 * IdentitySeeder est idempotent ; base vide (installation neuve) : rien à faire.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('roles')->exists()) {
            (new IdentitySeeder)->run();
        }
    }

    public function down(): void
    {
        // Rien : les rôles et permissions par défaut restent ceux du code.
    }
};
