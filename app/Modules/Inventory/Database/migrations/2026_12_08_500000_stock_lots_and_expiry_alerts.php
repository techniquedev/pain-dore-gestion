<?php

declare(strict_types=1);

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-23 critère 2 et alertes de péremption.
 * - stock_lots : reste de chaque lot daté, par emplacement. Dérivé des mouvements, comme
 *   stock_levels ; le stock sans date limite connue n'y figure pas.
 * - stock_movements.lots : lots touchés par le mouvement.
 * - workshop_issue_lines.lot_id : lot choisi par le magasinier.
 * - alerts : péremption à J-2 et J-1.
 */
return new class extends Migration
{
    private const TYPES = "'gap', 'damage', 'low_yield', 'scrap_rate', 'recipe_gap', 'consumption_gap'";

    private const SUBJECTS = "'transfer', 'production_batch', 'workshop_day'";

    public function up(): void
    {
        Schema::create('stock_lots', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('warehouse_id');
            $table->uuidRef('product_id');
            $table->string('lot_number', 50);
            $table->date('expires_on');
            $table->decimal('quantity', 14, 3);              // reste, en unité de stock
            $table->commonColumns(siteScoped: true);
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['warehouse_id', 'product_id', 'lot_number', 'expires_on']);
            $table->index('expires_on');
        });
        DB::statement('ALTER TABLE stock_lots ADD CONSTRAINT chk_stock_lots_quantity CHECK (quantity >= 0)');

        // [{lot_number, expires_on, quantity}], quantités positives en unité de stock.
        Schema::table('stock_movements', fn (Blueprint $table) => $table->jsonb('lots')->nullable());
        Schema::table('workshop_issue_lines', function (Blueprint $table) {
            $table->uuid('lot_id')->nullable();
            $table->foreign('lot_id')->references('id')->on('stock_lots');
        });

        $this->alerts(self::TYPES.", 'expiry_j2', 'expiry_j1'", self::SUBJECTS.", 'stock_lot'");
        $this->backfill();
    }

    public function down(): void
    {
        DB::table('alerts')->where('subject_type', 'stock_lot')->delete();
        $this->alerts(self::TYPES, self::SUBJECTS);
        Schema::table('workshop_issue_lines', function (Blueprint $table) {
            $table->dropForeign(['lot_id']);
            $table->dropColumn('lot_id');
        });
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('lots'));
        Schema::dropIfExists('stock_lots');
    }

    private function alerts(string $types, string $subjects): void
    {
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_type');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ({$types}))");
        DB::statement('ALTER TABLE alerts DROP CONSTRAINT chk_alerts_subject');
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_subject CHECK (subject_type IN ({$subjects}))");
    }

    /**
     * Lots déjà entrés (production, réceptions). Les sorties passées n'ont pas de lot : on
     * suppose que les dates les plus proches sont parties, et le stock restant est
     * attribué aux lots les plus récents. Le pain n'est pas suivi.
     */
    private function backfill(): void
    {
        $rows = DB::select(<<<'SQL'
            SELECT e.warehouse_id, e.product_id, e.lot_number, e.expires_on, SUM(e.quantity) AS quantity, l.site_id, l.quantity AS level
            FROM (
                SELECT m.warehouse_id, m.product_id, b.number AS lot_number, b.expires_on, m.quantity
                FROM stock_movements m JOIN production_batches b ON b.id = m.reference_id
                WHERE m.reference_type = 'production_batch' AND m.type = 'in' AND b.expires_on IS NOT NULL
                UNION ALL
                SELECT t.to_warehouse_id, s.product_id, s.lot_number, s.expires_on, s.received_quantity - COALESCE(s.damaged_quantity, 0)
                FROM stock_transfer_lines s JOIN stock_transfers t ON t.id = s.transfer_id
                WHERE t.status = 'received' AND s.lot_number IS NOT NULL AND s.expires_on IS NOT NULL
            ) e
            JOIN stock_levels l ON l.warehouse_id = e.warehouse_id AND l.product_id = e.product_id
            WHERE NOT EXISTS (
                SELECT 1 FROM products p JOIN product_categories c ON c.id = p.category_id WHERE p.id = e.product_id AND c.production_line = 'bakery' AND p.type = 'finished'
            )
            GROUP BY e.warehouse_id, e.product_id, e.lot_number, e.expires_on, l.site_id, l.quantity
            ORDER BY e.expires_on DESC, e.lot_number DESC
            SQL);
        $left = [];
        foreach ($rows as $r) {
            $key = "{$r->warehouse_id}:{$r->product_id}";
            $left[$key] ??= Quantity::of((string) $r->level, 'stock');
            $entered = Quantity::of((string) $r->quantity, 'stock');
            $kept = $left[$key]->subtract($entered)->isNegative() ? $left[$key] : $entered;
            if (! $kept->isPositive()) {
                continue;
            }
            $left[$key] = $left[$key]->subtract($kept);
            DB::table('stock_lots')->insert([
                'id' => Id::generate(), 'site_id' => $r->site_id, 'warehouse_id' => $r->warehouse_id, 'product_id' => $r->product_id,
                'lot_number' => $r->lot_number, 'expires_on' => $r->expires_on, 'quantity' => $kept->toDecimal(),
                'version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        }
    }
};
