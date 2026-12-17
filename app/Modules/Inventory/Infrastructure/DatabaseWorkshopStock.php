<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure;

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Locations;
use App\Modules\Inventory\Domain\IssueStatus;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Domain\WarehouseType;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Contracts\StockMove;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\StockLocation;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class DatabaseWorkshopStock implements WorkshopStock
{
    public function __construct(private readonly RecordStockMovement $movements, private readonly Locations $locations) {}

    public function workshops(array $siteIds, array $lines): array
    {
        $types = array_filter(WarehouseType::cases(), fn (WarehouseType $t) => in_array($t->line(), $lines, true));

        return array_values(DB::table('warehouses')->whereIn('site_id', $siteIds)->whereIn('type', array_column($types, 'value'))
            ->where('is_active', true)->whereNull('deleted_at')->orderBy('code')->get(['id', 'code', 'name', 'site_id', 'type'])
            ->map(fn (object $w) => [
                'id' => (string) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name, 'site_id' => (string) $w->site_id, 'line' => (string) WarehouseType::from((string) $w->type)->line(),
            ])->all());
    }

    public function arrival(string $siteId, ProductStockInfo $product): string
    {
        return $this->locations->arrival($siteId, $product);
    }

    public function siteLevels(string $siteId): array
    {
        $levels = [];
        foreach (DB::table('stock_levels as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')->where('w.site_id', $siteId)
            ->whereIn('w.type', StockLocation::values())->groupBy('l.product_id')->havingRaw('SUM(l.quantity) > 0')
            ->selectRaw('l.product_id, SUM(l.quantity) AS quantity')->get() as $l) {
            $levels[(string) $l->product_id] = Decimal::trim((string) $l->quantity);
        }

        return $levels;
    }

    public function levels(string $warehouseId): array
    {
        $levels = [];
        foreach (DB::table('stock_levels')->where('warehouse_id', $warehouseId)->where('quantity', '>', 0)->get(['product_id', 'quantity']) as $l) {
            $levels[(string) $l->product_id] = Decimal::trim((string) $l->quantity);
        }

        return $levels;
    }

    public function move(string $actorId, string $permission, array $moves, array $reference): void
    {
        $this->movements->handle($actorId, array_map(fn (StockMove $m) => new MovementLine(
            $m->warehouseId, $m->productId, $m->incoming ? MovementType::In : MovementType::Out, $m->quantity, $m->reason,
            lots: $m->lotNumber === null || $m->expiresOn === null ? [] : [['lot_number' => $m->lotNumber, 'expires_on' => $m->expiresOn, 'quantity' => $m->quantity]],
        ), $moves), $reference, null, $permission);
    }

    public function confirmedIssues(array $workshopIds): array
    {
        return array_values(DB::table('workshop_issues')->whereIn('workshop_id', $workshopIds)
            ->where('status', IssueStatus::Confirmed->value)->where('decided_at', '>=', now('UTC')->subDays(60))->orderByDesc('decided_at')->orderByDesc('number')
            ->get(['id', 'number', 'workshop_id', 'days'])->map(fn (object $issue) => [
                'id' => (string) $issue->id, 'number' => (string) $issue->number, 'workshop_id' => (string) $issue->workshop_id, 'days' => (int) $issue->days,
            ])->all());
    }

    public function issueQuantities(string $issueId): array
    {
        return DB::table('workshop_issue_lines')->where('issue_id', $issueId)->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) AS quantity')->pluck('quantity', 'product_id')
            ->map(fn (mixed $quantity) => Decimal::trim((string) $quantity))->all();
    }

    public function lockConfirmedIssue(string $issueId): ?string
    {
        return DB::table('workshop_issues')->where('id', $issueId)->where('status', IssueStatus::Confirmed->value)
            ->lockForUpdate()->value('workshop_id');
    }

    public function issuePeriods(string $workshopId, DateTimeInterface $until): array
    {
        $until = CarbonImmutable::instance($until)->utc();
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');

        return array_values(DB::table('workshop_issues')->where('workshop_id', $workshopId)->where('status', IssueStatus::Confirmed->value)
            ->where('decided_at', '<', $until->format('Y-m-d H:i:s.u'))->where('decided_at', '>=', $until->subDays(62)->format('Y-m-d H:i:s.u'))
            ->orderBy('decided_at')->get(['decided_at', 'days'])->map(function (object $i) use ($tz) {
                $from = CarbonImmutable::parse((string) $i->decided_at, 'UTC')->setTimezone($tz);

                return ['from' => $from->format('Y-m-d'), 'to' => $from->addDays((int) $i->days - 1)->format('Y-m-d')];
            })->all());
    }

    public function issued(string $workshopId, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $utc = fn (DateTimeInterface $d) => CarbonImmutable::instance($d)->utc()->format('Y-m-d H:i:s.u');
        $rows = DB::table('workshop_issue_lines as l')->join('workshop_issues as i', 'i.id', '=', 'l.issue_id')
            ->where('i.workshop_id', $workshopId)->where('i.status', IssueStatus::Confirmed->value)
            ->where('i.decided_at', '>=', $utc($from))->where('i.decided_at', '<', $utc($to))
            ->groupBy('l.product_id')->selectRaw('l.product_id, SUM(l.quantity) AS quantity')->get();
        $issued = [];
        foreach ($rows as $row) {
            $issued[(string) $row->product_id] = (string) $row->quantity;
        }

        return $issued;
    }
}
