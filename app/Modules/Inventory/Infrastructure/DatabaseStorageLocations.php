<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Application\Actions\ArrangeSite;
use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use Illuminate\Support\Facades\DB;

final class DatabaseStorageLocations implements StorageLocations
{
    public function __construct(private readonly ArrangeSite $arrange) {}

    public function bySite(array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $rows = DB::table('warehouses')
            ->whereIn('site_id', $siteIds)
            ->where('type', '<>', WarehouseType::Retired->value)
            ->whereNull('deleted_at')
            ->orderBy('code')
            ->get(['id', 'site_id', 'code', 'name', 'type', 'is_active']);

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->site_id][] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'type_label' => WarehouseType::from((string) $row->type)->label(),
                'is_active' => (bool) $row->is_active,
            ];
        }

        return $result;
    }

    public function arrange(?string $actorId, string $siteId, string $siteCode, bool $main, bool $stocked, array $lines): void
    {
        $this->arrange->handle($actorId, $siteId, $siteCode, $main, $stocked, $lines);
    }

    public function inUse(string $productId, array $locations): array
    {
        $stocked = DB::table('stock_levels as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->where('l.product_id', $productId)->where('l.quantity', '<>', 0)->whereIn('w.type', $locations)->pluck('w.type');
        $awaited = DB::table('stock_transfer_lines as l')->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')
            ->join('warehouses as w', 'w.id', '=', 'l.to_warehouse_id')
            ->where('l.product_id', $productId)->where('l.requested_quantity', '>', 0)->whereIn('w.type', $locations)
            ->whereIn('t.status', [DeliveryStatus::ToPrepare->value, DeliveryStatus::ChangeRequested->value, DeliveryStatus::Sent->value])
            ->pluck('w.type');

        return array_values($stocked->merge($awaited)->map(fn ($type) => (string) $type)->unique()->all());
    }
}
