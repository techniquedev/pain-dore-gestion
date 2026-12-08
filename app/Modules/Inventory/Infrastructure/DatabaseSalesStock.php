<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\SalesStock;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;

final class DatabaseSalesStock implements SalesStock
{
    public function __construct(private readonly RecordStockMovement $movements, private readonly StockLots $lots) {}

    public function locations(array $siteIds): array
    {
        return array_values(DB::table('warehouses')->whereIn('site_id', $siteIds)->where('type', WarehouseType::SalesStock->value)
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'code', 'name', 'site_id'])
            ->map(fn (object $w) => ['id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id])->all());
    }

    public function sellable(string $warehouseId): array
    {
        $lots = $this->lots->available([$warehouseId])[$warehouseId] ?? [];
        $result = [];
        foreach (DB::table('stock_levels')->where('warehouse_id', $warehouseId)->where('quantity', '>', 0)->get(['product_id', 'quantity']) as $level) {
            $quantity = Quantity::of((string) $level->quantity, 'stock');
            foreach ($lots[(string) $level->product_id] ?? [] as $lot) {
                if ($lot['expired']) {
                    $quantity = $quantity->subtract(Quantity::of($lot['quantity'], 'stock'));
                }
            }
            if ($quantity->isPositive()) {
                $result[(string) $level->product_id] = Decimal::trim($quantity->toDecimal());
            }
        }

        return $result;
    }

    public function sell(string $actorId, string $permission, string $warehouseId, array $quantities, string $reason, array $reference): void
    {
        $lines = [];
        foreach ($quantities as $productId => $quantity) {
            $lines[] = new MovementLine($warehouseId, (string) $productId, MovementType::Out, (string) $quantity, $reason, neverNegative: true);
        }
        $this->movements->handle($actorId, $lines, $reference, null, $permission);
    }

    public function restore(string $actorId, string $permission, string $reason, array $reference): void
    {
        $lines = [];
        foreach (DB::table('stock_movements')->where('reference_type', $reference['type'])->where('reference_id', $reference['id'])
            ->where('type', MovementType::Out->value)->get(['warehouse_id', 'product_id', 'quantity', 'lots']) as $m) {
            $lines[] = new MovementLine(
                (string) $m->warehouse_id, (string) $m->product_id, MovementType::In, ltrim((string) $m->quantity, '-'), $reason,
                lots: $m->lots === null ? [] : json_decode((string) $m->lots, true, 512, JSON_THROW_ON_ERROR),
            );
        }
        if ($lines === []) {
            throw new BusinessRuleViolation('Aucun mouvement de stock à annuler.');
        }
        $this->movements->handle($actorId, $lines, $reference, null, $permission);
    }
}
