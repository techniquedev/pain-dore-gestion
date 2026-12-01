<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $code
 * @property string $name
 * @property string $type
 * @property bool $is_active
 */
class Site extends BaseModel
{
    use SoftDeletes;

    protected $table = 'sites';

    protected array $uuidColumns = ['created_by'];

    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'is_active' => 'boolean'];
    }
}
