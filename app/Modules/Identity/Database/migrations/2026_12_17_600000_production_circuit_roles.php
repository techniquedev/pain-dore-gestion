<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retours cliente du 15/12, bloc 3 : rôle « Responsable de production », rôle « Enfourneur » recréé,
 * boulanger sans cuisson, pâtissier sans yaourts ni glaces, caissière qui peut saisir une commande.
 * L'ancien compte de démonstration de l'enfourneur, masqué le 07/12/2026, est rouvert avec son rôle.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }
        (new IdentitySeeder)->run();

        $user = DB::table('users')->where('email', 'enfourneur@paindore.demo')->value('id');
        $site = DB::table('sites')->where('code', 'SITE-01')->value('id');
        if ($user !== null && $site !== null) {
            DB::table('users')->where('id', $user)->update(['is_active' => true, 'deleted_at' => null]);
            DB::table('user_site_roles')->insertOrIgnore([
                'id' => App\Modules\Shared\Domain\Id::generate(), 'user_id' => $user, 'site_id' => $site,
                'role_id' => DB::table('roles')->where('code', 'oven_operator')->value('id'),
                'version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        }
    }

    public function down(): void
    {
        // Rien : les rôles et permissions par défaut restent ceux du code.
    }
};
