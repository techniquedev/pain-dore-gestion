<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Étape 2 : le magasinier central saisit les quantités réellement envoyées. Elles
 * sortent du stock de départ (transfer_out) et le bon passe « En cours de
 * livraison ». Une transaction : bon + lignes + mouvements + audit + outbox.
 */
final class SendDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
        private readonly DeliveryRules $rules,
    ) {}

    /** @param array<string, array{quantity: string, unit?: string}> $sent par identifiant de ligne ; 0 = article non envoyé */
    public function handle(string $actorId, string $deliveryId, array $sent): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_SEND, (string) $this->rules->find($deliveryId)->site_id);

        Transaction::run(function () use ($actorId, $deliveryId, $sent) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ToPrepare);
            $lines = $this->rules->lines($deliveryId);
            $infos = $this->products->stockInfos(array_map(fn ($l) => (string) $l->product_id, $lines));
            $now = now('UTC');

            $movements = [];
            $quantities = [];
            foreach ($lines as $line) {
                $info = $infos[(string) $line->product_id] ?? throw new BusinessRuleViolation('Produit introuvable.');
                $entry = $sent[(string) $line->id] ?? throw new BusinessRuleViolation("Quantité envoyée manquante pour {$info->name} (0 si non envoyé).");
                $quantity = StockUnits::toStock($entry['quantity'], $entry['unit'] ?? MovementLine::UNIT_STOCK, $info);
                if ($quantity->isNegative()) {
                    throw new BusinessRuleViolation("La quantité envoyée de {$info->name} ne peut pas être négative.");
                }
                $quantities[] = ['line_id' => (string) $line->id, 'product_id' => $info->id, 'sent_quantity' => $quantity->toDecimal()];
                if ($quantity->isPositive()) {
                    $movements[] = new MovementLine((string) $delivery->from_warehouse_id, $info->id, MovementType::TransferOut, $quantity->toDecimal(), "Envoi {$delivery->number}");
                }
                DB::table('stock_transfer_lines')->where('id', $line->id)->update([
                    'sent_quantity' => $quantity->toDecimal(), 'version' => (int) $line->version + 1, 'updated_at' => $now,
                ]);
            }
            if ($movements === []) {
                throw new BusinessRuleViolation('Aucune quantité envoyée : le bon reste à préparer.');
            }

            $this->movements->handle($actorId, $movements, ['type' => 'transfer', 'id' => $deliveryId], $now, Permissions::DELIVERY_SEND);

            $version = (int) $delivery->version + 1;
            $values = ['status' => DeliveryStatus::Sent->value, 'sent_by' => $actorId];
            DB::table('stock_transfers')->where('id', $deliveryId)->update($values + ['sent_at' => $now, 'version' => $version, 'updated_at' => $now]);

            $after = $values + ['sent_at' => $now->toIso8601ZuluString(), 'lines' => $quantities];
            $this->audit->record($actorId, 'inventory.delivery.sent', 'stock_transfers', $deliveryId, (string) $delivery->site_id, ['status' => $delivery->status], $after);
            $this->outbox->record('inventory.delivery.sent', 'stock_transfers', $deliveryId, $version, $after, (string) $delivery->site_id);
        });
    }
}
