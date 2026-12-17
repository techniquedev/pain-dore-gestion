<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 15/12 (décisions du 17/12/2026) : emplacements autorisés d'un produit et
 * emplacement principal. Reprise : yaourts et glaces en Produits laitiers (principal) et en
 * Boulangerie-Pâtisserie ; tout le reste en Boulangerie-Pâtisserie. À compléter sur les fiches.
 */
return new class extends Migration
{
    private const LOCATIONS = ['bakery_pastry', 'grocery', 'dairy'];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->jsonb('locations')->default('["bakery_pastry"]');
            $table->string('main_location', 30)->default('bakery_pastry');
        });
        $json = "'".json_encode(self::LOCATIONS, JSON_THROW_ON_ERROR)."'::jsonb";
        DB::statement("ALTER TABLE products ADD CONSTRAINT chk_products_locations CHECK (
            jsonb_typeof(locations) = 'array' AND locations <@ {$json} AND locations @> to_jsonb(main_location::text))");

        DB::table('products')->where('type', 'finished')
            ->whereIn('category_id', DB::table('product_categories')->where('production_line', 'dairy')->select('id'))
            ->update(['locations' => '["bakery_pastry","dairy"]', 'main_location' => 'dairy']);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT chk_products_locations');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['locations', 'main_location']));
    }
};
