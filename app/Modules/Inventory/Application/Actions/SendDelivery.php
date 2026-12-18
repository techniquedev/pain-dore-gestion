<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Étape 2 : le magasinier général envoie exactement les quantités du bon (sinon,
 * il demande une modification). Elles sortent du stock de départ (transfer_out) et
 * le bon passe « En cours de livraison ». Les lots partent par date limite la plus
 * proche, sauf lot choisi par le magasinier (US-23). Chaque ligne est alors découpée par
 * lot parti, pour que le site réceptionne lot par lot (décision du 18/12/2026). Une transaction : bon + lignes + mouvements + audit + outbox.
 */
final class SendDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly RecordStockMovement $movements,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
        private readonly StockLots $lots,
    ) {}

    /** @param array<string, string> $lotIds ligne => lot à prendre en premier (stock_lots) */
    public function handle(string $actorId, string $deliveryId, ?int $version = null, array $lotIds = []): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_SEND, (string) $this->rules->find($deliveryId)->site_id);

        Transaction::run(function () use ($actorId, $deliveryId, $version, $lotIds) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ToPrepare, $version);
            $lines = $this->rules->activeLines($deliveryId);
            $now = now('UTC');

            $movements = [];
            foreach ($lines as $line) {
                $movements[] = new MovementLine((string) $delivery->from_warehouse_id, (string) $line->product_id, MovementType::TransferOut, (string) $line->requested_quantity, "Envoi {$delivery->number}",
                    firstLot: $this->lots->chosen($lotIds[(string) $line->id] ?? null, (string) $delivery->from_warehouse_id, (string) $line->product_id));
            }

            $result = $this->movements->handle($actorId, $movements, ['type' => 'transfer', 'id' => $deliveryId], $now, Permissions::DELIVERY_SEND);
            $quantities = [];
            foreach ($lines as $i => $line) {
                array_push($quantities, ...$this->split($line, $result->lots[$i] ?? [], $now));
            }

            $next = (int) $delivery->version + 1;
            $values = ['status' => DeliveryStatus::Sent->value, 'sent_by' => $actorId];
            DB::table('stock_transfers')->where('id', $deliveryId)->update($values + ['sent_at' => $now, 'version' => $next, 'updated_at' => $now]);

            $after = $values + ['sent_at' => $now->toIso8601ZuluString(), 'lines' => $quantities];
            $this->journal->event($actorId, $deliveryId, DeliveryEventType::Sent);
            $this->audit->record($actorId, 'inventory.delivery.sent', 'stock_transfers', $deliveryId, (string) $delivery->site_id, ['status' => $delivery->status], $after);
            $this->outbox->record('inventory.delivery.sent', 'stock_transfers', $deliveryId, $next, $after, (string) $delivery->site_id);
        });
    }

    /**
     * Une ligne par lot parti, et une sans lot pour le reste. La ligne du bon garde le premier.
     *
     * @param  list<array{lot_number: string, expires_on: string, quantity: string}>  $lots
     * @return list<array<string, string|null>> lignes envoyées
     */
    private function split(stdClass $line, array $lots, DateTimeInterface $now): array
    {
        $rest = Quantity::of((string) $line->requested_quantity, 'stock');
        $parts = [];
        foreach ($lots as $lot) {
            $rest = $rest->subtract(Quantity::of($lot['quantity'], 'stock'));
            $parts[] = [$lot['lot_number'], $lot['expires_on'], $lot['quantity']];
        }
        if ($rest->isPositive()) {
            $parts[] = [null, null, $rest->toDecimal()];
        }
        $sent = [];
        foreach ($parts as $i => [$number, $expiresOn, $quantity]) {
            $id = $i === 0 ? (string) $line->id : Id::generate();
            $values = ['requested_quantity' => $quantity, 'sent_quantity' => $quantity, 'lot_number' => $number, 'expires_on' => $expiresOn, 'updated_at' => $now];
            if ($i === 0) {
                DB::table('stock_transfer_lines')->where('id', $id)->update($values + ['version' => (int) $line->version + 1]);
            } else {
                DB::table('stock_transfer_lines')->insert(['id' => $id, 'version' => 1, 'created_at' => $now] + $values + (array) $line);
            }
            $sent[] = ['line_id' => $id, 'product_id' => (string) $line->product_id, 'sent_quantity' => $quantity, 'lot_number' => $number, 'expires_on' => $expiresOn];
        }

        return $sent;
    }
}
