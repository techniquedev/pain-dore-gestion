<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Un responsable de production par site (décision du 18/12/2026) : la permission production.batch.view_all_sites
 * disparaît, il ne voit plus que le site de son compte. IdentitySeeder remet les rôles et les libellés à jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }
        (new IdentitySeeder)->run();
        $old = DB::table('permissions')->where('name', 'production.batch.view_all_sites')->value('id');
        DB::table('role_permission')->where('permission_id', $old)->delete();
        DB::table('permissions')->where('id', $old)->delete();
    }

    public function down(): void
    {
        // Rien : les rôles et permissions par défaut restent ceux du code.
    }
};
