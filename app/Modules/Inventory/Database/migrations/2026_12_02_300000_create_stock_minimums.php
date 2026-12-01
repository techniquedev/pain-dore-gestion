<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock minimum d'une matière surchargé pour un site (US-16 critère 1).
 * Sans ligne (ou quantité NULL), le minimum global du produit s'applique.
 * Jamais de suppression : retirer la surcharge remet la quantité à NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_minimums', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('product_id');
            $table->decimal('quantity', 14, 3)->nullable();         // en unité de stock
            $table->commonColumns(siteScoped: true);
            $table->unique(['site_id', 'product_id']);
            $table->foreign('site_id')->references('id')->on('sites');
            $table->foreign('product_id')->references('id')->on('products');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_minimums');
    }
};
