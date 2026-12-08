<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 3, production (US-03, US-04, US-05, US-23).
 * Une fabrication (production_runs) consomme des matières et donne des lots : un seul
 * pour une pétrissée, avec une ligne par format ; un par produit pour les autres lignes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_runs', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('line', 20);
            $table->uuidRef('workshop_id');
            $table->dateTime('produced_at', 6);
            // Pétrissée seulement (RG-01).
            $table->decimal('dough_grams', 14, 3)->nullable();
            $table->decimal('eps', 14, 2)->nullable();
            $table->decimal('flour_bags', 14, 3)->nullable();
            $table->decimal('yield_per_bag', 14, 2)->nullable();
            $table->integer('min_yield')->nullable();       // seuil en vigueur à la saisie
            $table->text('comment')->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('workshop_id')->references('id')->on('warehouses');
            $table->index(['workshop_id', 'produced_at']);
        });
        DB::statement("ALTER TABLE production_runs ADD CONSTRAINT chk_production_runs_line CHECK (line IN ('bakery', 'pastry', 'dairy'))");

        Schema::create('production_run_inputs', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('run_id');
            $table->uuidRef('product_id');
            $table->decimal('quantity', 14, 3);              // consommé, unité de stock
            $table->decimal('expected_quantity', 14, 3)->nullable();   // théorique, si toutes les recettes existent
            $table->commonColumns(siteScoped: false);
            $table->foreign('run_id')->references('id')->on('production_runs');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['run_id', 'product_id']);
        });

        Schema::create('production_batches', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('run_id');
            $table->string('line', 20);
            $table->string('category', 100);                 // nom au moment de la fabrication
            $table->string('status', 20)->default('created');
            $table->date('manufactured_on');
            $table->date('expires_on')->nullable();
            $table->integer('shaped_total');
            $table->integer('good_total')->nullable();
            $table->integer('scrap_total')->nullable();
            $table->decimal('max_scrap_percent', 5, 2)->nullable();    // seuil en vigueur à la cuisson
            $table->dateTime('oven_at', 6)->nullable();
            $table->dateTime('baked_at', 6)->nullable();
            $table->uuid('kneaded_by');                      // pétrissée, ou auteur de la fabrication
            $table->uuid('baked_by')->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('run_id')->references('id')->on('production_runs');
            $table->index(['site_id', 'status']);
            $table->index(['site_id', 'manufactured_on']);
        });
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_line CHECK (line IN ('bakery', 'pastry', 'dairy'))");
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_status CHECK (status IN ('created', 'in_oven', 'baked', 'stocked', 'closed'))");
        // RG-02 : un lot cuit, mis en stock ou clôturé respecte l'égalité.
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_balance CHECK (
            status IN ('created', 'in_oven') OR (good_total IS NOT NULL AND scrap_total IS NOT NULL AND shaped_total = good_total + scrap_total))");

        Schema::create('production_batch_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('batch_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->decimal('unit_weight_grams', 14, 3)->nullable();
            $table->integer('shaped_quantity');
            $table->integer('good_quantity')->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('batch_id')->references('id')->on('production_batches');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['batch_id', 'product_id']);
        });
        DB::statement('ALTER TABLE production_batch_lines ADD CONSTRAINT chk_production_batch_lines_quantities CHECK (
            shaped_quantity > 0 AND (good_quantity IS NULL OR good_quantity BETWEEN 0 AND shaped_quantity))');

        Schema::create('production_scraps', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('batch_line_id');
            $table->integer('quantity');
            $table->string('reason', 20);
            $table->string('note', 200)->nullable();
            $table->string('photo_path');                    // obligatoire : compense la fin du contrôle croisé au four
            $table->commonColumns(siteScoped: false);
            $table->foreign('batch_line_id')->references('id')->on('production_batch_lines');
            $table->index('batch_line_id');
        });
        DB::statement("ALTER TABLE production_scraps ADD CONSTRAINT chk_production_scraps_reason CHECK (reason IN ('burnt', 'deformed', 'dropped', 'other'))");
        DB::statement('ALTER TABLE production_scraps ADD CONSTRAINT chk_production_scraps_quantity CHECK (quantity > 0)');

        // Seuils : site_id null = valeur globale ; colonne null = valeur par défaut (config/pain_dore.php).
        Schema::create('production_thresholds', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->integer('min_eps_per_bag')->nullable();
            $table->decimal('max_scrap_percent', 5, 2)->nullable();
            $table->decimal('max_recipe_gap_percent', 5, 2)->nullable();
            $table->decimal('max_consumption_gap_percent', 5, 2)->nullable();
            $table->commonColumns(siteScoped: true, nullableSite: true);
        });
        DB::statement('CREATE UNIQUE INDEX production_thresholds_scope_unique ON production_thresholds (site_id) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        foreach (['production_thresholds', 'production_scraps', 'production_batch_lines', 'production_batches', 'production_run_inputs', 'production_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
