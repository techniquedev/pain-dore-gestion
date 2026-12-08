<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semaine 4, caisse et ventes (US-10, US-28, US-29). Montants en FCFA entiers.
 * Une vente n'est ni modifiée ni supprimée : elle peut seulement être annulée (RG-03, RG-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('warehouse_id');                 // stock de vente
            $table->uuid('cashier_id');
            $table->string('status', 20)->default('open');
            $table->dateTime('opened_at', 6);
            $table->bigInteger('opening_amount');            // fond de caisse
            // Figés à la clôture.
            $table->dateTime('closed_at', 6)->nullable();
            $table->bigInteger('cash_total')->nullable();    // ventes en espèces, hors annulations
            $table->bigInteger('mobile_total')->nullable();  // ventes en Mobile Money, hors annulations
            $table->integer('sales_count')->nullable();
            $table->integer('cancelled_count')->nullable();
            $table->bigInteger('expected_amount')->nullable();
            $table->bigInteger('counted_amount')->nullable();
            $table->jsonb('counted_detail')->nullable();     // {coupure: nombre}
            $table->bigInteger('gap_amount')->nullable();    // compté - attendu : négatif = manquant
            $table->commonColumns(siteScoped: true);
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('cashier_id')->references('id')->on('users');
            $table->index(['site_id', 'opened_at']);
        });
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT chk_cash_sessions_status CHECK (status IN ('open', 'closed'))");
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT chk_cash_sessions_opening CHECK (opening_amount >= 0)');
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT chk_cash_sessions_closing CHECK (status = 'open' OR (
            closed_at IS NOT NULL AND cash_total IS NOT NULL AND mobile_total IS NOT NULL AND sales_count IS NOT NULL AND cancelled_count IS NOT NULL
            AND expected_amount IS NOT NULL AND counted_amount IS NOT NULL AND gap_amount IS NOT NULL
            AND counted_amount >= 0 AND expected_amount = opening_amount + cash_total AND gap_amount = counted_amount - expected_amount))");
        // RG-07 : une personne clôture sa caisse avant d'en ouvrir une autre.
        DB::statement("CREATE UNIQUE INDEX cash_sessions_one_open ON cash_sessions (cashier_id) WHERE status = 'open'");

        Schema::create('sales', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('session_id');
            $table->uuid('request_id')->unique();            // un double envoi ne crée pas deux ventes
            $table->string('status', 20)->default('completed');
            $table->dateTime('sold_at', 6);
            $table->bigInteger('total_amount');
            $table->string('payment_method', 20);
            $table->bigInteger('cash_received')->nullable();
            $table->bigInteger('cash_change')->nullable();
            $table->string('mobile_operator', 20)->nullable();
            $table->string('mobile_reference', 50)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->uuid('cancelled_by')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            // Emplacement de la facture normalisée e-MECeF, non branchée : réponse de la DGI (code, NIM, compteurs, QR).
            $table->jsonb('fiscal_data')->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('session_id')->references('id')->on('cash_sessions');
            $table->index(['site_id', 'sold_at']);
            $table->index('session_id');
        });
        DB::statement("ALTER TABLE sales ADD CONSTRAINT chk_sales_status CHECK (status IN ('completed', 'cancelled'))");
        DB::statement('ALTER TABLE sales ADD CONSTRAINT chk_sales_total CHECK (total_amount >= 0)');
        DB::statement("ALTER TABLE sales ADD CONSTRAINT chk_sales_payment CHECK (
            (payment_method = 'cash' AND cash_received IS NOT NULL AND cash_change IS NOT NULL AND cash_change >= 0
                AND cash_received = total_amount + cash_change AND mobile_operator IS NULL AND mobile_reference IS NULL)
            OR (payment_method = 'mobile_money' AND mobile_operator IS NOT NULL AND mobile_operator IN ('mtn', 'moov', 'celtiis') AND mobile_reference IS NOT NULL
                AND cash_received IS NULL AND cash_change IS NULL))");
        DB::statement("ALTER TABLE sales ADD CONSTRAINT chk_sales_cancellation CHECK (
            status = 'completed' OR (cancelled_at IS NOT NULL AND cancelled_by IS NOT NULL AND cancel_reason IS NOT NULL))");
        // Une transaction Mobile Money ne paie qu'un ticket.
        DB::statement("CREATE UNIQUE INDEX sales_mobile_reference_unique ON sales (mobile_operator, mobile_reference) WHERE status = 'completed'");

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('sale_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->string('name', 200);                     // nom et prix au moment de la vente
            $table->integer('quantity');
            $table->bigInteger('unit_price');
            $table->bigInteger('line_total');
            $table->commonColumns(siteScoped: false);
            $table->foreign('sale_id')->references('id')->on('sales');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['sale_id', 'product_id']);
        });
        DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT chk_sale_lines_amounts CHECK (quantity > 0 AND unit_price >= 0 AND line_total = quantity * unit_price)');
    }

    public function down(): void
    {
        foreach (['sale_lines', 'sales', 'cash_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
