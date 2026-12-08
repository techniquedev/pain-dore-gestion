<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ExpiryAlerts;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DatabaseExpiryAlerts implements ExpiryAlerts
{
    /** Jours avant la date limite => type et gravité. */
    private const STEPS = [2 => ['expiry_j2', 'medium'], 1 => ['expiry_j1', 'high']];

    public function __construct(private readonly AlertBook $alerts, private readonly ProductLookup $products) {}

    public function open(CarbonImmutable $day): int
    {
        $opened = 0;
        foreach (self::STEPS as $days => [$type, $severity]) {
            $date = $day->addDays($days);
            // Un même numéro de lot peut exister dans plusieurs emplacements : le doublon se cherche par stock_lots.id.
            $lots = DB::table('stock_lots as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
                ->where('l.expires_on', $date->format('Y-m-d'))->where('l.quantity', '>', 0)
                ->whereNotExists(fn ($q) => $q->from('alerts as a')->whereColumn('a.subject_id', 'l.id')->where('a.type', $type))
                ->orderBy('w.code')->orderBy('l.lot_number')->get(['l.*', 'w.code', 'w.name']);
            $infos = $this->products->stockInfos(array_values($lots->map(fn (object $l) => (string) $l->product_id)->unique()->all()));
            foreach ($lots as $lot) {
                $info = $infos[(string) $lot->product_id] ?? null;
                if ($info === null) {
                    continue;
                }
                Transaction::run(fn () => $this->alerts->open(null, $type, $severity, (string) $lot->site_id, sprintf(
                    "%s : %s en stock, date limite le %s (J-%d).\n%s · %s",
                    $info->title(), $info->display((string) $lot->quantity), $date->format('d/m/Y'), $days, $lot->code, $lot->name,
                ), ['type' => 'stock_lot', 'id' => (string) $lot->id, 'number' => (string) $lot->lot_number]));
                $opened++;
            }
        }

        return $opened;
    }
}
