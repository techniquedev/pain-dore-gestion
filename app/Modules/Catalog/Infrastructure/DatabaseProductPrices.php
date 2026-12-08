<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Catalog\Domain\PriceType;
use App\Modules\Shared\Application\Contracts\ProductPrices;
use Illuminate\Support\Facades\DB;

final class DatabaseProductPrices implements ProductPrices
{
    public function retail(): array
    {
        $prices = [];
        foreach (DB::table('product_prices')->whereNull('site_id')->whereNull('valid_to')->where('price_type', PriceType::Retail->value)
            ->get(['product_id', 'amount']) as $row) {
            $prices[(string) $row->product_id] = (int) $row->amount;
        }

        return $prices;
    }
}
