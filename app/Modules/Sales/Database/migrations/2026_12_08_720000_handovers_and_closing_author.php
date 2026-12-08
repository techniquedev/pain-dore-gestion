<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - cash_sessions : qui a compté et clôturé ; motif si ce n'est pas la personne qui tenait la caisse.
 * - cash_handovers : remise des recettes (US-30), une par session. Montants en FCFA entiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->uuid('closed_by')->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->foreign('closed_by')->references('id')->on('users');
        });
        DB::statement("UPDATE cash_sessions SET closed_by = cashier_id WHERE status = 'closed'");
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT chk_cash_sessions_closed_by CHECK (
            status = 'open' OR (closed_by IS NOT NULL AND (closed_by = cashier_id OR close_reason IS NOT NULL)))");

        Schema::create('cash_handovers', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('session_id')->unique();
            $table->string('status', 20)->default('pending');
            $table->bigInteger('kept_amount');               // laissé dans le tiroir : compté = laissé + remis
            $table->bigInteger('declared_amount');
            $table->uuid('declared_by');
            $table->dateTime('declared_at', 6);
            $table->bigInteger('received_amount')->nullable();
            $table->uuid('received_by')->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->bigInteger('gap_amount')->nullable();    // reçu - remis : négatif = manquant
            $table->commonColumns(siteScoped: true);
            $table->foreign('session_id')->references('id')->on('cash_sessions');
            $table->foreign('declared_by')->references('id')->on('users');
            $table->foreign('received_by')->references('id')->on('users');
            $table->index(['site_id', 'status']);
        });
        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_status CHECK (status IN ('pending', 'confirmed'))");
        DB::statement('ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_amounts CHECK (kept_amount >= 0 AND declared_amount >= 0)');
        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_receipt CHECK (status = 'pending' OR (
            received_amount IS NOT NULL AND received_by IS NOT NULL AND received_at IS NOT NULL AND gap_amount IS NOT NULL
            AND received_amount >= 0 AND gap_amount = received_amount - declared_amount))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_handovers');
        DB::statement('ALTER TABLE cash_sessions DROP CONSTRAINT chk_cash_sessions_closed_by');
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->dropForeign(['closed_by']);
            $table->dropColumn(['closed_by', 'close_reason']);
        });
    }
};
