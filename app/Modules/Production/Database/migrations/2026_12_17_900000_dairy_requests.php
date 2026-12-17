<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Retours cliente du 15/12, bloc 4 : demandes de produits laitiers des sites, validées par la direction, servies par le producteur laitier. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dairy_requests', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->string('status', 20)->default('requested');
            $table->string('comment', 500)->nullable();
            $table->string('reason', 500)->nullable();        // refus, annulation, ou reste non livré
            $table->uuid('decided_by')->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->commonColumns(siteScoped: true);          // site demandeur
            $table->index(['status', 'site_id']);
        });
        DB::statement("ALTER TABLE dairy_requests ADD CONSTRAINT chk_dairy_requests_status CHECK (
            status = 'requested' OR (status = 'cancelled' AND reason IS NOT NULL)
            OR (status IN ('approved', 'done') AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
            OR (status = 'refused' AND reason IS NOT NULL AND decided_by IS NOT NULL AND decided_at IS NOT NULL))");

        Schema::create('dairy_request_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('request_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->integer('quantity');
            $table->integer('delivered_quantity')->default(0);   // envoyé par le producteur, au plus la demande
            $table->commonColumns(siteScoped: false);
            $table->foreign('request_id')->references('id')->on('dairy_requests');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['request_id', 'product_id']);
        });
        DB::statement('ALTER TABLE dairy_request_lines ADD CONSTRAINT chk_dairy_request_lines_quantities CHECK (
            quantity > 0 AND delivered_quantity BETWEEN 0 AND quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('dairy_request_lines');
        Schema::dropIfExists('dairy_requests');
    }
};
