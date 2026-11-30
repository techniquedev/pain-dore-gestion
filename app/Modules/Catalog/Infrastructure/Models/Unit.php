<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $code
 * @property string $base_code
 * @property string $factor_to_base
 */
class Unit extends BaseModel
{
    use SoftDeletes;

    protected $table = 'units';

    protected array $uuidColumns = ['created_by'];
}
