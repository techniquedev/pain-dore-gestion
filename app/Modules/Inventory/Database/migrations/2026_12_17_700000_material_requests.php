<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 15/12, bloc 3.
 * - material_requests : demande du responsable de production pour l'atelier d'un site de production ;
 *   le magasinier général y répond par un bon de sortie (workshop_issues.request_id).
 * - workshop_issues.days : un bon peut couvrir plusieurs jours.
 * - Alertes : pâtons non retrouvés au four, écart sur la production reçue par un site.
 */
return new class extends Migration
{
    private const TYPES = "'gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap', 'expiry_j2', 'expiry_j1', 'cash_gap', 'handover_gap', 'unissued_consumption', 'remittance_gap', 'opening_gap'";

    public function up(): void
    {
        Schema::create('material_requests', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('workshop_id');                  // site_id : celui de l'atelier
            $table->string('status', 20)->default('requested');
            $table->date('needed_on');
            $table->integer('days')->default(1);
            $table->string('comment', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('workshop_id')->references('id')->on('warehouses');
            $table->index(['status', 'needed_on']);
        });
        DB::statement("ALTER TABLE material_requests ADD CONSTRAINT chk_material_requests_status CHECK (status IN ('requested', 'prepared', 'received', 'cancelled'))");
        DB::statement('ALTER TABLE material_requests ADD CONSTRAINT chk_material_requests_days CHECK (days BETWEEN 1 AND 31)');

        Schema::create('material_request_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('request_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->decimal('quantity', 14, 3);              // unité de stock
            $table->commonColumns(siteScoped: false);
            $table->foreign('request_id')->references('id')->on('material_requests');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['request_id', 'product_id']);
        });
        DB::statement('ALTER TABLE material_request_lines ADD CONSTRAINT chk_material_request_lines_quantity CHECK (quantity > 0)');

        Schema::table('workshop_issues', function (Blueprint $table) {
            $table->uuid('request_id')->nullable()->index();
            $table->integer('days')->default(1);
            $table->foreign('request_id')->references('id')->on('material_requests');
        });
        DB::statement('ALTER TABLE workshop_issues ADD CONSTRAINT chk_workshop_issues_days CHECK (days BETWEEN 1 AND 31)');

        $this->types(self::TYPES.", 'dough_gap', 'dispatch_gap'");
    }

    public function down(): void
    {
        DB::table('alerts')->whereIn('type', ['dough_gap', 'dispatch_gap'])->delete();
        $this->types(self::TYPES);
        DB::statement('ALTER TABLE workshop_issues DROP CONSTRAINT chk_workshop_issues_days');
        Schema::table('workshop_issues', function (Blueprint $table) {
            $table->dropForeign(['request_id']);
            $table->dropColumn(['request_id', 'days']);
        });
        Schema::dropIfExists('material_request_lines');
        Schema::dropIfExists('material_requests');
    }

    private function types(string $types): void
    {
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ({$types}))");
    }
};
