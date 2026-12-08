<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Semaine 3 : le rôle « oven_operator » (Enfourneur) disparaît avec ses affectations
 * et son compte de démonstration ; le boulanger fait la pétrissée et la cuisson.
 * Permissions de production attribuées aux rôles existants (IdentitySeeder, idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = DB::table('roles')->where('code', 'oven_operator')->value('id');
        if ($role !== null) {
            DB::table('user_site_roles')->where('role_id', $role)->delete();
            DB::table('roles')->where('id', $role)->delete();   // role_permission suit (cascade)
        }
        DB::table('users')->where('email', 'enfourneur@paindore.demo')->update(['is_active' => false, 'deleted_at' => now('UTC')]);

        if (DB::table('roles')->exists()) {
            (new IdentitySeeder)->run();
        }
    }

    public function down(): void
    {
        // Le rôle supprimé n'est pas restauré.
    }
};
