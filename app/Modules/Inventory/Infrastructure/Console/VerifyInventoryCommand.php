<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule chaque niveau de stock depuis le journal et signale tout écart. Contrôle aussi les lots :
 * aucun reste négatif, et jamais plus de quantité en lots que dans l'emplacement (du stock sans lot peut
 * s'y ajouter, le pain par exemple). Lecture seule. Planifiée chaque nuit, sur le central et sur les sites.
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

        $lots = DB::select(<<<'SQL'
            SELECT t.warehouse_id, t.product_id, t.lots_qty, t.lowest, COALESCE(l.quantity, 0) AS level_qty
            FROM (
                SELECT warehouse_id, product_id, SUM(quantity) AS lots_qty, MIN(quantity) AS lowest
                FROM stock_lots
                GROUP BY warehouse_id, product_id
            ) t
            LEFT JOIN stock_levels l ON l.warehouse_id = t.warehouse_id AND l.product_id = t.product_id
            WHERE t.lowest < 0 OR t.lots_qty > COALESCE(l.quantity, 0)
            SQL);

        if ($rows === [] && $lots === []) {
            $this->info('Stocks cohérents : chaque niveau correspond au journal, et les lots à leur emplacement.');

            return self::SUCCESS;
        }

        $report = array_map(fn ($r) => [
            $r->warehouse_id, $r->product_id, $r->journal_qty, $r->level_qty,
        ], $rows);
        $lotReport = array_map(fn ($r) => [
            $r->warehouse_id, $r->product_id, $r->lots_qty, $r->lowest, $r->level_qty,
        ], $lots);

        if ($report !== []) {
            $this->error(count($report).' écart(s) entre niveau et journal.');
            $this->table(['Entrepôt', 'Produit', 'Journal', 'Niveau'], $report);
        }
        if ($lotReport !== []) {
            $this->error(count($lotReport).' écart(s) entre lots et niveau.');
            $this->table(['Entrepôt', 'Produit', 'Total des lots', 'Plus petit lot', 'Niveau'], $lotReport);
        }
        Log::critical('inventory:verify a détecté des écarts', ['ecarts' => $report, 'lots' => $lotReport]);

        return self::FAILURE;
    }
}
