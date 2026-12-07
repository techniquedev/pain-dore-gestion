<?php

declare(strict_types=1);

use App\Modules\Shared\Application\CodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 03/12, décisions du 07/12/2026.
 * - products : description, périssable (lot et DLC à la réception), photo.
 * - Codes automatiques : produits PF-0001 / MP-0001, catégories CAT-0001, fiches
 *   techniques REC-0001. Les données existantes sont recodées une seule fois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->boolean('is_perishable')->default(false);
            $table->string('photo_path')->nullable();
        });
        Schema::table('product_categories', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique();
        });

        foreach (['finished' => CodeGenerator::FINISHED_PRODUCT, 'raw' => CodeGenerator::RAW_MATERIAL] as $type => $prefix) {
            $ids = DB::table('products')->where('type', $type)->orderBy('sku')->pluck('id');
            // Deux passes : un nouveau code peut être l'ancien code d'un autre produit.
            foreach ($ids as $i => $id) {
                DB::table('products')->where('id', $id)->update(['sku' => "TMP-{$prefix}{$i}"]);
            }
            foreach ($ids as $i => $id) {
                DB::table('products')->where('id', $id)->update(['sku' => $prefix.sprintf('%04d', $i + 1)]);
            }
            $this->reserve($prefix, $ids->count());
        }
        // Les produits finis existants (pain, pâtisserie, yaourts, glaces) sont tous périssables.
        DB::table('products')->where('type', 'finished')->update(['is_perishable' => true]);

        $categories = DB::table('product_categories')->orderBy('created_at')->orderBy('id')->pluck('id');
        foreach ($categories as $i => $id) {
            DB::table('product_categories')->where('id', $id)->update(['code' => CodeGenerator::CATEGORY.sprintf('%04d', $i + 1)]);
        }
        $this->reserve(CodeGenerator::CATEGORY, $categories->count());

        $recipes = DB::table('recipes')->whereNotNull('code')->distinct()->orderBy('code')->pluck('code');
        foreach ($recipes as $i => $old) {
            $new = CodeGenerator::RECIPE.sprintf('%04d', $i + 1);
            DB::table('recipes')->where('code', $old)->update(['code' => $new]);
            DB::table('products')->where('recipe_code', $old)->update(['recipe_code' => $new]);
        }
        $this->reserve(CodeGenerator::RECIPE, $recipes->count());

        Schema::table('product_categories', function (Blueprint $table) {
            $table->string('code', 20)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['description', 'is_perishable', 'photo_path']);
        });
    }

    private function reserve(string $prefix, int $count): void
    {
        if ($count > 0) {
            CodeGenerator::reserve($prefix, $count);
        }
    }
};
