<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 2 : produits, tarifs et fiches techniques.
 * - units : libellés courts (« sac » / « sacs ») pour afficher « 19,52 sacs ».
 *   Une unité d'achat est une unité comme une autre (« Sac de 50 kg » = 50 000 g) :
 *   le facteur de conversion vers l'unité de stock se déduit de factor_to_base.
 * - products : unité d'achat, format (« 150 g », « pot 125 ml »), grammage
 *   (pour l'équivalent pain standard, RG-01), code de la fiche technique.
 * - product_prices : type de prix (détail / gros), historique daté.
 * - product_costs : coût de référence d'une matière (FCFA par unité d'achat),
 *   historisé, en attendant le CMP des achats (S6).
 * - recipes : fiche technique versionnée (code + révision), recette « EPS »
 *   (poids de pâte par unité de production) ou « standard » (pièces attendues).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->string('short_label', 30)->nullable()->after('label');     // « sac »
            $table->string('short_plural', 30)->nullable()->after('short_label'); // « sacs »
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('format', 30)->nullable()->after('name');               // 150 g, pot 125 ml
            $table->decimal('unit_weight_grams', 10, 3)->nullable()->after('format'); // grammage
            $table->binary('purchase_unit_id', 16, fixed: true)->nullable()->after('stock_unit_id');
            $table->string('recipe_code', 20)->nullable()->after('purchase_unit_id');
            $table->foreign('purchase_unit_id')->references('id')->on('units');
            $table->index('recipe_code');
        });

        Schema::table('product_prices', function (Blueprint $table) {
            $table->string('price_type', 20)->default('retail')->after('product_id');
            $table->index(['product_id', 'price_type', 'valid_to']);
        });

        Schema::create('product_costs', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('product_id');
            $table->unsignedBigInteger('amount');                   // FCFA par unité d'achat
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_to', 6)->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('product_id')->references('id')->on('products');
            $table->index(['product_id', 'valid_to']);
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->after('id');
            $table->unsignedInteger('revision')->default(1)->after('code');
            $table->string('name')->nullable()->after('revision');
            $table->string('kind', 20)->default('standard')->after('name');      // standard | eps
            $table->string('batch_label', 100)->nullable()->after('kind');      // « 1 sac de farine (50 kg) »
            $table->decimal('dough_weight_grams', 14, 3)->nullable()->after('batch_label');
            $table->unique(['code', 'revision']);
        });
        DB::statement('ALTER TABLE recipes MODIFY product_id BINARY(16) NULL');

        DB::statement("ALTER TABLE product_prices ADD CONSTRAINT chk_prices_type CHECK (price_type IN ('retail', 'wholesale'))");
        DB::statement('ALTER TABLE product_costs ADD CONSTRAINT chk_costs_period CHECK (valid_to IS NULL OR valid_to > valid_from)');
        DB::statement("ALTER TABLE recipes ADD CONSTRAINT chk_recipes_kind CHECK (kind IN ('standard', 'eps'))");
        DB::statement("ALTER TABLE recipes ADD CONSTRAINT chk_recipes_eps CHECK (kind <> 'eps' OR dough_weight_grams > 0)");
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_weight CHECK (unit_weight_grams IS NULL OR unit_weight_grams > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT chk_products_weight');
        DB::statement('ALTER TABLE recipes DROP CONSTRAINT chk_recipes_eps');
        DB::statement('ALTER TABLE recipes DROP CONSTRAINT chk_recipes_kind');
        DB::statement('ALTER TABLE product_prices DROP CONSTRAINT chk_prices_type');

        DB::table('recipes')->whereNull('product_id')->delete();
        DB::statement('ALTER TABLE recipes MODIFY product_id BINARY(16) NOT NULL');
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropUnique(['code', 'revision']);
            $table->dropColumn(['code', 'revision', 'name', 'kind', 'batch_label', 'dough_weight_grams']);
        });

        Schema::dropIfExists('product_costs');

        Schema::table('product_prices', function (Blueprint $table) {
            $table->dropIndex(['product_id', 'price_type', 'valid_to']);
            $table->dropColumn('price_type');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['purchase_unit_id']);
            $table->dropIndex(['recipe_code']);
            $table->dropColumn(['format', 'unit_weight_grams', 'purchase_unit_id', 'recipe_code']);
        });

        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['short_label', 'short_plural']);
        });
    }
};
