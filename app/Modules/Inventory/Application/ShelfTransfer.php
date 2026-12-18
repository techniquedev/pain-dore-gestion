<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;

/**
 * Écritures communes à la mise en rayon et au déplacement entre emplacements, dans un même site, tout ou rien.
 * Les droits sont vérifiés par l'Action appelante, puis à chaque mouvement. La fiche produit doit autoriser
 * l'emplacement d'arrivée. Les lots suivent les produits ; sans choix, la date limite la plus proche part
 * d'abord ; un lot périmé est refusé (RecordStockMovement).
 */
final class ShelfTransfer
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly StockLots $lots,
        private readonly RecordStockMovement $movements,
    ) {}

    /** @param list<DeliveryLine> $lines emplacement d'arrivée par article ; null : le principal */
    public function handle(string $actorId, string $fromWarehouseId, string $siteId, array $lines, string $permission, string $label, string $event, ?string $reason = null): void
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins un produit.');
        }
        $warehouses = DB::table('warehouses')->where('site_id', $siteId)->whereIn('type', StockLocation::values())
            ->where('is_active', true)->whereNull('deleted_at')->pluck('id', 'type');
        $infos = $this->products->stockInfos(array_map(fn (DeliveryLine $l) => $l->productId, $lines));
        $targets = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $info = $infos[$line->productId] ?? null;
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            $location = StockLocation::tryFrom($line->location ?? $info->mainLocation);
            if ($location === null || ! isset($warehouses[$location->value])) {
                throw new BusinessRuleViolation('Emplacement d’arrivée introuvable ou inactif.');
            }
            $info->ensureAllowedIn($location);
            $targets[$i] = (string) $warehouses[$location->value];
            if ($targets[$i] === $fromWarehouseId) {
                throw new BusinessRuleViolation('Choisir deux emplacements différents.');
            }
            if ($info->type === 'finished' && ! ctype_digit($line->quantity)) {
                throw new BusinessRuleViolation("{$info->title()} : saisir des pièces entières.");
            }
            if (isset($seen[$info->id])) {
                throw new BusinessRuleViolation("{$info->title()} est en double.");
            }
            $seen[$info->id] = ['quantity' => $line->quantity, 'to_warehouse_id' => $targets[$i]];
        }

        Transaction::run(function () use ($actorId, $siteId, $fromWarehouseId, $targets, $lines, $seen, $permission, $label, $event, $reason) {
            $id = Id::generate();
            $reference = ['type' => Shelving::REFERENCE, 'id' => $id];
            $out = $this->movements->handle($actorId, array_map(fn (DeliveryLine $l) => new MovementLine(
                $fromWarehouseId, $l->productId, MovementType::TransferOut, $l->quantity, $label,
                firstLot: $this->lots->chosen($l->lotId, $fromWarehouseId, $l->productId), neverNegative: true,
            ), $lines), $reference, null, $permission);
            $in = [];
            foreach ($lines as $i => $l) {
                $in[] = new MovementLine($targets[$i], $l->productId, MovementType::TransferIn, $l->quantity, $label, lots: $out->lots[$i] ?? []);
            }
            $this->movements->handle($actorId, $in, $reference, null, $permission);
            $this->audit->record($actorId, $event, Shelving::REFERENCE, $id, $siteId, null, [
                'from_warehouse_id' => $fromWarehouseId, 'lines' => $seen, ...($reason === null ? [] : ['reason' => $reason]),
            ]);
        });
    }
}
