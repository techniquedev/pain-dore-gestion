<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remise des recettes : deux confirmations indépendantes (décision du 10/12/2026, ajustement).
 * - received_* : confirmation du gérant du site ; direction_* : confirmation de la direction. L'une ne ferme pas l'autre.
 * - status : « pending » tant que personne n'a confirmé, « confirmed » ensuite.
 * - À verser = confirmée par le gérant, pas par la direction, et pas encore versée : needs_remittance disparaît.
 * Les remises confirmées qui n'étaient pas à verser (reçues par la direction, ou antérieures à la chaîne) passent du côté direction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->bigInteger('direction_amount')->nullable();
            $table->uuid('direction_by')->nullable();
            $table->dateTime('direction_at', 6)->nullable();
            $table->bigInteger('direction_gap')->nullable();   // reçu par la direction - remis : négatif = manquant
            $table->foreign('direction_by')->references('id')->on('users');
        });
        DB::statement('ALTER TABLE cash_handovers DROP CONSTRAINT chk_cash_handovers_remittance');
        DB::statement('ALTER TABLE cash_handovers DROP CONSTRAINT chk_cash_handovers_receipt');
        DB::statement("UPDATE cash_handovers SET direction_amount = received_amount, direction_by = received_by, direction_at = received_at, direction_gap = gap_amount,
            received_amount = NULL, received_by = NULL, received_at = NULL, gap_amount = NULL
            WHERE status = 'confirmed' AND NOT needs_remittance");
        Schema::table('cash_handovers', fn (Blueprint $table) => $table->dropColumn('needs_remittance'));

        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_receipt CHECK (
            ((received_by IS NULL AND received_amount IS NULL AND received_at IS NULL AND gap_amount IS NULL)
                OR (received_by IS NOT NULL AND received_at IS NOT NULL AND received_amount >= 0 AND gap_amount = received_amount - declared_amount))
            AND ((direction_by IS NULL AND direction_amount IS NULL AND direction_at IS NULL AND direction_gap IS NULL)
                OR (direction_by IS NOT NULL AND direction_at IS NOT NULL AND direction_amount >= 0 AND direction_gap = direction_amount - declared_amount))
            AND status = CASE WHEN received_by IS NULL AND direction_by IS NULL THEN 'pending' ELSE 'confirmed' END)");
        DB::statement('ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_remittance CHECK (
            remittance_id IS NULL OR (received_by IS NOT NULL AND direction_by IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE cash_handovers DROP CONSTRAINT chk_cash_handovers_remittance');
        DB::statement('ALTER TABLE cash_handovers DROP CONSTRAINT chk_cash_handovers_receipt');
        Schema::table('cash_handovers', fn (Blueprint $table) => $table->boolean('needs_remittance')->default(false));
        DB::statement('UPDATE cash_handovers SET needs_remittance = TRUE WHERE received_by IS NOT NULL AND direction_by IS NULL');
        DB::statement('UPDATE cash_handovers SET received_amount = direction_amount, received_by = direction_by, received_at = direction_at, gap_amount = direction_gap
            WHERE received_by IS NULL AND direction_by IS NOT NULL');
        Schema::table('cash_handovers', function (Blueprint $table) {
            $table->dropForeign(['direction_by']);
            $table->dropColumn(['direction_amount', 'direction_by', 'direction_at', 'direction_gap']);
        });
        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_receipt CHECK (status = 'pending' OR (
            received_amount IS NOT NULL AND received_by IS NOT NULL AND received_at IS NOT NULL AND gap_amount IS NOT NULL
            AND received_amount >= 0 AND gap_amount = received_amount - declared_amount))");
        DB::statement("ALTER TABLE cash_handovers ADD CONSTRAINT chk_cash_handovers_remittance CHECK (
            remittance_id IS NULL OR (needs_remittance AND status = 'confirmed'))");
    }
};
