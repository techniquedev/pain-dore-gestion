<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remise des recettes en deux étapes (décision du 10/12/2026).
 * - cash_remittances : versement du gérant à la direction, qui regroupe les remises qu'il a reçues. Montants en FCFA entiers.
 * - cash_handovers.needs_remittance : la remise a été reçue par le gérant et doit être versée à la direction
 *   (faux quand la direction l'a reçue elle-même). remittance_id : versement qui la contient.
 * Les remises déjà confirmées avant cette migration restent considérées comme arrivées à destination.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_remittances', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->string('status', 20)->default('pending');
            $table->bigInteger('declared_amount');           // somme des montants reçus par le gérant
            $table->uuid('declared_by');
            $table->dateTime('declared_at', 6);
            $table->bigInteger('received_amount')->nullable();
            $table->uuid('received_by')->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->bigInteger('gap_amount')->nullable();    // reçu - versé : négatif = manquant
            $table->commonColumns(siteScoped: true);
            $table->foreign('declared_by')->references('id')->on('users');
            $table->foreign('received_by')->references('id')->on('users');
            $table->index(['site_id', 'status']);
        });
        DB::statement("ALTER TABLE cash_remittances ADD CONSTRAINT chk_cash_remittances_status CHECK (status IN ('pending', 'confirmed'))");
        DB::statement('ALTER TABLE cash_remittances ADD CONSTRAINT chk_cash_remittances_amounts CHECK (declared_amount >= 0)');
        DB::statement("ALTER TABLE cash_remittances ADD CONSTRAINT chk_cash_remittances_receipt CHECK (status = 'pending' OR (
            received_amount IS NOT NULL AND received_by IS NOT NULL AND received_at IS NOT NULL AND gap_amount IS NOT NULL
            AND received_amount >= 0 AND gap_amount = received_amount - declared_amount AND received_by <> declared_by))");

        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->boolean('needs_remittance')->default(false);
            $table->uuid('remittance_id')->nullable();
            $table->foreign('remittance_id')->references('id')->on('cash_remittances');
            $table->index('remittance_id');
        });
        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_remittance CHECK (
            remittance_id IS NULL OR (needs_remittance AND status = 'confirmed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE cash_handovers DROP CONSTRAINT chk_cash_handovers_remittance');
        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->dropForeign(['remittance_id']);
            $table->dropIndex(['remittance_id']);
            $table->dropColumn(['needs_remittance', 'remittance_id']);
        });
        Schema::dropIfExists('cash_remittances');
    }
};
