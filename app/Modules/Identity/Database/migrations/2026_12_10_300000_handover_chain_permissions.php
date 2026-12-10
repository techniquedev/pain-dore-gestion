<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remise des recettes en deux étapes (décision du 10/12/2026) : sales.handover.confirm quitte le rôle
 * director (seul le gérant du site reçoit l'argent des vendeurs) et sales.remittance.confirm lui est
 * donné (versement du gérant). IdentitySeeder est idempotent ; base vide : rien à faire.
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
