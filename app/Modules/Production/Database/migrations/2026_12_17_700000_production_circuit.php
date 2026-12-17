<?php

declare(strict_types=1);

use App\Modules\Production\Domain\BakeryYield;
use App\Modules\Shared\Domain\Decimal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 15/12, bloc 3 : le boulanger remet ses pâtons, l'enfourneur les reçoit, les cuit
 * et répartit les pains par site ; objectifs du jour ; commandes.
 * Le stock n'entre plus à la cuisson, mais à la réception par le site destinataire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->integer('received_total')->nullable();   // pâtons reçus par l'enfourneur
            $table->dateTime('handed_at', 6)->nullable();
            $table->uuid('oven_by')->nullable();              // enfourneur qui a reçu les pâtons
        });
        Schema::table('production_batch_lines', fn (Blueprint $table) => $table->integer('received_quantity')->nullable());

        DB::statement('ALTER TABLE production_batches DROP CONSTRAINT chk_production_batches_status');
        DB::statement('ALTER TABLE production_batches DROP CONSTRAINT chk_production_batches_balance');
        DB::statement('ALTER TABLE production_batch_lines DROP CONSTRAINT chk_production_batch_lines_quantities');
        DB::table('production_batches')->where('status', 'stocked')->update(['status' => 'closed']);
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_status CHECK (status IN ('created', 'handed', 'in_oven', 'baked', 'dispatched', 'closed'))");
        // Pâtons reçus ≠ cuits + rebuts : accepté et signalé par une alerte, plus bloqué.
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_balance CHECK (
            status IN ('created', 'handed', 'in_oven') OR (good_total >= 0 AND scrap_total >= 0 AND good_total IS NOT NULL AND scrap_total IS NOT NULL))");
        DB::statement('ALTER TABLE production_batch_lines ADD CONSTRAINT chk_production_batch_lines_quantities CHECK (
            shaped_quantity >= 0 AND (received_quantity IS NULL OR received_quantity >= 0) AND (good_quantity IS NULL OR good_quantity >= 0))');

        // Un bon couvre plusieurs jours : il peut servir à plusieurs pétrissées.
        Schema::table('production_runs', function (Blueprint $table) {
            $table->dropUnique(['workshop_issue_id']);
            $table->index('workshop_issue_id');
        });

        Schema::create('production_dispatches', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->uuidRef('batch_id');
            $table->uuidRef('to_site_id');                   // site_id : celui de la production
            $table->string('status', 20)->default('sent');
            $table->uuid('received_by')->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->string('comment', 500)->nullable();      // note du site à la réception
            $table->commonColumns(siteScoped: true);
            $table->foreign('batch_id')->references('id')->on('production_batches');
            $table->index(['to_site_id', 'status']);
            $table->index('batch_id');
        });
        DB::statement("ALTER TABLE production_dispatches ADD CONSTRAINT chk_production_dispatches_status CHECK (
            status = 'sent' OR (status = 'received' AND received_by IS NOT NULL AND received_at IS NOT NULL))");

        Schema::create('production_dispatch_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('dispatch_id');
            $table->uuidRef('batch_line_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            $table->integer('sent_quantity');
            $table->integer('received_quantity')->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('dispatch_id')->references('id')->on('production_dispatches');
            $table->foreign('batch_line_id')->references('id')->on('production_batch_lines');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['dispatch_id', 'batch_line_id']);
            $table->index('batch_line_id');
        });
        DB::statement('ALTER TABLE production_dispatch_lines ADD CONSTRAINT chk_production_dispatch_lines_quantities CHECK (
            sent_quantity > 0 AND (received_quantity IS NULL OR received_quantity >= 0))');

        Schema::create('production_targets', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->date('target_on');
            $table->uuidRef('product_id');
            $table->integer('quantity');
            $table->commonColumns(siteScoped: true);
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['site_id', 'target_on', 'product_id']);
        });
        DB::statement('ALTER TABLE production_targets ADD CONSTRAINT chk_production_targets_quantity CHECK (quantity >= 0)');

        Schema::create('production_orders', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->string('customer', 150);
            $table->date('deliver_on');
            $table->string('status', 20)->default('open');
            $table->boolean('manager_absent')->default(false);    // saisie par une caissière
            $table->string('comment', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->commonColumns(siteScoped: true);              // site de production
            $table->index(['site_id', 'deliver_on']);
        });
        DB::statement("ALTER TABLE production_orders ADD CONSTRAINT chk_production_orders_status CHECK (
            status IN ('open', 'ready') OR (status = 'cancelled' AND cancel_reason IS NOT NULL))");

        Schema::create('production_order_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('order_id');
            $table->uuidRef('product_id');
            $table->string('line', 20);                           // boulanger ou pâtissier
            $table->integer('position');
            $table->integer('quantity');
            $table->dateTime('ready_at', 6)->nullable();
            $table->uuid('ready_by')->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('order_id')->references('id')->on('production_orders');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['order_id', 'product_id']);
        });
        DB::statement('ALTER TABLE production_order_lines ADD CONSTRAINT chk_production_order_lines_quantity CHECK (quantity > 0)');

        $this->openBatches();
    }

    public function down(): void
    {
        foreach (['production_order_lines', 'production_orders', 'production_targets', 'production_dispatch_lines', 'production_dispatches'] as $table) {
            Schema::dropIfExists($table);
        }
        // L'ancien circuit ne connaît ni la remise ni la répartition, et exigeait l'égalité.
        DB::table('production_batches')->where('status', 'handed')->update(['status' => 'created']);
        DB::table('production_batches')->whereIn('status', ['baked', 'dispatched'])->update(['status' => 'closed']);
        DB::statement('UPDATE production_batch_lines SET shaped_quantity = GREATEST(shaped_quantity, COALESCE(good_quantity, 0))');
        DB::statement('UPDATE production_batches SET shaped_total = good_total + scrap_total WHERE good_total IS NOT NULL AND scrap_total IS NOT NULL');
        DB::statement('ALTER TABLE production_batches DROP CONSTRAINT chk_production_batches_status');
        DB::statement('ALTER TABLE production_batches DROP CONSTRAINT chk_production_batches_balance');
        DB::statement('ALTER TABLE production_batch_lines DROP CONSTRAINT chk_production_batch_lines_quantities');
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_status CHECK (status IN ('created', 'in_oven', 'baked', 'stocked', 'closed'))");
        DB::statement("ALTER TABLE production_batches ADD CONSTRAINT chk_production_batches_balance CHECK (
            status IN ('created', 'in_oven') OR (good_total IS NOT NULL AND scrap_total IS NOT NULL AND shaped_total = good_total + scrap_total))");
        DB::statement('ALTER TABLE production_batch_lines ADD CONSTRAINT chk_production_batch_lines_quantities CHECK (
            shaped_quantity >= 0 AND (good_quantity IS NULL OR good_quantity BETWEEN 0 AND shaped_quantity))');
        // Un bon utilisé par plusieurs pétrissées reste lié à la première.
        DB::statement('UPDATE production_runs r SET workshop_issue_id = NULL WHERE workshop_issue_id IS NOT NULL AND EXISTS (
            SELECT 1 FROM production_runs o WHERE o.workshop_issue_id = r.workshop_issue_id AND (o.produced_at, o.id) < (r.produced_at, r.id))');
        Schema::table('production_runs', function (Blueprint $table) {
            $table->dropIndex(['workshop_issue_id']);
            $table->unique('workshop_issue_id');
        });
        Schema::table('production_batch_lines', fn (Blueprint $table) => $table->dropColumn('received_quantity'));
        Schema::table('production_batches', fn (Blueprint $table) => $table->dropColumn(['received_total', 'handed_at', 'oven_by']));
    }

    /**
     * Lots en cours au moment du passage : ceux au four comptent leurs pâtons comme reçus ; ceux lancés
     * depuis un bon, dont le rendement se mesurait à la cuisson, le prennent des pâtons attendus.
     */
    private function openBatches(): void
    {
        DB::statement("UPDATE production_batch_lines l SET received_quantity = l.shaped_quantity FROM production_batches b WHERE b.id = l.batch_id AND b.status = 'in_oven'");
        DB::statement("UPDATE production_batches SET received_total = shaped_total, handed_at = oven_at, oven_by = kneaded_by WHERE status = 'in_oven'");

        $runs = DB::table('production_runs as r')->join('production_batches as b', 'b.run_id', '=', 'r.id')->where('r.line', 'bakery')
            ->whereNull('r.dough_grams')->whereIn('b.status', ['created', 'in_oven'])->where('r.flour_bags', '>', 0)->get(['r.id', 'r.flour_bags', 'b.id as batch_id']);
        foreach ($runs as $run) {
            $pieces = [];
            foreach (DB::table('production_batch_lines')->where('batch_id', $run->batch_id)->whereNotNull('unit_weight_grams')->get(['shaped_quantity', 'unit_weight_grams']) as $l) {
                $pieces[] = ['pieces' => (int) $l->shaped_quantity, 'grams' => (string) $l->unit_weight_grams];
            }
            $yield = BakeryYield::of($pieces, Decimal::mul((string) $run->flour_bags, BakeryYield::BAG_KG));
            DB::table('production_runs')->where('id', $run->id)->update([
                'dough_grams' => Decimal::round($yield->doughGrams, 3), 'eps' => $yield->eps(), 'yield_per_bag' => $yield->perBag(),
            ]);
        }
    }
};
