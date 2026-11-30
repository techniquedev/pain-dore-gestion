<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use App\Modules\Shared\Infrastructure\Site\BelongsToSite;

/** Lecture seule côté Eloquent : seule RecordStockMovement écrit cette table. */
class StockLevel extends BaseModel
{
    use BelongsToSite;

    protected $table = 'stock_levels';

    protected array $uuidColumns = ['site_id', 'warehouse_id', 'product_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'quantity' => 'decimal:3', 'allow_negative' => 'boolean'];
    }
}
