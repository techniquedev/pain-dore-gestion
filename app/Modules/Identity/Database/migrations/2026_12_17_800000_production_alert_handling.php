<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nouvelle permission inventory.alert.manage_production (décisions du 17/12/2026) : le responsable de
 * production traite les alertes de production. IdentitySeeder est idempotent ; base vide
 * (installation neuve) : rien à faire.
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
        // Rien : les permissions par défaut restent celles du code.
    }
};
