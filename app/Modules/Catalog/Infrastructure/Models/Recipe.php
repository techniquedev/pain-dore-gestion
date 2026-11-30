<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Recipe extends BaseModel
{
    use SoftDeletes;

    protected $table = 'recipes';

    protected array $uuidColumns = ['product_id', 'yield_unit_id', 'created_by'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return HasMany<RecipeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RecipeLine::class, 'recipe_id')->orderBy('position');
    }
}
