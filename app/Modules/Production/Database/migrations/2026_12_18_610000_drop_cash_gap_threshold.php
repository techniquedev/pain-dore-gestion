<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plus de tolérance d'écart de caisse : le moindre écart bloque la caisse (décision du 18/12/2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_thresholds', fn (Blueprint $table) => $table->dropColumn('max_cash_gap'));
    }

    public function down(): void
    {
        Schema::table('production_thresholds', fn (Blueprint $table) => $table->bigInteger('max_cash_gap')->nullable());
        DB::statement('ALTER TABLE production_thresholds ADD CONSTRAINT chk_production_thresholds_cash_gap CHECK (max_cash_gap >= 0)');
    }
};
