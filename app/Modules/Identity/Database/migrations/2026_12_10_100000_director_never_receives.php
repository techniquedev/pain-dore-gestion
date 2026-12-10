<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La direction ne réceptionne plus les bons de livraison (décision du 10/12/2026) :
 * inventory.delivery.receive quitte le rôle director. IdentitySeeder est idempotent ; base vide : rien à faire.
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
