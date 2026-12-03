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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('code', 20);
            $table->string('name');                              // Magasin, Chambre froide, Vitrine
            $table->boolean('is_active')->default(true);
            $table->commonColumns(siteScoped: true, softDeletes: true);
            $table->unique(['site_id', 'code']);
            $table->foreign('site_id')->references('id')->on('sites');
        });

        // Journal en ajout seul : jamais d'UPDATE ni de DELETE (contrôlé en revue et par test).
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('warehouse_id');
            $table->uuidRef('product_id');
            $table->string('type', 20);
            $table->decimal('quantity', 14, 3);                  // signé : + entrée, - sortie
            $table->decimal('balance_after', 14, 3);
            $table->string('reference_type', 50)->nullable();    // purchase, production, sale, transfer, count
            $table->uuid('reference_id')->nullable();
            $table->string('reason')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->commonColumns(siteScoped: true);
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('site_id')->references('id')->on('sites');
            $table->index(['warehouse_id', 'product_id', 'occurred_at']);
            $table->index(['reference_type', 'reference_id']);
        });

        // Dérivé du journal. Vérifiable par `php artisan inventory:verify`.
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('warehouse_id');
            $table->uuidRef('product_id');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->boolean('allow_negative')->default(false);   // recopié du produit pour la contrainte CHECK
            $table->commonColumns(siteScoped: true);
            $table->unique(['warehouse_id', 'product_id']);
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('site_id')->references('id')->on('sites');
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('warehouse_id');
            $table->string('status', 20)->default('open');
            $table->dateTime('started_at', 6);
            $table->dateTime('validated_at', 6)->nullable();
            $table->uuid('validated_by')->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('stock_count_id');
            $table->uuidRef('product_id');
            $table->decimal('expected_quantity', 14, 3);
            $table->decimal('counted_quantity', 14, 3)->nullable();
            $table->commonColumns(siteScoped: true);
            $table->unique(['stock_count_id', 'product_id']);
            $table->foreign('stock_count_id')->references('id')->on('stock_counts')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products');
        });

        // Lien entre la sortie chez A (movements type transfer_out, reference_id = transfert)
        // et l'entrée chez B, créée à la réception confirmée par B.
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('from_warehouse_id');
            $table->uuidRef('to_site_id');
            $table->uuid('to_warehouse_id')->nullable();
            $table->string('status', 20)->default('sent');
            $table->dateTime('sent_at', 6);
            $table->dateTime('received_at', 6)->nullable();
            $table->uuid('received_by')->nullable();
            $table->commonColumns(siteScoped: true);              // site_id = site expéditeur (autorité)
            $table->foreign('from_warehouse_id')->references('id')->on('warehouses');
            $table->foreign('to_site_id')->references('id')->on('sites');
            $table->index(['to_site_id', 'status']);
        });

        DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT chk_levels_non_negative CHECK (quantity >= 0 OR allow_negative)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_non_zero CHECK (quantity <> 0 OR type = 'count')");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_movements_type CHECK (type IN ('in', 'out', 'adjustment', 'transfer_out', 'transfer_in', 'count'))");
        DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT chk_counts_status CHECK (status IN ('open', 'validated', 'cancelled'))");
        DB::statement("ALTER TABLE stock_transfers ADD CONSTRAINT chk_transfers_status CHECK (status IN ('sent', 'received', 'cancelled'))");
        DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT chk_count_lines_counted CHECK (counted_quantity IS NULL OR counted_quantity >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('warehouses');
    }
};
