<?php

declare(strict_types=1);

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bons de livraison : une ligne par lot envoyé (décision du 18/12/2026).
 * Un article reste unique sur un bon tant qu'il n'est pas envoyé ; l'envoi découpe sa ligne par lot.
 * Les bons en cours de livraison sont découpés d'après les lots de leur mouvement de sortie.
 * Les bons déjà reçus ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stock_transfer_lines DROP CONSTRAINT stock_transfer_lines_transfer_id_product_id_unique');
        DB::statement('CREATE UNIQUE INDEX stock_transfer_lines_unsent_product_unique ON stock_transfer_lines (transfer_id, product_id) WHERE sent_quantity IS NULL');
        DB::statement('CREATE INDEX stock_transfer_lines_transfer_id_index ON stock_transfer_lines (transfer_id)');

        $lines = DB::table('stock_transfer_lines as l')->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')
            ->join('stock_movements as m', fn ($j) => $j->on('m.reference_id', '=', 't.id')->on('m.product_id', '=', 'l.product_id')
                ->where('m.reference_type', 'transfer')->where('m.type', 'transfer_out'))
            ->where('t.status', 'sent')->where('l.sent_quantity', '>', 0)->whereNotNull('m.lots')->get(['l.*', 'm.lots as sent_lots']);
        foreach ($lines as $line) {
            $this->split($line);
        }
    }

    public function down(): void
    {
        // Une seule ligne par article : la première garde les totaux et la date limite la plus proche.
        DB::statement('CREATE TEMPORARY TABLE merged_lines AS
            SELECT (array_agg(id ORDER BY expires_on NULLS LAST, id))[1] AS id, transfer_id, product_id, SUM(requested_quantity) AS requested,
                SUM(sent_quantity) AS sent, SUM(received_quantity) AS received, SUM(damaged_quantity) AS damaged,
                MAX(damage_reason) AS damage_reason, MAX(photo_path) AS photo_path
            FROM stock_transfer_lines GROUP BY transfer_id, product_id HAVING COUNT(*) > 1');
        DB::statement('DELETE FROM stock_transfer_lines l USING merged_lines m WHERE l.transfer_id = m.transfer_id AND l.product_id = m.product_id AND l.id <> m.id');
        DB::statement('UPDATE stock_transfer_lines l SET requested_quantity = m.requested, sent_quantity = m.sent, received_quantity = m.received,
            damaged_quantity = m.damaged, damage_reason = m.damage_reason, photo_path = m.photo_path FROM merged_lines m WHERE l.id = m.id');
        DB::statement('DROP TABLE merged_lines');
        DB::statement('DROP INDEX stock_transfer_lines_transfer_id_index');
        DB::statement('DROP INDEX stock_transfer_lines_unsent_product_unique');
        DB::statement('ALTER TABLE stock_transfer_lines ADD CONSTRAINT stock_transfer_lines_transfer_id_product_id_unique UNIQUE (transfer_id, product_id)');
    }

    private function split(stdClass $line): void
    {
        $rest = Quantity::of((string) $line->sent_quantity, 'stock');
        $parts = [];
        foreach (json_decode((string) $line->sent_lots, true, 512, JSON_THROW_ON_ERROR) as $lot) {
            $rest = $rest->subtract(Quantity::of((string) $lot['quantity'], 'stock'));
            $parts[] = ['lot_number' => $lot['lot_number'], 'expires_on' => $lot['expires_on'], 'requested_quantity' => $lot['quantity'], 'sent_quantity' => $lot['quantity']];
        }
        if ($rest->isPositive()) {
            $parts[] = ['lot_number' => null, 'expires_on' => null, 'requested_quantity' => $rest->toDecimal(), 'sent_quantity' => $rest->toDecimal()];
        }
        $row = (array) $line;
        unset($row['sent_lots']);
        foreach ($parts as $i => $part) {
            $i === 0
                ? DB::table('stock_transfer_lines')->where('id', $line->id)->update($part)
                : DB::table('stock_transfer_lines')->insert(['id' => Id::generate()] + $part + $row);
        }
    }
};
