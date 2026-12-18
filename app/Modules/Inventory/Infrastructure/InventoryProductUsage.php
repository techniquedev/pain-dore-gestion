<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Domain\DeliveryStatus;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\RequestStatus;
use App\Modules\Shared\Application\Contracts\ProductUsage;
use Illuminate\Support\Facades\DB;

final class InventoryProductUsage implements ProductUsage
{
    private const TABLES = ['stock_movements', 'stock_lots', 'stock_count_lines', 'stock_transfer_lines', 'material_request_lines', 'workshop_issue_lines'];

    public function isUsed(string $productId): bool
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->where('product_id', $productId)->exists()) {
                return true;
            }
        }

        return $this->stocked($productId);
    }

    public function pending(string $productId): array
    {
        $open = fn (string $lines, string $key, string $table, array $statuses) => DB::table("{$lines} as l")->join("{$table} as d", 'd.id', '=', "l.{$key}")
            ->where('l.product_id', $productId)->whereIn('d.status', $statuses);

        return array_keys(array_filter([
            'du stock' => $this->stocked($productId),
            'un bon de livraison' => $open('stock_transfer_lines', 'transfer_id', 'stock_transfers',
                [DeliveryStatus::ToPrepare->value, DeliveryStatus::ChangeRequested->value, DeliveryStatus::Sent->value])->where('l.requested_quantity', '>', 0)->exists(),
            'une demande de matières' => $open('material_request_lines', 'request_id', 'material_requests', [RequestStatus::Requested->value])->exists(),
            'un bon de sortie vers un atelier' => $open('workshop_issue_lines', 'issue_id', 'workshop_issues', [IssueStatus::Issued->value])->exists(),
        ]));
    }

    public function forget(string $productId): void
    {
        DB::table('stock_minimums')->where('product_id', $productId)->delete();
        // Niveaux créés à zéro avant un mouvement qui n'a pas abouti.
        DB::table('stock_levels')->where('product_id', $productId)->where('quantity', 0)->delete();
    }

    private function stocked(string $productId): bool
    {
        return DB::table('stock_levels')->where('product_id', $productId)->where('quantity', '<>', 0)->exists();
    }
}
