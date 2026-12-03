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
        Schema::create('units', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('code', 10)->unique();               // kg, g, L, mL, pc
            $table->string('label', 50);
            $table->string('base_code', 10);                    // unité de base : g, mL, pc
            $table->decimal('factor_to_base', 14, 3);           // kg -> 1000.000 g
            $table->commonColumns(siteScoped: false, softDeletes: true);
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('name');
            $table->string('kind', 20);
            $table->commonColumns(siteScoped: false, softDeletes: true);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('sku', 40)->unique();
            $table->string('name');
            $table->string('type', 20);
            $table->uuidRef('category_id')->nullable();
            $table->uuidRef('stock_unit_id');
            $table->decimal('alert_threshold', 14, 3)->default(0);
            $table->boolean('allow_negative_stock')->default(false);
            $table->boolean('is_active')->default(true);
            $table->commonColumns(siteScoped: false, softDeletes: true);   // référentiel commun à l'enseigne
            $table->foreign('category_id')->references('id')->on('product_categories');
            $table->foreign('stock_unit_id')->references('id')->on('units');
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('product_id');
            $table->bigInteger('amount');               // francs CFA entiers
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_to', 6)->nullable();
            $table->commonColumns(siteScoped: true, nullableSite: true);   // NULL = prix enseigne
            $table->foreign('product_id')->references('id')->on('products');
            $table->index(['product_id', 'site_id', 'valid_from']);
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('product_id');                      // produit fini
            $table->decimal('yield_quantity', 14, 3);           // rendement d'une fournée
            $table->uuidRef('yield_unit_id');
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->commonColumns(siteScoped: false, softDeletes: true);
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('yield_unit_id')->references('id')->on('units');
        });

        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('recipe_id');
            $table->uuidRef('ingredient_id');                   // matière première (products.type = raw)
            $table->decimal('quantity', 14, 3);
            $table->uuidRef('unit_id');
            $table->smallInteger('position')->default(0);
            $table->commonColumns(siteScoped: false);
            $table->foreign('recipe_id')->references('id')->on('recipes')->cascadeOnDelete();
            $table->foreign('ingredient_id')->references('id')->on('products');
            $table->foreign('unit_id')->references('id')->on('units');
            $table->unique(['recipe_id', 'ingredient_id']);
        });

        DB::statement("ALTER TABLE product_categories ADD CONSTRAINT chk_categories_kind CHECK (kind IN ('finished', 'raw'))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT chk_products_type CHECK (type IN ('finished', 'raw'))");
        DB::statement('ALTER TABLE product_prices ADD CONSTRAINT chk_prices_amount CHECK (amount >= 0)');
        DB::statement('ALTER TABLE units ADD CONSTRAINT chk_units_factor CHECK (factor_to_base > 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_threshold CHECK (alert_threshold >= 0)');
        DB::statement('ALTER TABLE product_prices ADD CONSTRAINT chk_prices_period CHECK (valid_to IS NULL OR valid_to > valid_from)');
        DB::statement('ALTER TABLE recipes ADD CONSTRAINT chk_recipes_yield CHECK (yield_quantity > 0)');
        DB::statement('ALTER TABLE recipe_lines ADD CONSTRAINT chk_recipe_lines_qty CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('units');
    }
};
