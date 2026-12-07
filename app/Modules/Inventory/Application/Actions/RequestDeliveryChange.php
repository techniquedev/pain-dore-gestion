<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Application\StockUnits;
use App\Modules\Inventory\Domain\ChangeReason;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;

/**
 * Le magasinier central ne modifie jamais un bon : il propose une quantité par
 * ligne. Le bon garde ses quantités et son envoi est bloqué jusqu'à la décision.
 */
final class RequestDeliveryChange
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ProductLookup $products,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
    ) {}

    /** @param array<string, array{quantity: string, unit?: string}> $proposed par identifiant de ligne ; 0 = article à retirer */
    public function handle(string $actorId, string $deliveryId, array $proposed, ChangeReason $reason, ?string $comment = null, ?int $version = null): void
    {
        $this->rules->ensureCentral();
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_SEND, (string) $this->rules->find($deliveryId)->site_id);

        Transaction::run(function () use ($actorId, $deliveryId, $proposed, $reason, $comment, $version) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ToPrepare, $version);
            $lines = $this->rules->activeLines($deliveryId);
            $infos = $this->products->stockInfos(array_map(fn ($l) => (string) $l->product_id, $lines));
            $changes = [];
            foreach ($lines as $line) {
                $info = $infos[(string) $line->product_id] ?? throw new BusinessRuleViolation('Produit introuvable.');
                $entry = $proposed[(string) $line->id] ?? throw new BusinessRuleViolation("Quantité proposée manquante pour {$info->name}.");
                $quantity = StockUnits::toStock($entry['quantity'], $entry['unit'] ?? MovementLine::UNIT_STOCK, $info);
                if ($quantity->isNegative()) {
                    throw new BusinessRuleViolation("La quantité proposée de {$info->name} ne peut pas être négative.");
                }
                if (Decimal::compare((string) $line->requested_quantity, $quantity->toDecimal()) !== 0) {
                    $changes[] = ['line_id' => (string) $line->id, 'product_id' => $info->id, 'before' => (string) $line->requested_quantity, 'after' => $quantity->toDecimal()];
                }
            }
            if ($changes === []) {
                throw new BusinessRuleViolation('Proposer au moins une quantité différente de celle du bon.');
            }
            $comment = trim((string) $comment);
            $this->journal->transition($actorId, $delivery, DeliveryEventType::ChangeRequested, DeliveryStatus::ChangeRequested, $changes,
                $reason->label(), $comment === '' ? null : mb_substr($comment, 0, 2000));
        });
    }
}
