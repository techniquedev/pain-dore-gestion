<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;

/**
 * @property string $name
 * @property string $label
 */
class Permission extends BaseModel
{
    protected $table = 'permissions';

    protected array $uuidColumns = ['created_by'];
}
