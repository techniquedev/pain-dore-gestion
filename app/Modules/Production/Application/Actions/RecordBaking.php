<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\Gap;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Cuisson (US-04, RG-02), par tout boulanger du site. Pour chaque format :
 * baguettes façonnées = baguettes cuites conformes + rebuts, sinon rien n'est validé.
 * Chaque rebut a un motif et une photo. Le lot passe à Cuit, Mis en stock puis
 * Clôturé ; au-dessus du seuil de rebut, alerte direction.
 */
final class RecordBaking
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly Thresholds $thresholds,
        private readonly CodeGenerator $codes,
        private readonly ProductLookup $products,
        private readonly AlertBook $alerts,
        private readonly RecordKneading $kneading,
    ) {}

    /** @param array<string, BakingEntry> $entries ligne du lot => résultat */
    public function handle(string $actorId, string $batchId, array $entries): void
    {
        $this->codes->ensureAvailable();

        Transaction::run(function () use ($actorId, $batchId, $entries) {
            $batch = $this->book->lockBakery($actorId, $batchId, BatchStatus::InOven);
            $siteId = (string) $batch->site_id;
            $lines = DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->get();
            $infos = $this->products->stockInfos(array_values($lines->map(fn ($l) => (string) $l->product_id)->all()));
            $fromIssue = DB::table('production_runs')->where('id', $batch->run_id)->whereNotNull('workshop_issue_id')->exists();
            $good = [];
            $actual = [];
            $scrapTotal = 0;
            $reasons = [];

            foreach ($lines as $line) {
                $title = isset($infos[(string) $line->product_id]) ? $infos[(string) $line->product_id]->title() : 'ce format';
                $entry = $entries[(string) $line->id] ?? throw new BusinessRuleViolation("Résultat de cuisson manquant pour {$title}.");
                $scrapped = $this->scraps($actorId, (string) $line->id, $entry, $title, $reasons);
                if ($entry->good < 0 || (! $fromIssue && $entry->good + $scrapped !== (int) $line->shaped_quantity)) {
                    throw new BusinessRuleViolation(sprintf(
                        '%s : %d baguettes façonnées, mais %d cuites conformes + %d rebuts. Les deux doivent être égaux.',
                        $title, $line->shaped_quantity, $entry->good, $scrapped,
                    ));
                }
                DB::table('production_batch_lines')->where('id', $line->id)
                    ->update([
                        'good_quantity' => $entry->good,
                        'shaped_quantity' => $fromIssue ? $entry->good + $scrapped : (int) $line->shaped_quantity,
                        'version' => (int) $line->version + 1, 'updated_at' => now('UTC'),
                    ]);
                $good[(string) $line->product_id] = $entry->good;
                $actual[(string) $line->product_id] = $entry->good + $scrapped;
                $scrapTotal += $scrapped;
            }

            $maximum = $this->thresholds->for($siteId)['max_scrap_percent'];
            $shaped = array_sum($actual);
            if ($fromIssue) {
                $this->kneading->recordActualYield($actorId, (string) $batch->run_id, $siteId, $batchId, (string) $batch->number, $actual);
            }
            $this->book->advance($actorId, $batchId, BatchStatus::Baked, [
                'shaped_total' => $shaped, 'good_total' => array_sum($good), 'scrap_total' => $scrapTotal, 'max_scrap_percent' => $maximum,
                'baked_by' => $actorId, 'baked_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
            $this->book->stockAndClose($actorId, Permissions::BAKERY_OPERATE, $batchId, $siteId, $good, "Cuisson {$batch->number}");

            if (Decimal::compare($scrapTotal * 100, Decimal::mul($shaped, $maximum)) > 0) {
                $detail = [];
                foreach ($reasons as $reason => $count) {
                    $detail[] = mb_strtolower(ScrapReason::from($reason)->label())." : {$count}";
                }
                $this->alerts->open($actorId, 'scrap_rate', 'high', $siteId, sprintf(
                    "Taux de rebut de %s %%, seuil %s %% (%d rebuts sur %d baguettes façonnées).\n%s",
                    str_replace('.', ',', Decimal::trim(Gap::percent($scrapTotal, $shaped))), str_replace('.', ',', $maximum), $scrapTotal, $shaped, ucfirst(implode(', ', $detail)),
                ), ['type' => ProductionBook::BATCH, 'id' => $batchId, 'number' => (string) $batch->number]);
            }
        });
    }

    /**
     * @param  array<string, int>  $reasons  cumul par motif
     * @return int rebuts du format
     */
    private function scraps(string $actorId, string $lineId, BakingEntry $entry, string $title, array &$reasons): int
    {
        $total = 0;
        foreach ($entry->scraps as $scrap) {
            $note = trim((string) $scrap->note);
            if ($scrap->quantity <= 0) {
                throw new BusinessRuleViolation("{$title} : quantité de rebut invalide.");
            }
            if ($scrap->photoPath === null || $scrap->photoPath === '') {
                throw new BusinessRuleViolation("{$title} : une photo est obligatoire pour chaque rebut.");
            }
            if ($scrap->reason === ScrapReason::Other && $note === '') {
                throw new BusinessRuleViolation("{$title} : préciser le motif « Autre ».");
            }
            DB::table('production_scraps')->insert([
                'id' => Id::generate(), 'batch_line_id' => $lineId, 'quantity' => $scrap->quantity, 'reason' => $scrap->reason->value,
                'note' => $note === '' ? null : mb_substr($note, 0, 200), 'photo_path' => $scrap->photoPath,
            ] + $this->book->common($actorId));
            $reasons[$scrap->reason->value] = ($reasons[$scrap->reason->value] ?? 0) + $scrap->quantity;
            $total += $scrap->quantity;
        }

        return $total;
    }
}
