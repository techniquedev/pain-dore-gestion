<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use App\Modules\Shared\Infrastructure\Site\BelongsToSite;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends BaseModel
{
    use BelongsToSite;
    use SoftDeletes;

    protected $table = 'warehouses';
}
