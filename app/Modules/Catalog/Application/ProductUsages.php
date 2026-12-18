<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Shared\Application\Contracts\ProductUsage;
use Illuminate\Support\Facades\DB;

/** Utilisation d'un article dans toute l'application : les recettes du catalogue et les autres modules. */
final class ProductUsages
{
    /** @param iterable<ProductUsage> $modules */
    public function __construct(private readonly iterable $modules) {}

    public function isUsed(string $productId): bool
    {
        if (DB::table('recipe_lines')->where('ingredient_id', $productId)->exists()
            || DB::table('recipes')->where('product_id', $productId)->exists()
            || DB::table('products')->where('id', $productId)->whereNotNull('recipe_code')->exists()) {
            return true;
        }
        foreach ($this->modules as $module) {
            if ($module->isUsed($productId)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function pending(string $productId): array
    {
        $pending = [];
        foreach ($this->modules as $module) {
            $pending = [...$pending, ...$module->pending($productId)];
        }

        return $pending;
    }

    /** Prix, coûts et réglages d'un article jamais utilisé. */
    public function forget(string $productId): void
    {
        foreach ($this->modules as $module) {
            $module->forget($productId);
        }
        DB::table('product_prices')->where('product_id', $productId)->delete();
        DB::table('product_costs')->where('product_id', $productId)->delete();
    }
}
