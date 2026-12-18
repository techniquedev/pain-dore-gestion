<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\ShelfTransfer;
use App\Modules\Inventory\Application\Shelving;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;

/** Correction d'un mauvais rangement : d'un emplacement à un autre du même site, tout site, avec un motif. Direction seulement. */
final class MoveBetweenLocations
{
    public const REASON_MAX = 200;

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ShelfTransfer $transfer,
    ) {}

    /** @param list<DeliveryLine> $lines */
    public function handle(string $actorId, string $fromWarehouseId, array $lines, string $reason): void
    {
        $from = DB::table('warehouses')->where('id', $fromWarehouseId)->whereIn('type', StockLocation::values())
            ->where('is_active', true)->whereNull('deleted_at')->first(['site_id'])
            ?? throw new BusinessRuleViolation('Emplacement de départ introuvable ou inactif.');
        $this->authorizer->ensure($actorId, Permissions::SHELF_MOVE, (string) $from->site_id);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw new BusinessRuleViolation(sprintf('Le motif du déplacement est obligatoire (%d caractères au plus).', self::REASON_MAX));
        }

        $this->transfer->handle($actorId, $fromWarehouseId, (string) $from->site_id, $lines, Permissions::SHELF_MOVE,
            Shelving::MOVE_LABEL.' : '.$reason, 'inventory.shelf.moved', $reason);
    }
}
