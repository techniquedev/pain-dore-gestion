<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Dispatches;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\StockMove;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Le gérant ou l'agent du site destinataire confirme, à l'aveugle, ce qu'il reçoit de la production : c'est
 * cette quantité qui entre en stock, dans l'emplacement principal de chaque produit. Un écart ouvre une alerte,
 * sans rien en dire à celui qui réceptionne.
 */
final class ReceiveDispatch
{
    public function __construct(
        private readonly Dispatches $dispatches,
        private readonly WorkshopStock $stock,
        private readonly ProductLookup $products,
        private readonly AlertBook $alerts,
        private readonly AuditTrail $audit,
        private readonly Outbox $outbox,
    ) {}

    /** @param array<string, int> $received ligne de la répartition => pièces comptées */
    public function handle(string $actorId, string $dispatchId, array $received, ?string $comment = null): void
    {
        Transaction::run(function () use ($actorId, $dispatchId, $received, $comment) {
            $dispatch = DB::table('production_dispatches')->where('id', $dispatchId)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Envoi inconnu.');
            $toSiteId = (string) $dispatch->to_site_id;
            if (! $this->dispatches->receives($actorId, $toSiteId)) {
                throw new AuthorizationException('Permission refusée : '.Permissions::DELIVERY_RECEIVE);
            }
            if ($dispatch->status !== 'sent') {
                throw new BusinessRuleViolation("L’envoi {$dispatch->number} est déjà réceptionné.");
            }
            if ((string) $dispatch->created_by === $actorId) {
                throw new BusinessRuleViolation('Celui qui répartit ne réceptionne pas : demander au gérant ou à l’agent du site.');
            }
            $batch = DB::table('production_batches')->where('id', $dispatch->batch_id)->lockForUpdate()->first() ?? throw new BusinessRuleViolation('Lot inconnu.');
            $lines = DB::table('production_dispatch_lines')->where('dispatch_id', $dispatchId)->orderBy('position')->get();
            $infos = $this->products->stockInfos(array_values($lines->map(fn ($l) => (string) $l->product_id)->all()));
            $moves = [];
            $gaps = [];
            $counts = [];
            foreach ($lines as $line) {
                $info = $infos[(string) $line->product_id] ?? throw new BusinessRuleViolation('Produit inconnu.');
                $count = $received[(string) $line->id] ?? throw new BusinessRuleViolation("Quantité reçue manquante pour {$info->title()}.");
                if ($count < 0) {
                    throw new BusinessRuleViolation("{$info->title()} : quantité reçue invalide.");
                }
                DB::table('production_dispatch_lines')->where('id', $line->id)
                    ->update(['received_quantity' => $count, 'version' => (int) $line->version + 1, 'updated_at' => now('UTC')]);
                $counts[(string) $line->product_id] = $count;
                if ($count > 0) {
                    $moves[] = new StockMove($this->stock->arrival($toSiteId, $info), $info->id, true, (string) $count, "Réception production {$dispatch->number}", (string) $batch->number,
                        $batch->expires_on === null ? null : (string) $batch->expires_on);
                }
                if ($count !== (int) $line->sent_quantity) {
                    $gaps[] = sprintf('%s : %d envoyés, %d reçus, écart %+d', $info->title(), $line->sent_quantity, $count, $count - (int) $line->sent_quantity);
                }
            }
            if ($moves !== []) {
                $this->stock->move($actorId, Permissions::DELIVERY_RECEIVE, $moves, ['type' => Dispatches::REFERENCE, 'id' => $dispatchId]);
            }
            $note = trim((string) $comment);
            $values = [
                'status' => 'received', 'received_by' => $actorId, 'received_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'comment' => $note === '' ? null : mb_substr($note, 0, 500),
            ];
            $version = (int) $dispatch->version + 1;
            DB::table('production_dispatches')->where('id', $dispatchId)->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            $after = $values + ['lines' => $counts];
            $this->audit->record($actorId, 'production.dispatch.received', 'production_dispatches', $dispatchId, $toSiteId, ['status' => 'sent'], $after);
            $this->outbox->record('production.dispatch.received', 'production_dispatches', $dispatchId, $version, $after, $toSiteId);
            if ($gaps !== []) {
                $this->alerts->open($actorId, 'dispatch_gap', 'high', $toSiteId, "Réception de l’envoi {$dispatch->number}\n".implode("\n", $gaps).($note === '' ? '' : "\nNote du site : {$note}"),
                    ['type' => ProductionBook::BATCH, 'id' => (string) $batch->id, 'number' => (string) $batch->number]);
            }
            $this->dispatches->closeIfReceived($actorId, (string) $batch->id);
        });
    }
}
