<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Passage des pâtons : le boulanger les remet, l'enfourneur du site confirme ce qu'il reçoit, format par
 * format. Un écart est accepté et ouvre une alerte (responsable de production, direction).
 */
final class HandDough
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly ProductLookup $products,
        private readonly AlertBook $alerts,
    ) {}

    /** « Remettre à l'enfourneur » : Pâtons faits -> Remis. */
    public function hand(string $actorId, string $batchId): void
    {
        Transaction::run(function () use ($actorId, $batchId) {
            $this->book->lock($actorId, $batchId, BatchStatus::Created, Permissions::BAKERY_OPERATE);
            $this->book->advance($actorId, $batchId, BatchStatus::Handed, ['handed_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        });
    }

    /**
     * « Confirmer les pâtons reçus » : Remis -> Au four.
     *
     * @param  array<string, int>  $received  ligne du lot => pâtons comptés
     */
    public function receive(string $actorId, string $batchId, array $received): void
    {
        Transaction::run(function () use ($actorId, $batchId, $received) {
            $batch = $this->book->lock($actorId, $batchId, BatchStatus::Handed, Permissions::OVEN_OPERATE);
            $lines = DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->get();
            $infos = $this->products->stockInfos(array_values($lines->map(fn ($l) => (string) $l->product_id)->all()));
            $gaps = [];
            $total = 0;
            foreach ($lines as $line) {
                $title = isset($infos[(string) $line->product_id]) ? $infos[(string) $line->product_id]->title() : 'Format inconnu';
                $count = $received[(string) $line->id] ?? throw new BusinessRuleViolation("Pâtons reçus manquants pour {$title}.");
                if ($count < 0) {
                    throw new BusinessRuleViolation("{$title} : quantité reçue invalide.");
                }
                DB::table('production_batch_lines')->where('id', $line->id)
                    ->update(['received_quantity' => $count, 'version' => (int) $line->version + 1, 'updated_at' => now('UTC')]);
                $total += $count;
                if ($count !== (int) $line->shaped_quantity) {
                    $gaps[] = sprintf('%s : %d pâtons remis, %d reçus, écart %+d', $title, $line->shaped_quantity, $count, $count - (int) $line->shaped_quantity);
                }
            }
            $this->book->advance($actorId, $batchId, BatchStatus::InOven, [
                'received_total' => $total, 'oven_by' => $actorId, 'oven_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
            if ($gaps !== []) {
                $this->alerts->open($actorId, 'dough_gap', 'high', (string) $batch->site_id, "Remise des pâtons à l’enfourneur\n".implode("\n", $gaps),
                    ['type' => ProductionBook::BATCH, 'id' => $batchId, 'number' => (string) $batch->number]);
            }
        });
    }
}
