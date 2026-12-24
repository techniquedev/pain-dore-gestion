<?php

declare(strict_types=1);

namespace App\Modules\Sales\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rapproche l'argent de la caisse de son détail : tickets, sessions, remises, versements, sorties de stock.
 * Lecture seule. Planifiée chaque nuit. Code retour 1 s'il y a au moins un écart.
 *
 * Chaque contrôle rend les pièces en défaut (numéro). Un écart ici n'est pas un écart de caisse (argent
 * manquant, déjà signalé par une alerte) : c'est une donnée enregistrée qui contredit une autre.
 *
 * Seuls les rapprochements entre tables sont faits ici. Ceux d'une même ligne sont des contraintes CHECK,
 * refusées dès l'écriture : montant d'une ligne, monnaie rendue, attendu et écart d'une session, écarts
 * d'une remise ou d'un versement.
 */
final class VerifySalesCommand extends Command
{
    protected $signature = 'sales:verify';

    protected $description = 'Vérifie que tickets, sessions de caisse, remises et versements concordent avec leur détail';

    private const CHECKS = [
        'Ticket dont le total diffère de ses lignes' => <<<'SQL'
            SELECT s.number FROM sales s
            WHERE s.total_amount <> (SELECT COALESCE(SUM(l.line_total), 0) FROM sale_lines l WHERE l.sale_id = s.id)
            SQL,
        'Ticket dont les sorties de stock diffèrent des quantités vendues' => <<<'SQL'
            SELECT DISTINCT t.number FROM (
                SELECT s.id, s.number, s.status, l.product_id, SUM(l.quantity) AS sold
                FROM sales s JOIN sale_lines l ON l.sale_id = s.id GROUP BY s.id, s.number, s.status, l.product_id
            ) t
            WHERE CASE WHEN t.status = 'completed' THEN t.sold ELSE 0 END <> COALESCE((
                SELECT -SUM(m.quantity) FROM stock_movements m
                WHERE m.reference_type = 'sale' AND m.reference_id = t.id AND m.product_id = t.product_id
            ), 0)
            SQL,
        'Session clôturée dont les totaux diffèrent de ses tickets' => <<<'SQL'
            SELECT c.number FROM cash_sessions c
            CROSS JOIN LATERAL (
                SELECT COALESCE(SUM(total_amount) FILTER (WHERE status = 'completed' AND payment_method = 'cash'), 0) AS cash,
                       COALESCE(SUM(total_amount) FILTER (WHERE status = 'completed' AND payment_method = 'mobile_money'), 0) AS mobile,
                       COUNT(*) FILTER (WHERE status = 'completed') AS kept,
                       COUNT(*) FILTER (WHERE status <> 'completed') AS cancelled
                FROM sales WHERE session_id = c.id
            ) s
            WHERE c.status <> 'open' AND (c.cash_total <> s.cash OR c.mobile_total <> s.mobile OR c.sales_count <> s.kept
                OR c.cancelled_count <> s.cancelled)
            SQL,
        'Session ouverte qui porte déjà des montants de clôture' => <<<'SQL'
            SELECT number FROM cash_sessions WHERE status = 'open' AND (closed_at IS NOT NULL OR counted_amount IS NOT NULL)
            SQL,
        'Remise dont le montant annoncé diffère du comptage moins le fond laissé' => <<<'SQL'
            SELECT h.number FROM cash_handovers h JOIN cash_sessions c ON c.id = h.session_id
            WHERE h.declared_amount <> c.counted_amount - h.kept_amount
            SQL,
        'Versement dont le montant diffère des remises qu’il regroupe' => <<<'SQL'
            SELECT r.number FROM cash_remittances r
            WHERE r.declared_amount <> (SELECT COALESCE(SUM(h.received_amount), 0) FROM cash_handovers h WHERE h.remittance_id = r.id)
            SQL,
    ];

    public function handle(): int
    {
        $failures = [];
        foreach (self::CHECKS as $label => $sql) {
            $numbers = array_map(fn ($row) => (string) $row->number, DB::select($sql));
            if ($numbers !== []) {
                $failures[] = [$label, count($numbers), implode(', ', array_slice($numbers, 0, 10)).(count($numbers) > 10 ? '…' : '')];
            }
        }

        if ($failures === []) {
            $this->info('Caisse cohérente : tickets, sessions, remises et versements concordent avec leur détail.');

            return self::SUCCESS;
        }

        $this->error(count($failures).' contrôle(s) en échec.');
        $this->table(['Contrôle', 'Nombre', 'Pièces'], $failures);
        Log::critical('sales:verify a détecté des écarts', ['ecarts' => $failures]);

        return self::FAILURE;
    }
}
