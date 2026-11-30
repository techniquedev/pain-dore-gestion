<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use App\Modules\Shared\Infrastructure\Eloquent\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $sku
 * @property string $name
 * @property string $type finished|raw
 * @property string $stock_unit_id
 * @property bool $allow_negative_stock
 */
class Product extends BaseModel
{
    use SoftDeletes;

    protected $table = 'products';

    protected array $uuidColumns = ['category_id', 'stock_unit_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'allow_negative_stock' => 'boolean',
            'is_active' => 'boolean',
            'alert_threshold' => 'decimal:3',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return HasMany<ProductPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class, 'product_id');
    }

    /** @param Builder<Product> $query */
    public function scopeRaw(Builder $query): void
    {
        $query->where('type', 'raw');
    }

    /** @param Builder<Product> $query */
    public function scopeFinished(Builder $query): void
    {
        $query->where('type', 'finished');
    }
}
