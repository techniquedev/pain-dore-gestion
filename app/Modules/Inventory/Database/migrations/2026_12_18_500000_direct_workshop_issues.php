<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un seul circuit vers les ateliers (décision du 18/12/2026) : workshop_issues.direct_reason garde le motif d'une
 * sortie directe de la direction. IdentitySeeder retire inventory.issue.create au gérant et donne inventory.issue.direct
 * à la direction. Les anciens bons sans demande gardent un motif vide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshop_issues', function (Blueprint $table) {
            $table->string('direct_reason', 500)->nullable();
        });
        if (DB::table('roles')->exists()) {
            (new IdentitySeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('workshop_issues', function (Blueprint $table) {
            $table->dropColumn('direct_reason');
        });
    }
};
