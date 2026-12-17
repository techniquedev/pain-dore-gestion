<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Production\Application\DairyRequests;
use App\Modules\Production\Application\Dispatches;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * L'enfourneur (pains), le pâtissier ou le producteur laitier répartit un lot entre les sites destinataires, le sien compris.
 * En une ou plusieurs fois, jamais plus que les pièces conformes. Le stock n'entre qu'à la confirmation du site.
 * Un envoi de produits laitiers sert les demandes validées du site.
 */
final class DispatchBatch
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly Dispatches $dispatches,
        private readonly DairyRequests $dairy,
        private readonly CodeGenerator $codes,
        private readonly ProductLookup $products,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /**
     * @param  array<string, array<string, int>>  $quantities  site => ligne du lot => pièces
     * @return list<string> numéros des répartitions
     */
    public function handle(string $actorId, string $batchId, array $quantities): array
    {
        $this->codes->ensureAvailable();
        $quantities = array_filter(array_map(fn (array $lines) => array_filter($lines, fn (int $q) => $q !== 0), $quantities));
        if ($quantities === []) {
            throw new BusinessRuleViolation('Indiquer au moins une quantité pour un site.');
        }
        $sites = array_column($this->dispatches->destinations(), 'label', 'id');

        return Transaction::run(function () use ($actorId, $batchId, $quantities, $sites) {
            $batch = $this->book->lock($actorId, $batchId, BatchStatus::Baked);
            $siteId = (string) $batch->site_id;
            $lines = DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->get()->keyBy('id');
            $remaining = $this->dispatches->remaining($batchId);
            $numbers = [];
            foreach ($quantities as $toSiteId => $pieces) {
                if (! isset($sites[$toSiteId])) {
                    throw new BusinessRuleViolation('Choisir un site destinataire actif, qui a des emplacements de stock.');
                }
                $id = Id::generate();
                $number = $this->codes->dispatch();
                $values = ['number' => $number, 'batch_id' => $batchId, 'to_site_id' => $toSiteId, 'status' => 'sent'];
                DB::table('production_dispatches')->insert(['id' => $id, 'site_id' => $siteId] + $values + $this->book->common($actorId));
                $sent = [];
                foreach ($pieces as $lineId => $count) {
                    $line = $lines->get($lineId) ?? throw new BusinessRuleViolation('Ce produit ne fait pas partie du lot.');
                    if ($count < 0) {
                        throw new BusinessRuleViolation('Les quantités à répartir doivent être positives.');
                    }
                    $remaining[$lineId] -= $count;
                    if ($remaining[$lineId] < 0) {
                        $title = $this->products->stockInfo((string) $line->product_id)?->title() ?? 'Ce produit';
                        throw new BusinessRuleViolation(sprintf('%s : %d pièces réparties en trop. Le total ne peut pas dépasser les pièces conformes du lot.', $title, -$remaining[$lineId]));
                    }
                    $sent[(string) $line->product_id] = ($sent[(string) $line->product_id] ?? 0) + $count;
                    DB::table('production_dispatch_lines')->insert([
                        'id' => Id::generate(), 'dispatch_id' => $id, 'batch_line_id' => $lineId, 'product_id' => (string) $line->product_id,
                        'position' => (int) $line->position, 'sent_quantity' => $count,
                    ] + $this->book->common($actorId));
                }
                $after = $values + ['lines' => $pieces];
                $this->audit->record($actorId, 'production.dispatch.sent', 'production_dispatches', $id, $siteId, null, $after);
                $this->outbox->record('production.dispatch.sent', 'production_dispatches', $id, 1, $after, $siteId);
                if ($batch->line === ProductionLine::Dairy->value) {
                    $this->dairy->serve($actorId, (string) $toSiteId, $sent);
                }
                $numbers[] = $number;
            }
            if (array_sum($remaining) === 0) {
                $this->book->advance($actorId, $batchId, BatchStatus::Dispatched);
                $this->dispatches->closeIfReceived($actorId, $batchId);
            }

            return $numbers;
        });
    }
}
