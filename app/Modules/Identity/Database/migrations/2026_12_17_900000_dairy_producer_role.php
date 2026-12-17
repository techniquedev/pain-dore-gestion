<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retours cliente du 15/12, bloc 4 : rôle « Producteur laitier », demandes de produits laitiers du gérant
 * et validation par la direction. IdentitySeeder est idempotent ; base vide (installation neuve) : rien à faire.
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
