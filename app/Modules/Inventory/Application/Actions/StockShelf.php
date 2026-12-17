<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Shelving;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Mise en rayon : du magasin général, ou d'un emplacement, vers un des trois emplacements du même site,
 * tout ou rien. La fiche produit doit autoriser l'emplacement d'arrivée.
 * Les lots suivent les produits. Sans choix, la date limite la plus proche part d'abord ;
 * un lot périmé est refusé (RecordStockMovement).
 */
final class StockShelf
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly AuditTrail $audit,
        private readonly ProductLookup $products,
        private readonly StockLots $lots,
        private readonly RecordStockMovement $movements,
    ) {}

    /** @param list<DeliveryLine> $lines */
    public function handle(string $actorId, string $fromWarehouseId, string $toWarehouseId, array $lines): void
    {
        $from = $this->warehouse($fromWarehouseId, WarehouseType::stores(), 'Lieu de départ');
        $to = $this->warehouse($toWarehouseId, StockLocation::values(), 'Emplacement d’arrivée');
        $siteId = (string) $from->site_id;
        $this->authorizer->ensure($actorId, Permissions::SHELF_STOCK, $siteId);
        if ((string) $to->site_id !== $siteId) {
            throw new BusinessRuleViolation('La mise en rayon se fait dans un même site.');
        }
        if ($fromWarehouseId === $toWarehouseId) {
            throw new BusinessRuleViolation('Choisir deux emplacements différents.');
        }
        if ($lines === []) {
            throw new BusinessRuleViolation('Ajouter au moins un produit.');
        }
        $infos = $this->products->stockInfos(array_map(fn (DeliveryLine $l) => $l->productId, $lines));
        $seen = [];
        foreach ($lines as $line) {
            $info = $infos[$line->productId] ?? null;
            if ($info === null || ! $info->isActive) {
                throw new BusinessRuleViolation('Produit introuvable ou inactif.');
            }
            $info->ensureAllowedIn(StockLocation::from((string) $to->type));
            if ($info->type === 'finished' && ! ctype_digit($line->quantity)) {
                throw new BusinessRuleViolation("{$info->title()} : mettre en rayon des pièces entières.");
            }
            if (isset($seen[$info->id])) {
                throw new BusinessRuleViolation("{$info->title()} est en double.");
            }
            $seen[$info->id] = $line->quantity;
        }

        Transaction::run(function () use ($actorId, $siteId, $fromWarehouseId, $toWarehouseId, $lines, $seen) {
            $id = Id::generate();
            $reference = ['type' => Shelving::REFERENCE, 'id' => $id];
            $out = $this->movements->handle($actorId, array_map(fn (DeliveryLine $l) => new MovementLine(
                $fromWarehouseId, $l->productId, MovementType::TransferOut, $l->quantity, Shelving::LABEL,
                firstLot: $this->lots->chosen($l->lotId, $fromWarehouseId, $l->productId), neverNegative: true,
            ), $lines), $reference, null, Permissions::SHELF_STOCK);
            $in = [];
            foreach ($lines as $i => $l) {
                $in[] = new MovementLine($toWarehouseId, $l->productId, MovementType::TransferIn, $l->quantity, Shelving::LABEL, lots: $out->lots[$i] ?? []);
            }
            $this->movements->handle($actorId, $in, $reference, null, Permissions::SHELF_STOCK);
            $this->audit->record($actorId, 'inventory.shelf.stocked', Shelving::REFERENCE, $id, $siteId, null, [
                'from_warehouse_id' => $fromWarehouseId, 'to_warehouse_id' => $toWarehouseId, 'lines' => $seen,
            ]);
        });
    }

    /** @param list<string> $types */
    private function warehouse(string $id, array $types, string $label): stdClass
    {
        return DB::table('warehouses')->where('id', $id)->whereIn('type', $types)->where('is_active', true)->whereNull('deleted_at')->first()
            ?? throw new BusinessRuleViolation("{$label} introuvable ou inactif.");
    }
}
