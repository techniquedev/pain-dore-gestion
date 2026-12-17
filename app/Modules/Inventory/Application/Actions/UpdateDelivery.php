<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\DeliveryJournal;
use App\Modules\Inventory\Application\DeliveryRules;
use App\Modules\Inventory\Domain\DeliveryEventType;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * La direction modifie les articles, quantités et emplacements d'arrivée d'un bon « À préparer ». Un
 * article retiré garde sa ligne à 0 : rien n'est supprimé.
 */
final class UpdateDelivery
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly DeliveryRules $rules,
        private readonly DeliveryJournal $journal,
    ) {}

    /** @param list<DeliveryLine> $lines contenu complet du bon */
    public function handle(string $actorId, string $deliveryId, array $lines, string $reason, ?int $version = null): void
    {
        $this->rules->ensureCentral();
        $found = $this->rules->find($deliveryId);
        $this->authorizer->ensure($actorId, Permissions::DELIVERY_CREATE, (string) $found->site_id);
        $reason = $this->rules->text($reason, 'Le motif de la modification est obligatoire.');
        $requested = $this->rules->requested($lines, (string) $found->to_site_id);

        Transaction::run(function () use ($actorId, $deliveryId, $requested, $reason, $version) {
            $delivery = $this->rules->lock($deliveryId, DeliveryStatus::ToPrepare, $version);
            $changes = [];
            $position = 0;
            foreach ($this->rules->lines($deliveryId) as $line) {
                $productId = (string) $line->product_id;
                $position = max($position, (int) $line->position);
                $after = $requested[$productId]['quantity'] ?? '0.000';
                $warehouse = $requested[$productId]['warehouse'] ?? (string) $line->to_warehouse_id;
                unset($requested[$productId]);
                $moved = $warehouse !== (string) $line->to_warehouse_id;
                if ($moved || Decimal::compare((string) $line->requested_quantity, $after) !== 0) {
                    $changes[] = ['line_id' => (string) $line->id, 'product_id' => $productId, 'before' => (string) $line->requested_quantity, 'after' => $after]
                        + ($moved ? ['to_warehouse_id' => $warehouse] : []);
                }
            }
            $this->rules->applyQuantities($changes);

            $now = now('UTC');
            foreach ($requested as $productId => ['quantity' => $quantity, 'warehouse' => $warehouse]) {
                $id = Id::generate();
                DB::table('stock_transfer_lines')->insert([
                    'id' => $id, 'transfer_id' => $deliveryId, 'product_id' => $productId, 'position' => ++$position, 'requested_quantity' => $quantity, 'to_warehouse_id' => $warehouse,
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
                ]);
                $changes[] = ['line_id' => $id, 'product_id' => $productId, 'before' => null, 'after' => $quantity];
            }
            if ($changes === []) {
                throw new BusinessRuleViolation('Ni quantité ni emplacement n’a changé.');
            }
            $this->journal->transition($actorId, $delivery, DeliveryEventType::Updated, DeliveryStatus::ToPrepare, $changes, $reason);
        });
    }
}
