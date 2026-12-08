<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 3, ce que la production doit savoir du catalogue :
 * - products.shelf_life_days : durée de conservation, pour la date limite d'un lot ;
 * - products.is_flour : matière comptée en sacs dans le rendement (RG-01) ;
 * - product_categories.production_line : atelier qui fabrique la catégorie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->integer('shelf_life_days')->nullable();
            $table->boolean('is_flour')->default(false);
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_shelf_life CHECK (shelf_life_days IS NULL OR shelf_life_days >= 0)');
        DB::table('products')->where('type', 'raw')->where('name', 'ilike', 'farine%')->update(['is_flour' => true]);

        Schema::table('product_categories', fn (Blueprint $table) => $table->string('production_line', 20)->default('pastry'));
        DB::statement("ALTER TABLE product_categories ADD CONSTRAINT chk_categories_line CHECK (production_line IN ('bakery', 'pastry', 'dairy'))");
        DB::table('product_categories')->where('name', 'Boulangerie')->update(['production_line' => 'bakery']);
        DB::table('product_categories')->whereIn('name', ['Yaourt', 'Glace'])->update(['production_line' => 'dairy']);
    }

    public function down(): void
    {
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropColumn('production_line'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['shelf_life_days', 'is_flour']));
    }
};
