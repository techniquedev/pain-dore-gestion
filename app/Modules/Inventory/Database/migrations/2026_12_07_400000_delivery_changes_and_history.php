<?php

declare(strict_types=1);

use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cycle de vie des bons (décisions du 07/12/2026).
 * - Statut « Modification demandée ».
 * - Un article retiré d'un bon garde sa ligne, à une quantité demandée de 0.
 * - stock_transfer_events : historique en ajout seul (demandes, avant / après,
 *   motifs, décisions), repris des dates connues pour les bons existants.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->constraints("'to_prepare', 'change_requested', 'sent', 'received', 'cancelled'", '>=');

        Schema::create('stock_transfer_events', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('transfer_id');
            $table->string('type', 30);
            $table->string('reason', 500)->nullable();
            $table->text('comment')->nullable();
            // [{line_id, product_id, before, after}], en unité de stock.
            $table->jsonb('lines')->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('transfer_id')->references('id')->on('stock_transfers');
            $table->index(['transfer_id', 'created_at']);
        });
        DB::statement("ALTER TABLE stock_transfer_events ADD CONSTRAINT chk_transfer_events_type CHECK (type IN
            ('created', 'updated', 'change_requested', 'change_accepted', 'change_refused', 'sent', 'received', 'cancelled'))");

        foreach (DB::table('stock_transfers')->orderBy('created_at')->get() as $t) {
            $steps = ['created' => [$t->created_at, $t->created_by], 'sent' => [$t->sent_at, $t->sent_by], 'received' => [$t->received_at, $t->received_by]];
            foreach ($steps as $type => [$at, $by]) {
                if ($at !== null) {
                    DB::table('stock_transfer_events')->insert([
                        'id' => Id::generate(), 'transfer_id' => $t->id, 'type' => $type,
                        'version' => 1, 'created_at' => $at, 'updated_at' => $at, 'created_by' => $by,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_events');
        // L'ancien schéma ne connaît ni les demandes ni les lignes retirées.
        DB::table('stock_transfers')->where('status', 'change_requested')->update(['status' => 'to_prepare']);
        DB::table('stock_transfer_lines')->where('requested_quantity', 0)->delete();
        $this->constraints("'to_prepare', 'sent', 'received', 'cancelled'", '>');
    }

    private function constraints(string $statuses, string $requested): void
    {
        DB::statement('ALTER TABLE stock_transfers DROP CONSTRAINT chk_transfers_status');
        DB::statement("ALTER TABLE stock_transfers ADD CONSTRAINT chk_transfers_status CHECK (status IN ({$statuses}))");
        DB::statement('ALTER TABLE stock_transfer_lines DROP CONSTRAINT chk_transfer_lines_quantities');
        DB::statement("ALTER TABLE stock_transfer_lines ADD CONSTRAINT chk_transfer_lines_quantities CHECK (
            requested_quantity {$requested} 0 AND (sent_quantity IS NULL OR sent_quantity >= 0)
            AND (received_quantity IS NULL OR received_quantity >= 0)
            AND (damaged_quantity IS NULL OR (damaged_quantity >= 0 AND damaged_quantity <= received_quantity)))");
    }
};
