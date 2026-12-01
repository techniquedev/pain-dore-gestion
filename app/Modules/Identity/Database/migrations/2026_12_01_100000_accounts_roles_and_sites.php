<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 2 : comptes, rôles et sites.
 * - users : PIN haché, dernière connexion, verrouillage jusqu'au déverrouillage
 *   par le directeur (locked_at remplace locked_until, jamais utilisé).
 * - sites : type et statut actif/désactivé (un site désactivé garde son historique).
 * - roles : « admin » devient « director », « storekeeper » devient « site_storekeeper ».
 *   Les comptes gardent leurs affectations (même ligne de rôle, code renommé).
 */
return new class extends Migration
{
    /** ancien code => [nouveau code, nouveau libellé] */
    private const RENAMED_ROLES = [
        'admin' => ['director', 'Directeur Général'],
        'storekeeper' => ['site_storekeeper', 'Magasinier de site'],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pin_hash')->nullable()->after('password');   // Argon2id, jamais le PIN en clair
            $table->dateTime('last_login_at', 6)->nullable()->after('failed_login_count');
            $table->dateTime('locked_at', 6)->nullable()->after('last_login_at');
            $table->dropColumn('locked_until');
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->string('type', 20)->default('shop')->after('name');
            $table->boolean('is_active')->default(true)->after('type');
        });
        DB::statement("ALTER TABLE sites ADD CONSTRAINT chk_sites_type CHECK (type IN ('headquarters', 'production', 'shop'))");

        foreach (self::RENAMED_ROLES as $old => [$new, $label]) {
            $this->renameRole($old, $new, $label);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMED_ROLES as $old => [$new]) {
            $this->renameRole($new, $old, $old === 'admin' ? 'Administrateur' : 'Magasinier');
        }

        DB::statement('ALTER TABLE sites DROP CONSTRAINT chk_sites_type');
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['type', 'is_active']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('locked_until', 6)->nullable();
            $table->dropColumn(['pin_hash', 'last_login_at', 'locked_at']);
        });
    }

    private function renameRole(string $from, string $to, string $label): void
    {
        if (DB::table('roles')->where('code', $to)->exists()) {
            return;     // déjà créé par le seeder : on ne fusionne pas deux rôles
        }
        DB::table('roles')->where('code', $from)->update([
            'code' => $to, 'label' => $label, 'version' => DB::raw('version + 1'), 'updated_at' => now('UTC'),
        ]);
    }
};
