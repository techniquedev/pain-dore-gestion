<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Shared\Application\CodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retours cliente du 03/12, décisions du 07/12/2026.
 * - Sites recodés SITE-01, SITE-02… (la Direction Générale en dernier).
 * - Rôle « controller » supprimé, avec ses affectations et son compte de démonstration.
 * - Rôle « sales_agent » et nouvelles permissions (IdentitySeeder, idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        $sites = DB::table('sites')->orderByRaw("CASE WHEN type = 'headquarters' THEN 1 ELSE 0 END")->orderBy('code')->pluck('id');
        // Deux passes : un nouveau code peut être l'ancien code d'un autre site.
        foreach ($sites as $i => $id) {
            DB::table('sites')->where('id', $id)->update(['code' => "TMP-{$i}"]);
        }
        foreach ($sites as $i => $id) {
            DB::table('sites')->where('id', $id)->update(['code' => sprintf('SITE-%02d', $i + 1)]);
        }
        if ($sites->isNotEmpty()) {
            CodeGenerator::reserve(CodeGenerator::SITE, $sites->count());
        }

        $controller = DB::table('roles')->where('code', 'controller')->value('id');
        if ($controller !== null) {
            DB::table('user_site_roles')->where('role_id', $controller)->delete();
            DB::table('roles')->where('id', $controller)->delete();   // role_permission suit (cascade)
        }
        DB::table('users')->where('email', 'controleur@paindore.demo')->update(['is_active' => false, 'deleted_at' => now('UTC')]);

        if (DB::table('roles')->exists()) {
            (new IdentitySeeder)->run();
        }
    }

    public function down(): void
    {
        // Les anciens codes saisis et le rôle supprimé ne sont pas restaurés.
    }
};
