<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Type d'emplacement (voir WarehouseType). Les entrepôts existants deviennent
 * « central_store », sauf l'ancienne vitrine de démonstration (VIT) en « sales_stock ».
 */
return new class extends Migration
{
    private const TYPES = [
        'central_store', 'raw_materials', 'cold_room', 'workshop_bakery',
        'workshop_pastry', 'workshop_dairy', 'finished_goods', 'sales_stock',
    ];

    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('type', 30)->default('central_store')->after('name');
        });
        DB::table('warehouses')->where('code', 'VIT')->update(['type' => 'sales_stock']);

        $list = implode(', ', array_map(fn (string $t) => "'{$t}'", self::TYPES));
        DB::statement("ALTER TABLE warehouses ADD CONSTRAINT chk_warehouses_type CHECK (type IN ({$list}))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE warehouses DROP CONSTRAINT chk_warehouses_type');
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
