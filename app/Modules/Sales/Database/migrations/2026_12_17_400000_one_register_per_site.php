<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une seule caisse par site, qui vend les trois emplacements (décision du 17/12/2026) : la session
 * n'est plus liée à un emplacement. Ce qui est sorti, et d'où, reste lisible dans stock_movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->dropForeign(['warehouse_id']);
            $table->dropColumn('warehouse_id');
        });
    }

    /** Les sessions reviennent à l'emplacement Boulangerie-Pâtisserie de leur site. */
    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->uuid('warehouse_id')->nullable();
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
        });
        DB::statement("UPDATE cash_sessions c SET warehouse_id = w.id FROM warehouses w
            WHERE w.site_id = c.site_id AND w.type = 'bakery_pastry' AND w.deleted_at IS NULL");
        Schema::table('cash_sessions', fn (Blueprint $table) => $table->uuid('warehouse_id')->nullable(false)->change());
    }
};
