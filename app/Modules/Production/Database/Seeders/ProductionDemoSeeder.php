<?php

declare(strict_types=1);

namespace App\Modules\Production\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\DecideIssue;
use App\Modules\Inventory\Application\Actions\IssueMaterials;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Production\Application\Actions\RecordBaking;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Actions\RecordWorkshopProduction;
use App\Modules\Production\Application\Actions\SendToOven;
use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\Data\ScrapEntry;
use App\Modules\Production\Domain\ScrapReason;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Trois jours de production sur SITE-01, joués par les Actions avec les comptes de
 * démonstration, à leur date :
 * - J-3 : pétrissée normale, cuisson sans dépassement ;
 * - J-2 : pétrissée sous 400 EPS par sac (alerte) ;
 * - J-1 : cuisson au-dessus de 2 % de rebuts (alerte), yaourts avec lot et DLC ;
 * - aujourd'hui : un lot au four, un bon de sortie à confirmer.
 * Le magasin du site reçoit d'abord ce qui sera sorti : ses stocks de départ
 * restent ceux de la maquette. Idempotent : rien n'est créé s'il existe un lot.
 */
final class ProductionDemoSeeder extends Seeder
{
    /** Photo factice des rebuts. */
    public const PHOTO = 'production/demo-rebut.png';

    /** Matières d'une pétrissée de 2 sacs : farine, levure, sel, glace. */
    private const DOUGH = ['MP-0001' => '100', 'MP-0002' => '1', 'MP-0003' => '2', 'MP-0008' => '20'];

    private const YOGURT = ['MP-0004' => '2', 'MP-0005' => '3', 'MP-0009' => '0.1', 'MP-0010' => '200'];

    /** Réserve du magasin pour les matières que la maquette n'y place pas. */
    private const RESERVE = ['MP-0008' => '100', 'MP-0009' => '2', 'MP-0010' => '1000'];

    /** @var array<string, string> */
    private array $skus = [];

    /** @var array<string, string> */
    private array $warehouses = [];

    public function __construct(
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
        private readonly IssueMaterials $issue,
        private readonly DecideIssue $decide,
        private readonly RecordKneading $knead,
        private readonly SendToOven $oven,
        private readonly RecordBaking $bake,
        private readonly RecordWorkshopProduction $produce,
    ) {}

    public function run(): void
    {
        $director = $this->accounts->idByEmail('directeur@paindore.demo');
        $storekeeper = $this->accounts->idByEmail('magasinier.site1@paindore.demo');
        $baker = $this->accounts->idByEmail('boulanger@paindore.demo');
        $pastry = $this->accounts->idByEmail('patissiere@paindore.demo');
        $site = $this->sites->findByCode('SITE-01');
        if ($director === null || $storekeeper === null || $baker === null || $pastry === null || $site === null || DB::table('production_batches')->exists()) {
            return;
        }
        foreach ([...$this->products->rawMaterials(), ...$this->products->finishedProducts()] as $p) {
            $this->skus[$p->sku] = $p->id;
        }
        foreach (DB::table('warehouses')->where('site_id', $site['id'])->get(['id', 'code']) as $w) {
            $this->warehouses[(string) $w->code] = (string) $w->id;
        }
        Storage::put(self::PHOTO, (string) file_get_contents(__DIR__.'/demo-rebut.png'));

        $now = CarbonImmutable::now('UTC');
        $at = fn (int $daysAgo, int $hour) => Date::setTestNow($now->subDays($daysAgo)->setTime($hour, 0));
        $frozen = Date::hasTestNow() ? Date::getTestNow() : null;
        try {
            DB::transaction(function () use ($director, $storekeeper, $baker, $pastry, $at, $now) {
                $at(3, 5);
                $supply = self::RESERVE;
                foreach ([self::DOUGH, self::DOUGH, self::DOUGH, self::DOUGH, self::YOGURT] as $quantities) {
                    foreach ($quantities as $sku => $quantity) {
                        $supply[$sku] = bcadd($supply[$sku] ?? '0', $quantity, 3);
                    }
                }
                $this->movements->handle($director, array_map(fn (string $sku, string $quantity) => new MovementLine(
                    $this->warehouses['SITE-01-E02'], $this->skus[$sku], MovementType::In, $quantity, 'Approvisionnement du magasin (démonstration)',
                ), array_keys($supply), array_values($supply)));

                // 165 kg de pâte, soit 565 EPS par sac ; 12 rebuts sur 1 250 = 0,96 %.
                $at(3, 6);
                $this->issued($storekeeper, $baker, 'SITE-01-E04', self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 800, 'PF-0002' => 450]);
                $at(3, 8);
                $this->baking($baker, $batch, [[791, [[9, ScrapReason::Burnt]]], [447, [[3, ScrapReason::Dropped]]]]);

                // 700 × 150 g = 105 kg, soit 360 EPS par sac : sous le seuil de 400.
                $at(2, 6);
                $this->issued($storekeeper, $baker, 'SITE-01-E04', self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 700], 'Pâte trop ferme, une partie mise de côté.');
                $at(2, 8);
                $this->baking($baker, $batch, [[695, [[5, ScrapReason::Deformed]]]]);

                // 40 rebuts sur 1 000 = 4 % : au-dessus du seuil de 2 %.
                $at(1, 6);
                $this->issued($storekeeper, $baker, 'SITE-01-E04', self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 1000]);
                $at(1, 8);
                $this->baking($baker, $batch, [[960, [[32, ScrapReason::Burnt], [8, ScrapReason::Deformed]]]]);
                $this->issued($storekeeper, $pastry, 'SITE-01-E06', self::YOGURT);
                $at(1, 10);
                $this->produce->handle($pastry, $this->warehouses['SITE-01-E06'], $this->materials(self::YOGURT), [$this->skus['PF-0011'] => 200]);

                Date::setTestNow($now);
                $this->issued($storekeeper, $baker, 'SITE-01-E04', self::DOUGH);
                $this->oven->handle($baker, $this->kneading($baker, ['PF-0001' => 600, 'PF-0004' => 500]));
                $this->issue->handle($storekeeper, $this->warehouses['SITE-01-E02'], $this->warehouses['SITE-01-E04'], $this->lines(self::DOUGH));
            });
        } finally {
            Date::setTestNow($frozen);
        }
    }

    /** @param array<string, string> $quantities */
    private function issued(string $storekeeper, string $operator, string $workshop, array $quantities): void
    {
        $issue = $this->issue->handle($storekeeper, $this->warehouses['SITE-01-E02'], $this->warehouses[$workshop], $this->lines($quantities));
        $this->decide->confirm($operator, $issue['id']);
    }

    /** @param array<string, int> $shaped */
    private function kneading(string $baker, array $shaped, ?string $comment = null): string
    {
        $pieces = [];
        foreach ($shaped as $sku => $count) {
            $pieces[$this->skus[$sku]] = $count;
        }

        return $this->knead->handle($baker, $this->warehouses['SITE-01-E04'], $this->materials(self::DOUGH), $pieces, $comment)['id'];
    }

    /** @param list<array{0: int, 1: list<array{0: int, 1: ScrapReason}>}> $results conformes et rebuts, dans l'ordre des formats */
    private function baking(string $baker, string $batchId, array $results): void
    {
        $this->oven->handle($baker, $batchId);
        $entries = [];
        foreach (DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->pluck('id') as $i => $lineId) {
            $entries[(string) $lineId] = new BakingEntry($results[$i][0], array_map(fn (array $s) => new ScrapEntry($s[0], $s[1], self::PHOTO), $results[$i][1]));
        }
        $this->bake->handle($baker, $batchId, $entries);
    }

    /**
     * @param  array<string, string>  $quantities
     * @return list<DeliveryLine>
     */
    private function lines(array $quantities): array
    {
        return array_map(fn (string $sku, string $q) => new DeliveryLine($this->skus[$sku], $q), array_keys($quantities), array_values($quantities));
    }

    /**
     * @param  array<string, string>  $quantities
     * @return list<MaterialInput>
     */
    private function materials(array $quantities): array
    {
        return array_map(fn (string $sku, string $q) => new MaterialInput($this->skus[$sku], $q), array_keys($quantities), array_values($quantities));
    }
}
