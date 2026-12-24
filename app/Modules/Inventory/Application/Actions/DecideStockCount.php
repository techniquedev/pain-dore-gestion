<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Valide ou annule un inventaire. La validation applique au stock actuel l'écart constaté au
 * comptage (compté − théorique) : les ventes faites entre-temps restent. Tout ou rien.
 */
final class DecideStockCount
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly RecordStockMovement $movements,
        private readonly Outbox $outbox,
    ) {}

    public function validate(string $actorId, string $countId): void
    {
        Transaction::run(function () use ($actorId, $countId) {
            $count = $this->openCount($countId);
            $this->authorizer->ensure($actorId, Permissions::MOVEMENT_ADJUST, (string) $count->site_id);

            $lines = [];
            foreach (DB::table('stock_count_lines')->where('stock_count_id', $countId)->get() as $line) {
                $gap = Quantity::of((string) $line->counted_quantity, 'stock')->subtract(Quantity::of((string) $line->expected_quantity, 'stock'));
                if (! $gap->isZero()) {
                    $lines[] = new MovementLine((string) $count->warehouse_id, (string) $line->product_id, MovementType::Count, $gap->toDecimal(), reason: 'Inventaire');
                }
            }
            if ($lines !== []) {
                $this->movements->handle($actorId, $lines, ['type' => 'count', 'id' => $countId], permission: Permissions::MOVEMENT_ADJUST);
            }
            $this->close($count, 'validated', ['validated_at' => now('UTC'), 'validated_by' => $actorId]);
        });
    }

    public function cancel(string $actorId, string $countId): void
    {
        Transaction::run(function () use ($actorId, $countId) {
            $count = $this->openCount($countId);
            if ((string) $count->created_by !== $actorId) {
                $this->authorizer->ensure($actorId, Permissions::MOVEMENT_ADJUST, (string) $count->site_id);
            }
            $this->close($count, 'cancelled');
        });
    }

    private function openCount(string $countId): stdClass
    {
        $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
        if ($count === null || $count->status !== 'open') {
            throw new BusinessRuleViolation('Cet inventaire est introuvable ou déjà traité.');
        }

        return $count;
    }

    /** @param array<string, mixed> $values */
    private function close(stdClass $count, string $status, array $values = []): void
    {
        $version = (int) $count->version + 1;
        DB::table('stock_counts')->where('id', $count->id)->update($values + ['status' => $status, 'version' => $version, 'updated_at' => now('UTC')]);
        $this->outbox->record("inventory.count.{$status}", 'stock_counts', (string) $count->id, $version, ['status' => $status], (string) $count->site_id);
    }
}
