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
use App\Modules\Shared\Domain\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Production sur les deux sites de production de la démonstration. SITE-01, trois jours, joués par les Actions avec les comptes de
 * démonstration, à leur date :
 * - J-3 : pétrissée normale, cuisson sans dépassement ;
 * - J-2 : pétrissée sous 400 EPS par sac (alerte) ;
 * - J-1 : cuisson au-dessus de 2 % de rebuts (alerte), yaourts avec lot et DLC ;
 * - aujourd'hui : un lot au four, un bon de sortie à confirmer.
 * SITE-02, aujourd'hui : un lot au four et une fournée de croissants.
 * Les emplacements reçoivent d'abord ce qui sera sorti : leurs stocks de départ
 * restent ceux de la maquette. Idempotent : rien n'est créé s'il existe un lot.
 */
final class ProductionDemoSeeder extends Seeder
{
    /** Photo factice des rebuts. */
    public const PHOTO = 'production/demo-rebut.png';

    /** Matières d'une pétrissée de 2 sacs : farine, levure, sel, glace. */
    private const DOUGH = ['MP-0001' => '100', 'MP-0002' => '1', 'MP-0003' => '2', 'MP-0008' => '20'];

    private const YOGURT = ['MP-0004' => '2', 'MP-0005' => '3', 'MP-0009' => '0.1', 'MP-0010' => '200'];

    /** Une fournée de croissants (REC-0002). */
    private const CROISSANTS = ['MP-0001' => '10', 'MP-0002' => '0.3', 'MP-0003' => '0.2', 'MP-0004' => '1', 'MP-0005' => '0.5', 'MP-0006' => '30', 'MP-0007' => '5'];

    /** Réserves des emplacements pour les matières que la maquette n'y place pas. */
    private const ICE_RESERVE = ['MP-0008' => '100'];

    private const YOGURT_RESERVE = ['MP-0009' => '2', 'MP-0010' => '1000'];

    private const STORE = 'SITE-01/bakery_pastry';

    private const OVEN = 'SITE-01/workshop_bakery';

    /** @var array<string, string> */
    private array $skus = [];

    /** @var array<string, string> « SITE-01/bakery_pastry » => lieu de stock */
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
        $storekeeper = $this->accounts->idByEmail('magasinier.central@paindore.demo');
        $baker = $this->accounts->idByEmail('boulanger@paindore.demo');
        $pastry = $this->accounts->idByEmail('patissiere@paindore.demo');
        $manager2 = $this->accounts->idByEmail('gerant@paindore.demo');
        $baker2 = $this->accounts->idByEmail('boulanger.site2@paindore.demo');
        $pastry2 = $this->accounts->idByEmail('patissiere.site2@paindore.demo');
        if ($director === null || $storekeeper === null || $baker === null || $pastry === null || $manager2 === null || $baker2 === null || $pastry2 === null || DB::table('production_batches')->exists()) {
            return;
        }
        foreach ([...$this->products->rawMaterials(), ...$this->products->finishedProducts()] as $p) {
            $this->skus[$p->sku] = $p->id;
        }
        foreach (['SITE-01', 'SITE-02'] as $code) {
            foreach (DB::table('warehouses')->where('site_id', $this->sites->findByCode($code)['id'] ?? null)->where('is_active', true)->get(['id', 'type']) as $w) {
                $this->warehouses["{$code}/{$w->type}"] = (string) $w->id;
            }
        }
        Storage::put(self::PHOTO, (string) file_get_contents(__DIR__.'/demo-rebut.png'));

        $now = CarbonImmutable::now('UTC');
        $at = fn (int $daysAgo, int $hour) => Date::setTestNow($now->subDays($daysAgo)->setTime($hour, 0));
        $frozen = Date::hasTestNow() ? Date::getTestNow() : null;
        try {
            DB::transaction(function () use ($director, $storekeeper, $baker, $pastry, $manager2, $baker2, $pastry2, $at, $now) {
                $at(3, 5);
                $this->supply($director, self::STORE, [self::ICE_RESERVE, self::DOUGH, self::DOUGH, self::DOUGH, self::DOUGH]);
                $this->supply($director, 'SITE-01/dairy', [self::YOGURT_RESERVE, self::YOGURT]);

                // 165 kg de pâte, soit 565 EPS par sac ; 12 rebuts sur 1 250 = 0,96 %.
                $at(3, 6);
                $this->issued($storekeeper, $baker, self::STORE, self::OVEN, self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 800, 'PF-0002' => 450]);
                $at(3, 8);
                $this->baking($baker, $batch, [[791, [[9, ScrapReason::Burnt]]], [447, [[3, ScrapReason::Dropped]]]]);

                // 700 × 150 g = 105 kg, soit 360 EPS par sac : sous le seuil de 400.
                $at(2, 6);
                $this->issued($storekeeper, $baker, self::STORE, self::OVEN, self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 700], 'Pâte trop ferme, une partie mise de côté.');
                $at(2, 8);
                $this->baking($baker, $batch, [[695, [[5, ScrapReason::Deformed]]]]);

                // 40 rebuts sur 1 000 = 4 % : au-dessus du seuil de 2 %.
                $at(1, 6);
                $this->issued($storekeeper, $baker, self::STORE, self::OVEN, self::DOUGH);
                $batch = $this->kneading($baker, ['PF-0001' => 1000]);
                $at(1, 8);
                $this->baking($baker, $batch, [[960, [[32, ScrapReason::Burnt], [8, ScrapReason::Deformed]]]]);
                $this->issued($storekeeper, $pastry, 'SITE-01/dairy', 'SITE-01/workshop_dairy', self::YOGURT);
                $at(1, 10);
                $this->produce->handle($pastry, $this->warehouses['SITE-01/workshop_dairy'], $this->materials(self::YOGURT), [$this->skus['PF-0011'] => 200]);

                Date::setTestNow($now);
                $this->issued($storekeeper, $baker, self::STORE, self::OVEN, self::DOUGH);
                $this->oven->handle($baker, $this->kneading($baker, ['PF-0001' => 600, 'PF-0004' => 500]));
                $this->issue->handle($storekeeper, $this->warehouses[self::STORE], $this->warehouses[self::OVEN], $this->lines(self::DOUGH));

                // SITE-02 : le gérant sert les ateliers, il n'y a pas de magasinier.
                $this->supply($director, 'SITE-02/bakery_pastry', [self::DOUGH, self::CROISSANTS]);
                $this->issued($manager2, $baker2, 'SITE-02/bakery_pastry', 'SITE-02/workshop_bakery', self::DOUGH);
                $this->oven->handle($baker2, $this->kneading($baker2, ['PF-0001' => 800, 'PF-0002' => 450], workshop: 'SITE-02/workshop_bakery'));
                $this->issued($manager2, $pastry2, 'SITE-02/bakery_pastry', 'SITE-02/workshop_pastry', self::CROISSANTS);
                $this->produce->handle($pastry2, $this->warehouses['SITE-02/workshop_pastry'], $this->materials(self::CROISSANTS), [$this->skus['PF-0005'] => 150]);
            });
        } finally {
            Date::setTestNow($frozen);
        }
    }

    /** @param list<array<string, string>> $needs matières à faire entrer, additionnées */
    private function supply(string $director, string $store, array $needs): void
    {
        $supply = [];
        foreach ($needs as $quantities) {
            foreach ($quantities as $sku => $quantity) {
                $supply[$sku] = Decimal::round(Decimal::add($supply[$sku] ?? '0', $quantity), 3);
            }
        }
        $this->movements->handle($director, array_map(fn (string $sku, string $quantity) => new MovementLine(
            $this->warehouses[$store], $this->skus[$sku], MovementType::In, $quantity, 'Approvisionnement (démonstration)',
        ), array_keys($supply), array_values($supply)));
    }

    /** @param array<string, string> $quantities */
    private function issued(string $storekeeper, string $operator, string $store, string $workshop, array $quantities): void
    {
        $issue = $this->issue->handle($storekeeper, $this->warehouses[$store], $this->warehouses[$workshop], $this->lines($quantities));
        $this->decide->confirm($operator, $issue['id']);
    }

    /** @param array<string, int> $shaped */
    private function kneading(string $baker, array $shaped, ?string $comment = null, string $workshop = self::OVEN): string
    {
        $pieces = [];
        foreach ($shaped as $sku => $count) {
            $pieces[$this->skus[$sku]] = $count;
        }

        return $this->knead->handle($baker, $this->warehouses[$workshop], $this->materials(self::DOUGH), $pieces, $comment)['id'];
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
