<?php

declare(strict_types=1);

namespace App\Modules\Sales\Infrastructure;

use App\Modules\Shared\Application\Contracts\ProductUsage;
use Illuminate\Support\Facades\DB;

final class SalesProductUsage implements ProductUsage
{
    public function isUsed(string $productId): bool
    {
        return DB::table('sale_lines')->where('product_id', $productId)->exists();
    }

    public function pending(string $productId): array
    {
        return [];   // un ticket est complet dès la vente
    }

    public function forget(string $productId): void
    {
        // Aucun réglage par article dans ce module.
    }
}
