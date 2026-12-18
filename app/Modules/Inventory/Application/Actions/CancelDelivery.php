<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\Decimal;

/**
 * La direction annule un bon « À préparer » ou « En cours de livraison ». Une fois
 * envoyé, des contre-mouvements (transfer_in au départ) remettent exactement les
 * quantités et les lots envoyés au magasin général.
 */
final class CancelDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly RecordStockMovement $movements,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
    ) {}

    public function handle(string $actorId, string $deliveryId, string $reason, ?int $version = null): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_CREATE, (string) $this->rules->find($deliveryId)->site_id);
        $reason = $this->rules->text($reason, 'Le motif de l’annulation est obligatoire.');

        Transaction::run(function () use ($actorId, $deliveryId, $reason, $version) {
            $delivery = $this->rules->lock($deliveryId, [DeliveryStatus::ToPrepare, DeliveryStatus::Sent], $version);
            if ($delivery->status === DeliveryStatus::Sent->value) {
                $movements = [];
                foreach ($this->rules->lines($deliveryId) as $line) {
                    if (Decimal::compare((string) ($line->sent_quantity ?? '0'), '0') > 0) {
                        $movements[] = new MovementLine((string) $delivery->from_warehouse_id, (string) $line->product_id, MovementType::TransferIn,
                            (string) $line->sent_quantity, "Annulation {$delivery->number}", lots: $line->lot_number === null ? []
                                : [['lot_number' => (string) $line->lot_number, 'expires_on' => (string) $line->expires_on, 'quantity' => (string) $line->sent_quantity]]);
                    }
                }
                $this->movements->handle($actorId, $movements, ['type' => 'transfer', 'id' => $deliveryId], now('UTC'), Permissions::DELIVERY_CREATE);
            }
            $this->journal->transition($actorId, $delivery, DeliveryEventType::Cancelled, DeliveryStatus::Cancelled, reason: $reason);
        });
    }
}
