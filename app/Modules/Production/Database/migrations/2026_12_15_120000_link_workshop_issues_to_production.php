<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_runs', function (Blueprint $table) {
            $table->uuid('workshop_issue_id')->nullable()->unique();
            $table->integer('expected_pieces')->nullable();
        });
        DB::statement('ALTER TABLE production_batch_lines DROP CONSTRAINT chk_production_batch_lines_quantities');
        DB::statement('ALTER TABLE production_batch_lines ADD CONSTRAINT chk_production_batch_lines_quantities CHECK (
            shaped_quantity >= 0 AND (good_quantity IS NULL OR good_quantity BETWEEN 0 AND shaped_quantity))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE production_batch_lines DROP CONSTRAINT chk_production_batch_lines_quantities');
        DB::statement('ALTER TABLE production_batch_lines ADD CONSTRAINT chk_production_batch_lines_quantities CHECK (
            (shaped_quantity > 0 OR (shaped_quantity = 0 AND good_quantity = 0))
            AND (good_quantity IS NULL OR good_quantity BETWEEN 0 AND shaped_quantity))');
        Schema::table('production_runs', function (Blueprint $table) {
            $table->dropUnique(['workshop_issue_id']);
            $table->dropColumn(['workshop_issue_id', 'expected_pieces']);
        });
    }
};
