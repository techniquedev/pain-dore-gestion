<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeLine extends BaseModel
{
    protected $table = 'recipe_lines';

    protected array $uuidColumns = ['recipe_id', 'ingredient_id', 'unit_id', 'created_by'];

    /** @return BelongsTo<Product, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'ingredient_id');
    }
}
