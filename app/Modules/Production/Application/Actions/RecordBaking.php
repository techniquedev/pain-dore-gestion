<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Cuisson (US-04, RG-02), par l'enfourneur du site : pains cuits conformes et rebuts de chaque format,
 * motif et photo obligatoires. Pâtons reçus ≠ cuits + rebuts : accepté, avec une alerte au responsable de
 * production et à la direction ; au-dessus du seuil de rebut, une autre alerte. Le lot est ensuite à répartir
 * par site : aucun stock n'entre ici.
 */
final class RecordBaking
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly Thresholds $thresholds,
        private readonly ProductLookup $products,
        private readonly AlertBook $alerts,
    ) {}

    /** @param array<string, BakingEntry> $entries ligne du lot => résultat */
    public function handle(string $actorId, string $batchId, array $entries): void
    {
        Transaction::run(function () use ($actorId, $batchId, $entries) {
            $batch = $this->book->lock($actorId, $batchId, BatchStatus::InOven, Permissions::OVEN_OPERATE);
            $siteId = (string) $batch->site_id;
            $subject = ['type' => ProductionBook::BATCH, 'id' => $batchId, 'number' => (string) $batch->number];
            $lines = DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->get();
            $infos = $this->products->stockInfos(array_values($lines->map(fn ($l) => (string) $l->product_id)->all()));
            $good = 0;
            $scrapped = 0;
            $reasons = [];
            $gaps = [];

            foreach ($lines as $line) {
                $title = isset($infos[(string) $line->product_id]) ? $infos[(string) $line->product_id]->title() : 'ce format';
                $entry = $entries[(string) $line->id] ?? throw new BusinessRuleViolation("Résultat de cuisson manquant pour {$title}.");
                $scrap = $this->book->scraps($actorId, (string) $line->id, $entry, $title, $reasons);
                $received = (int) $line->received_quantity;
                if ($entry->good + $scrap !== $received) {
                    $gaps[] = sprintf('%s : %d pâtons reçus, %d pains cuits + %d rebuts, écart %+d', $title, $received, $entry->good, $scrap, $entry->good + $scrap - $received);
                }
                DB::table('production_batch_lines')->where('id', $line->id)
                    ->update(['good_quantity' => $entry->good, 'version' => (int) $line->version + 1, 'updated_at' => now('UTC')]);
                $good += $entry->good;
                $scrapped += $scrap;
            }

            $maximum = $this->thresholds->for($siteId)['max_scrap_percent'];
            $this->book->advance($actorId, $batchId, BatchStatus::Baked, [
                'good_total' => $good, 'scrap_total' => $scrapped, 'max_scrap_percent' => $maximum,
                'baked_by' => $actorId, 'baked_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
            if ($good === 0) {
                // Rien à répartir.
                $this->book->advance($actorId, $batchId, BatchStatus::Closed);
            }
            if ($gaps !== []) {
                $this->alerts->open($actorId, 'dough_gap', 'high', $siteId, "Cuisson : des pâtons ne sont ni cuits ni en rebut\n".implode("\n", $gaps), $subject);
            }
            $this->book->scrapAlert($actorId, $siteId, $scrapped, $good + $scrapped, $maximum, $reasons, $subject);
        });
    }
}
