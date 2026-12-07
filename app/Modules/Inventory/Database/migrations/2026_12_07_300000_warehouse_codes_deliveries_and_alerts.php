<?php

declare(strict_types=1);

use App\Modules\Shared\Application\CodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retours cliente du 03/12, décisions du 07/12/2026.
 * - Emplacements recodés <code site>-E01, E02… dans leur ordre de création.
 * - Bons de livraison : stock_transfers gagne le statut « à préparer » et les
 *   informations de réception ; stock_transfer_lines porte les quantités
 *   demandée, envoyée et reçue, que le journal des mouvements ne sait pas dire.
 * - alerts : écarts et articles abîmés à la réception.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('sites')->pluck('code', 'id') as $siteId => $siteCode) {
            $ids = DB::table('warehouses')->where('site_id', $siteId)->orderBy('created_at')->orderBy('id')->pluck('id');
            foreach ($ids as $i => $id) {
                DB::table('warehouses')->where('id', $id)->update(['code' => "TMP-{$i}"]);
            }
            foreach ($ids as $i => $id) {
                DB::table('warehouses')->where('id', $id)->update(['code' => sprintf('%s-E%02d', $siteCode, $i + 1)]);
            }
            if ($ids->isNotEmpty()) {
                CodeGenerator::reserve("{$siteCode}-E", $ids->count());
            }
        }

        DB::statement('ALTER TABLE stock_transfers DROP CONSTRAINT chk_transfers_status');
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->string('status', 20)->default('to_prepare')->change();
            $table->dateTime('sent_at', 6)->nullable()->change();
            $table->uuid('sent_by')->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('vehicle_plate', 20)->nullable();
            $table->text('comment')->nullable();
        });
        DB::statement("ALTER TABLE stock_transfers ADD CONSTRAINT chk_transfers_status CHECK (status IN ('to_prepare', 'sent', 'received', 'cancelled'))");

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('transfer_id');
            $table->uuidRef('product_id');
            $table->integer('position');
            // Toutes les quantités sont dans l'unité de stock du produit.
            $table->decimal('requested_quantity', 14, 3);
            $table->decimal('sent_quantity', 14, 3)->nullable();
            $table->decimal('received_quantity', 14, 3)->nullable();   // abîmés inclus
            $table->decimal('damaged_quantity', 14, 3)->nullable();
            $table->string('damage_reason')->nullable();
            $table->string('lot_number', 50)->nullable();
            $table->date('expires_on')->nullable();
            $table->string('photo_path')->nullable();
            $table->commonColumns(siteScoped: false);
            $table->foreign('transfer_id')->references('id')->on('stock_transfers');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['transfer_id', 'product_id']);
        });
        DB::statement('ALTER TABLE stock_transfer_lines ADD CONSTRAINT chk_transfer_lines_quantities CHECK (
            requested_quantity > 0 AND (sent_quantity IS NULL OR sent_quantity >= 0)
            AND (received_quantity IS NULL OR received_quantity >= 0)
            AND (damaged_quantity IS NULL OR (damaged_quantity >= 0 AND damaged_quantity <= received_quantity)))');

        Schema::create('alerts', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('number', 30)->unique();
            $table->string('type', 20);
            $table->string('severity', 20);
            $table->string('status', 20)->default('new');
            $table->uuidRef('transfer_id');
            $table->text('detail');
            $table->text('closing_comment')->nullable();
            $table->uuid('handled_by')->nullable();
            $table->dateTime('closed_at', 6)->nullable();
            $table->commonColumns(siteScoped: true);              // site_id = site destinataire
            $table->foreign('transfer_id')->references('id')->on('stock_transfers');
            $table->index('status');
        });
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_type CHECK (type IN ('gap', 'damage'))");
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_severity CHECK (severity IN ('high', 'medium'))");
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_status CHECK (status IN ('new', 'in_progress', 'closed'))");
        DB::statement("ALTER TABLE alerts ADD CONSTRAINT chk_alerts_closing CHECK (status <> 'closed' OR closing_comment IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('stock_transfer_lines');
        // L'ancien schéma ne connaît pas les bons à préparer.
        DB::table('stock_transfers')->where('status', 'to_prepare')->delete();
        DB::statement('ALTER TABLE stock_transfers DROP CONSTRAINT chk_transfers_status');
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropColumn(['sent_by', 'driver_name', 'vehicle_plate', 'comment']);
            $table->string('status', 20)->default('sent')->change();
            $table->dateTime('sent_at', 6)->nullable(false)->change();
        });
        DB::statement("ALTER TABLE stock_transfers ADD CONSTRAINT chk_transfers_status CHECK (status IN ('sent', 'received', 'cancelled'))");
    }
};
