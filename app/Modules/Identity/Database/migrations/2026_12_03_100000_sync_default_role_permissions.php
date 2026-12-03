<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Resynchronise les permissions des rôles par défaut avec Permissions::defaultRoles().
 * Une base seedée avant le commit 81ce39c laissait au Responsable Achats
 * (purchasing) le seul catalog.product.view : « Rôles & droits » affichait
 * « Accueil uniquement » et Magasin & stocks / Mouvements restaient fermés.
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
        // Rien : les permissions par défaut restent celles du code.
    }
};
