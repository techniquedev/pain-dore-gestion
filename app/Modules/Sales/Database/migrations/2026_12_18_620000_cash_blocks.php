<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blocage de caisse (décision du 18/12/2026) : un comptage différent de l'attendu bloque la session jusqu'au
 * passage du contrôleur du site. cash_blocks garde le montant saisi à la clôture, qui ne change plus ;
 * le montant final du contrôleur devient cash_sessions.counted_amount. Montants en FCFA entiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->statuses("'open', 'blocked', 'closed'");

        Schema::create('cash_blocks', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('session_id')->unique();
            $table->bigInteger('expected_amount');
            $table->bigInteger('counted_amount');            // saisi à la clôture
            $table->jsonb('counted_detail');                 // {coupure: nombre}
            $table->bigInteger('gap_amount');                // compté - attendu : négatif = manquant
            $table->uuid('counted_by');
            $table->dateTime('blocked_at', 6);
            // Explication de la personne qui a compté.
            $table->string('explanation_kind', 20)->nullable();
            $table->string('explanation', 1000)->nullable();
            $table->dateTime('explained_at', 6)->nullable();
            // Rapport du contrôleur.
            $table->string('report_cause', 2000)->nullable();
            $table->string('report_resolution', 2000)->nullable();
            $table->bigInteger('final_amount')->nullable();
            $table->uuid('released_by')->nullable();
            $table->dateTime('released_at', 6)->nullable();
            $table->commonColumns(siteScoped: true);
            $table->foreign('session_id')->references('id')->on('cash_sessions');
            $table->foreign('counted_by')->references('id')->on('users');
            $table->foreign('released_by')->references('id')->on('users');
            $table->index(['site_id', 'blocked_at']);
        });
        DB::statement('ALTER TABLE cash_blocks ADD CONSTRAINT chk_cash_blocks_gap CHECK (counted_amount >= 0 AND gap_amount <> 0 AND gap_amount = counted_amount - expected_amount)');
        DB::statement("ALTER TABLE cash_blocks ADD CONSTRAINT chk_cash_blocks_explanation CHECK (
            (explanation_kind IS NULL AND explanation IS NULL AND explained_at IS NULL)
            OR (explanation_kind IS NOT NULL AND explanation_kind IN ('counting', 'typing', 'other') AND explanation IS NOT NULL AND explained_at IS NOT NULL))");
        DB::statement('ALTER TABLE cash_blocks ADD CONSTRAINT chk_cash_blocks_release CHECK (
            (report_cause IS NULL AND report_resolution IS NULL AND final_amount IS NULL AND released_by IS NULL AND released_at IS NULL)
            OR (report_cause IS NOT NULL AND report_resolution IS NOT NULL AND final_amount IS NOT NULL AND final_amount >= 0
                AND released_by IS NOT NULL AND released_at IS NOT NULL))');
    }

    /** Les caisses encore bloquées redeviennent clôturées avec leur écart, comme avant cette décision. */
    public function down(): void
    {
        Schema::dropIfExists('cash_blocks');
        DB::statement("UPDATE cash_sessions SET status = 'closed' WHERE status = 'blocked'");
        $this->statuses("'open', 'closed'");
    }

    private function statuses(string $statuses): void
    {
        DB::statement('ALTER TABLE cash_sessions DROP CONSTRAINT chk_cash_sessions_status');
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT chk_cash_sessions_status CHECK (status IN ({$statuses}))");
    }
};
