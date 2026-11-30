<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Console;

use App\Modules\Shared\Domain\Id;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule chaque niveau de stock depuis le journal et signale tout écart.
 * Lecture seule. Planifiée chaque nuit sur chaque site.
 * Code retour 1 s'il y a au moins un écart.
 */
final class VerifyInventoryCommand extends Command
{
    protected $signature = 'inventory:verify';

    protected $description = 'Vérifie que chaque niveau de stock correspond à la somme du journal des mouvements';

    public function handle(): int
    {
        $rows = DB::select(<<<'SQL'
            SELECT j.warehouse_id, j.product_id, j.journal_qty, COALESCE(l.quantity, 0) AS level_qty
            FROM (
                SELECT warehouse_id, product_id, SUM(quantity) AS journal_qty
                FROM stock_movements
                GROUP BY warehouse_id, product_id
            ) j
            LEFT JOIN stock_levels l ON l.warehouse_id = j.warehouse_id AND l.product_id = j.product_id
            WHERE l.id IS NULL OR l.quantity <> j.journal_qty
            UNION ALL
            SELECT l.warehouse_id, l.product_id, 0 AS journal_qty, l.quantity AS level_qty
            FROM stock_levels l
            WHERE l.quantity <> 0 AND NOT EXISTS (
                SELECT 1 FROM stock_movements m WHERE m.warehouse_id = l.warehouse_id AND m.product_id = l.product_id
            )
            SQL);

        if ($rows === []) {
            $this->info('Stocks cohérents : chaque niveau correspond au journal.');

            return self::SUCCESS;
        }

        $report = array_map(fn ($r) => [
            Id::fromBytes($r->warehouse_id), Id::fromBytes($r->product_id), $r->journal_qty, $r->level_qty,
        ], $rows);

        $this->error(count($rows).' écart(s) détecté(s).');
        $this->table(['Entrepôt', 'Produit', 'Journal', 'Niveau'], $report);
        Log::critical('inventory:verify a détecté des écarts', ['ecarts' => $report]);

        return self::FAILURE;
    }
}
