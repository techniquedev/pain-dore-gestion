<?php

declare(strict_types=1);

namespace App\Modules\Production\Infrastructure;

use App\Modules\Production\Domain\BatchStatus;
use App\Modules\Production\Domain\DairyRequestStatus;
use App\Modules\Production\Domain\OrderStatus;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use Illuminate\Support\Facades\DB;

final class ProductionProductUsage implements ProductUsage
{
    private const TABLES = ['production_run_inputs', 'production_batch_lines', 'production_dispatch_lines', 'production_targets', 'production_order_lines', 'dairy_request_lines'];

    public function isUsed(string $productId): bool
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->where('product_id', $productId)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function pending(string $productId): array
    {
        $open = fn (string $lines, string $key, string $table, array $statuses) => DB::table("{$lines} as l")->join("{$table} as d", 'd.id', '=', "l.{$key}")
            ->where('l.product_id', $productId)->whereIn('d.status', $statuses)->exists();

        return array_keys(array_filter([
            'un lot en fabrication' => $open('production_batch_lines', 'batch_id', 'production_batches',
                [BatchStatus::Created->value, BatchStatus::Handed->value, BatchStatus::InOven->value, BatchStatus::Baked->value]),
            'une production à réceptionner' => $open('production_dispatch_lines', 'dispatch_id', 'production_dispatches', ['sent']),
            'une commande' => $open('production_order_lines', 'order_id', 'production_orders', [OrderStatus::Open->value]),
            'une demande de produits laitiers' => $open('dairy_request_lines', 'request_id', 'dairy_requests',
                [DairyRequestStatus::Requested->value, DairyRequestStatus::Approved->value]),
        ]));
    }

    public function forget(string $productId): void
    {
        // Aucun réglage par article dans ce module.
    }
}
