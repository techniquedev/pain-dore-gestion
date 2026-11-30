<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use App\Modules\Shared\Infrastructure\Site\BelongsToSite;

/** Journal en ajout seul : lecture via Eloquent, écriture uniquement par RecordStockMovement. */
class StockMovement extends BaseModel
{
    use BelongsToSite;

    protected $table = 'stock_movements';

    protected array $uuidColumns = ['site_id', 'warehouse_id', 'product_id', 'reference_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'quantity' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'occurred_at' => 'datetime',
        ];
    }
}
