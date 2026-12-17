<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 15/12 (décisions du 17/12/2026).
 * - Chaque site dit ce qu'il produit : boulangerie, pâtisserie, produits laitiers. Les cases des
 *   sites existants sont remplies par la migration des emplacements (module Inventory).
 * - Le rôle « Magasinier de site » disparaît avec ses affectations et ses comptes de démonstration.
 *   Permissions par défaut resynchronisées (IdentitySeeder, idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('produces_bakery')->default(false);
            $table->boolean('produces_pastry')->default(false);
            $table->boolean('produces_dairy')->default(false);
        });

        $role = DB::table('roles')->where('code', 'site_storekeeper')->value('id');
        if ($role !== null) {
            DB::table('user_site_roles')->where('role_id', $role)->delete();
            DB::table('roles')->where('id', $role)->delete();   // role_permission suit (cascade)
        }
        DB::table('users')->whereIn('email', ['magasinier.site@paindore.demo', 'magasinier.site1@paindore.demo'])
            ->update(['is_active' => false, 'deleted_at' => now('UTC')]);

        if (DB::table('roles')->exists()) {
            (new IdentitySeeder)->run();
        }
    }

    public function down(): void
    {
        // Le rôle supprimé n'est pas restauré.
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn(['produces_bakery', 'produces_pastry', 'produces_dairy']));
    }
};
