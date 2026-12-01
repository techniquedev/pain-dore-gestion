<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

final class DatabaseStorageLocations implements StorageLocations
{
    public function bySite(array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $rows = DB::table('warehouses')
            ->whereIn('site_id', array_map(fn (string $id) => Id::toBytes($id), $siteIds))
            ->whereNull('deleted_at')
            ->orderBy('code')
            ->get(['id', 'site_id', 'code', 'name', 'type', 'is_active']);

        $result = [];
        foreach ($rows as $row) {
            $type = WarehouseType::tryFrom((string) $row->type);
            $result[(string) Id::fromBytes($row->site_id)][] = [
                'id' => (string) Id::fromBytes($row->id),
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'type_label' => $type?->label() ?? (string) $row->type,
                'is_active' => (bool) $row->is_active,
            ];
        }

        return $result;
    }

    public function types(): array
    {
        return array_map(fn (WarehouseType $t) => ['value' => $t->value, 'label' => $t->label()], WarehouseType::cases());
    }
}
