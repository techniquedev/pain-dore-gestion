<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 3.
 * - workshop_issues : bons de sortie du magasin du site vers un atelier (US-20).
 * - alerts : une alerte ne concerne plus seulement un bon de livraison ; transfer_id
 *   devient un sujet (bon, lot de production, journée d'atelier).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_issues', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('from_warehouse_id');
            $table->uuidRef('workshop_id');
            $table->string('status', 20)->default('issued');
            $table->uuid('decided_by')->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->string('refusal_reason', 500)->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('from_warehouse_id')->references('id')->on('warehouses');
            $table->foreign('workshop_id')->references('id')->on('warehouses');
            $table->index(['workshop_id', 'status', 'decided_at']);
        });
        DB::statement("ALTER TABLE workshop_issues ADD CONSTRAINT chk_workshop_issues_status CHECK (status IN ('issued', 'confirmed', 'refused'))");
        DB::statement("ALTER TABLE workshop_issues ADD CONSTRAINT chk_workshop_issues_refusal CHECK (status <> 'refused' OR refusal_reason IS NOT NULL)");

        Schema::create('workshop_issue_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('issue_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->decimal('quantity', 14, 3);   // unité de stock
            $table->commonColumns(siteScoped: false);
            $table->foreign('issue_id')->references('id')->on('workshop_issues');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['issue_id', 'product_id']);
        });
        DB::statement('ALTER TABLE workshop_issue_lines ADD CONSTRAINT chk_workshop_issue_lines_quantity CHECK (quantity > 0)');

        Schema::table('alerts', function (Blueprint $table) {
            $table->string('subject_type', 30)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->string('subject_number', 50)->nullable();
        });
        DB::statement("UPDATE alerts SET subject_type = 'transfer', subject_id = t.id, subject_number = t.number FROM stock_transfers t WHERE t.id = alerts.transfer_id");
        Schema::table('alerts', function (Blueprint $table) {
            $table->string('subject_type', 30)->nullable(false)->change();
            $table->uuid('subject_id')->nullable(false)->change();
            $table->string('subject_number', 50)->nullable(false)->change();
            $table->dropForeign(['transfer_id']);
            $table->dropColumn('transfer_id');
            $table->index(['type', 'subject_number']);
        });
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ('gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap'))");
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_subject CHECK (subject_type IN ('transfer', 'production_batch', 'workshop_day'))");
    }

    public function down(): void
    {
        // L'ancien schéma ne connaît que les alertes de livraison.
        DB::table('alerts')->where('subject_type', '<>', 'transfer')->delete();
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_subject');
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ('gap', 'damage'))");
        Schema::table('alerts', fn (Blueprint $table) => $table->uuid('transfer_id')->nullable());
        DB::statement('UPDATE alerts SET transfer_id = subject_id');
        Schema::table('alerts', function (Blueprint $table) {
            $table->uuid('transfer_id')->nullable(false)->change();
            $table->foreign('transfer_id')->references('id')->on('stock_transfers');
            $table->dropIndex(['type', 'subject_number']);
            $table->dropColumn(['subject_type', 'subject_id', 'subject_number']);
        });
        Schema::dropIfExists('workshop_issue_lines');
        Schema::dropIfExists('workshop_issues');
    }
};
