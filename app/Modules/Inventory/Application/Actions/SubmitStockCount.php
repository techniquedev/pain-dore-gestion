<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un inventaire compté (magasin général ou rayon), sans toucher au stock :
 * le stock théorique du moment est gardé à côté du compté, pour la validation.
 */
final class SubmitStockCount
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly ProductLookup $products,
        private readonly Outbox $outbox,
    ) {}

    /** @param array<string, string> $counted id du produit => quantité comptée, en unité de stock */
    public function handle(string $actorId, string $warehouseId, array $counted): string
    {
        if ($counted === []) {
            throw new BusinessRuleViolation('Saisissez au moins une quantité comptée.');
        }

        return Transaction::run(function () use ($actorId, $warehouseId, $counted) {
            // Verrou sur le lieu : un seul inventaire en attente à la fois.
            $warehouse = DB::table('warehouses')->where('id', $warehouseId)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($warehouse === null || ! $warehouse->is_active) {
                throw new BusinessRuleViolation('Emplacement introuvable ou inactif.');
            }
            $siteId = (string) $warehouse->site_id;
            $this->authorizer->ensure($actorId, Permissions::COUNT_MANAGE, $siteId);
            $location = WarehouseType::from((string) $warehouse->type)->location();
            if (DB::table('stock_counts')->where('warehouse_id', $warehouseId)->where('status', 'open')->exists()) {
                throw new BusinessRuleViolation('Un inventaire de cet emplacement attend déjà sa validation.');
            }

            $id = Id::generate();
            $now = now('UTC');
            DB::table('stock_counts')->insert([
                'id' => $id, 'site_id' => $siteId, 'warehouse_id' => $warehouseId, 'status' => 'open', 'started_at' => $now,
                'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
            ]);

            $levels = DB::table('stock_levels')->where('warehouse_id', $warehouseId)->pluck('quantity', 'product_id');
            foreach ($counted as $productId => $quantity) {
                $info = $this->products->stockInfo($productId);
                if ($info === null || ! $info->isActive) {
                    throw new BusinessRuleViolation('Produit introuvable ou inactif.');
                }
                $value = Quantity::of(str_replace(',', '.', $quantity), 'stock');
                if ($value->isNegative()) {
                    throw new BusinessRuleViolation("Une quantité comptée n’est jamais négative ({$info->name}).");
                }
                if ($info->type === 'finished' && preg_match('/[.,]\d*[1-9]/', $quantity) === 1) {
                    throw new BusinessRuleViolation("{$info->name} se compte en pièces entières.");
                }
                if ($location !== null && $value->isPositive()) {
                    $info->ensureAllowedIn($location);
                }
                DB::table('stock_count_lines')->insert([
                    'id' => Id::generate(), 'site_id' => $siteId, 'stock_count_id' => $id, 'product_id' => $productId,
                    'expected_quantity' => (string) ($levels[$productId] ?? '0'), 'counted_quantity' => $value->toDecimal(),
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
                ]);
            }

            $this->outbox->record('inventory.count.submitted', 'stock_counts', $id, 1, ['warehouse_id' => $warehouseId, 'lines' => count($counted)], $siteId);

            return $id;
        });
    }
}
