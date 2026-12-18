<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Emplacements proposés par une catégorie à la création d'un article (décision du 18/12/2026).
 * Reprise d'après l'atelier et le nom ; tout le reste en Boulangerie-Pâtisserie. Les fiches
 * existantes ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', fn (Blueprint $table) => $table->jsonb('default_locations')->default('["bakery_pastry"]'));
        DB::statement("ALTER TABLE product_categories ADD CONSTRAINT chk_categories_default_locations CHECK (
            jsonb_typeof(default_locations) = 'array' AND default_locations <> '[]'::jsonb
            AND default_locations <@ '[\"bakery_pastry\",\"grocery\",\"dairy\"]'::jsonb)");

        DB::statement("UPDATE product_categories SET default_locations = '[\"grocery\"]' WHERE name ~* '(épicerie|boisson|alimentation)'");
        DB::statement("UPDATE product_categories SET default_locations = '[\"dairy\"]'
            WHERE (kind = 'finished' AND production_line = 'dairy') OR name ~* '(lait|yaourt|glace)'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE product_categories DROP CONSTRAINT chk_categories_default_locations');
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropColumn('default_locations'));
    }
};
