<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use App\Modules\Shared\Infrastructure\Site\BelongsToSite;

/**
 * Prix datés. site_id NULL = prix de l'enseigne, visible sur tous les sites.
 *
 * @property int $amount
 */
class ProductPrice extends BaseModel
{
    use BelongsToSite;

    protected $table = 'product_prices';

    protected array $uuidColumns = ['product_id', 'site_id', 'created_by'];

    public bool $includesSharedRows = true;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'amount' => 'integer', 'valid_from' => 'datetime', 'valid_to' => 'datetime'];
    }
}
