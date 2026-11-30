<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

final class DatabaseProductLookup implements ProductLookup
{
    public function stockInfo(string $productId): ?ProductStockInfo
    {
        $row = DB::table('products as p')
            ->join('units as u', 'u.id', '=', 'p.stock_unit_id')
            ->where('p.id', Id::toBytes($productId))
            ->whereNull('p.deleted_at')
            ->first(['p.name', 'p.type', 'p.is_active', 'p.allow_negative_stock', 'p.alert_threshold', 'u.code as unit_code']);

        if ($row === null) {
            return null;
        }

        return new ProductStockInfo(
            id: $productId,
            name: (string) $row->name,
            type: (string) $row->type,
            isActive: (bool) $row->is_active,
            allowNegativeStock: (bool) $row->allow_negative_stock,
            alertThreshold: (string) $row->alert_threshold,
            stockUnitCode: (string) $row->unit_code,
        );
    }
}
