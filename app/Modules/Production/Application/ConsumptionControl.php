<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Identity\Application\Sites;
use App\Modules\Production\Domain\Gap;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * US-20 critère 3 : par atelier, matières reçues sur bons de sortie contre matières déclarées consommées.
 * Un bon peut couvrir plusieurs jours : le contrôle attend le dernier jour couvert (bons qui se chevauchent
 * comptés ensemble) et ne signale que ce qui n'a pas été déclaré. Consommer un reste d'un bon précédent n'est
 * pas un écart. Une alerte par atelier et par jour, au plus.
 * Le consommé sans sortie (au-delà du stock de l'atelier) est déjà signalé à la saisie :
 * il est retiré du consommé comparé, et rappelé dans la phrase de l'écart.
 */
final class ConsumptionControl
{
    public function __construct(
        private readonly Sites $sites,
        private readonly WorkshopStock $stock,
        private readonly ProductLookup $products,
        private readonly Thresholds $thresholds,
        private readonly AlertBook $alerts,
    ) {}

    /** @return int nombre d'alertes ouvertes */
    public function run(CarbonImmutable $day): int
    {
        $from = $day->startOfDay();
        $to = $from->addDay();
        $siteIds = array_column(array_filter($this->sites->all(), fn (array $s) => $s['is_active']), 'id');
        $opened = 0;

        foreach ($this->stock->workshops(array_values($siteIds), ['bakery', 'pastry', 'dairy']) as $workshop) {
            $start = $this->start($workshop['id'], $from, $to);
            if ($start === null) {
                continue;
            }
            $subject = "{$workshop['code']} {$from->format('Y-m-d')}";
            $gaps = $this->gaps($workshop['id'], $start, $to, $this->thresholds->for($workshop['site_id'])['max_consumption_gap_percent']);
            if ($gaps === [] || $this->alerts->exists('consumption_gap', $subject)) {
                continue;
            }
            Transaction::run(fn () => $this->alerts->open(null, 'consumption_gap', 'medium', $workshop['site_id'],
                $workshop['name'].($start->equalTo($from) ? ", journée du {$from->format('d/m/Y')}" : ", du {$start->format('d/m/Y')} au {$from->format('d/m/Y')}")."\n".implode("\n", $gaps),
                ['type' => 'workshop_day', 'id' => $workshop['id'], 'number' => $subject]));
            $opened++;
        }

        return $opened;
    }

    /** Premier jour de la période de bons qui s'achève ce jour ; null si aucune ne s'achève. */
    private function start(string $workshopId, CarbonImmutable $day, CarbonImmutable $until): ?CarbonImmutable
    {
        $chain = null;
        foreach ($this->stock->issuePeriods($workshopId, $until) as $period) {
            $chain = $chain === null || $period['from'] > $chain['to'] ? $period : ['from' => $chain['from'], 'to' => max($chain['to'], $period['to'])];
        }

        return $chain === null || $chain['to'] !== $day->format('Y-m-d') ? null : CarbonImmutable::parse($chain['from'], $day->getTimezone())->startOfDay();
    }

    /** @return list<string> une phrase par matière en écart */
    private function gaps(string $workshopId, CarbonImmutable $from, CarbonImmutable $to, string $tolerance): array
    {
        $issued = $this->stock->issued($workshopId, $from, $to);
        $consumed = [];
        $unissued = [];
        $rows = DB::table('production_run_inputs as i')->join('production_runs as r', 'r.id', '=', 'i.run_id')->where('r.workshop_id', $workshopId)
            ->where('r.produced_at', '>=', $from->utc()->format('Y-m-d H:i:s.u'))->where('r.produced_at', '<', $to->utc()->format('Y-m-d H:i:s.u'))
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity - i.unissued_quantity) AS quantity, SUM(i.unissued_quantity) AS unissued')->get();
        foreach ($rows as $row) {
            $consumed[(string) $row->product_id] = (string) $row->quantity;
            $unissued[(string) $row->product_id] = (string) $row->unissued;
        }

        $gaps = [];
        foreach ($this->products->stockInfos(array_keys($issued + $consumed)) as $id => $info) {
            $out = $issued[$id] ?? '0';
            $used = $consumed[$id] ?? '0';
            if (Decimal::compare($out, $used) > 0 && Gap::exceeds($out, $used, $tolerance)) {
                $extra = $unissued[$id] ?? '0';
                $gaps[] = sprintf('%s : sorti %s, consommé %s, écart %s', $info->name, $info->display($out), $info->display($used), $info->display(Decimal::sub($out, $used)))
                    .(Decimal::compare($extra, '0') > 0 ? sprintf(' (plus %s consommé sans sortie)', $info->display($extra)) : '');
            }
        }

        return $gaps;
    }
}
