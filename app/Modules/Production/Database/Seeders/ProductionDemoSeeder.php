<?php

declare(strict_types=1);

namespace App\Modules\Production\Database\Seeders;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Sites;
use App\Modules\Inventory\Application\Actions\DecideIssue;
use App\Modules\Inventory\Application\Actions\IssueMaterials;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Actions\RequestMaterials;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Production\Application\Actions\DispatchBatch;
use App\Modules\Production\Application\Actions\HandDough;
use App\Modules\Production\Application\Actions\ReceiveDispatch;
use App\Modules\Production\Application\Actions\RecordBaking;
use App\Modules\Production\Application\Actions\RecordKneading;
use App\Modules\Production\Application\Actions\RecordWorkshopProduction;
use App\Modules\Production\Application\Actions\RequestDairy;
use App\Modules\Production\Application\Actions\SaveOrder;
use App\Modules\Production\Application\Actions\SaveTargets;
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
 * Circuit de production des deux sites de production de la démonstration (décision du 17/12/2026), joué par les
 * Actions avec les comptes de démonstration, à leur date : demande du responsable de production du site, bon du
 * magasinier général, pâtons du boulanger, four et répartition de l'enfourneur, réception par les sites.
 * SITE-01, un bon de 3 jours pour la boulangerie :
 * - J-3 : pétrissée normale, pains répartis entre SITE-01 et SITE-02 ;
 * - J-2 : pétrissée sous 400 EPS par sac (alerte) ; SITE-03 compte 5 pains de moins (alerte) ;
 * - J-1 : 5 pâtons non retrouvés et plus de 2 % de rebuts (deux alertes) ; croissants, répartis en partie ;
 * - aujourd'hui : un lot au four, un bon à confirmer.
 * SITE-02, aujourd'hui : pâtons remis à l'enfourneur, croissants (un envoi reste à confirmer par SITE-01), une demande à préparer.
 * Hier, une sortie directe de la direction vers la pâtisserie de SITE-02, avec son motif : le cas exceptionnel.
 * Objectifs d'hier et d'aujourd'hui, deux commandes.
 * Produits laitiers : hier, deux demandes validées, 210 yaourts pour 200 demandés, livrés aux deux sites (SITE-02 en compte
 * 2 de moins : alerte), 10 restent à répartir ; aujourd'hui, une demande validée à produire, une demande à valider.
 * Le magasin général reçoit d'abord ce qui sera sorti : ses stocks de départ restent ceux de la maquette.
 * Idempotent : rien n'est créé s'il existe un lot.
 */
final class ProductionDemoSeeder extends Seeder
{
    /** Photo factice des rebuts. */
    public const PHOTO = 'production/demo-rebut.png';

    /** Matières d'une pétrissée de 2 sacs : farine, levure, sel, glace. */
    private const DOUGH = ['MP-0001' => '100', 'MP-0002' => '1', 'MP-0003' => '2', 'MP-0008' => '20'];

    /** Une fournée de croissants (REC-0002). */
    private const CROISSANTS = ['MP-0001' => '10', 'MP-0002' => '0.3', 'MP-0003' => '0.2', 'MP-0004' => '1', 'MP-0005' => '0.5', 'MP-0006' => '30', 'MP-0007' => '5'];

    /** Une cuve de yaourts (REC-0003) ; les matières restantes attendent dans l'atelier laitier. */
    private const YOGURT = ['MP-0004' => '1', 'MP-0005' => '1.5', 'MP-0009' => '0.05', 'MP-0010' => '100'];

    /** Sortie directe de la direction, sans demande. */
    private const DIRECT = ['MP-0001' => '10'];

    private const STORE = 'SITE-01/central_store';

    private const BAKERY = 'SITE-01/workshop_bakery';

    /** @var array<string, string> */
    private array $skus = [];

    /** @var array<string, string> « SITE-01/bakery_pastry » => lieu de stock */
    private array $warehouses = [];

    /** @var array<string, string> compte court => utilisateur */
    private array $users = [];

    public function __construct(
        private readonly Accounts $accounts,
        private readonly Sites $sites,
        private readonly ProductLookup $products,
        private readonly RecordStockMovement $movements,
        private readonly RequestMaterials $request,
        private readonly IssueMaterials $issue,
        private readonly DecideIssue $decide,
        private readonly RecordKneading $knead,
        private readonly HandDough $dough,
        private readonly RecordBaking $bake,
        private readonly RecordWorkshopProduction $produce,
        private readonly DispatchBatch $dispatch,
        private readonly ReceiveDispatch $receive,
        private readonly SaveTargets $targets,
        private readonly SaveOrder $orders,
        private readonly RequestDairy $dairy,
    ) {}

    public function run(): void
    {
        foreach (['directeur', 'responsable.production', 'responsable.production.site2', 'magasinier.central', 'boulanger', 'enfourneur', 'patissiere', 'boulanger.site2', 'enfourneur.site2',
            'patissiere.site2', 'laitier', 'gerant', 'gerant.site1', 'agent.site3', 'caissiere'] as $account) {
            $id = $this->accounts->idByEmail("{$account}@paindore.demo");
            if ($id === null) {
                return;
            }
            $this->users[$account] = $id;
        }
        if (DB::table('production_batches')->exists()) {
            return;
        }
        foreach ([...$this->products->rawMaterials(), ...$this->products->finishedProducts()] as $p) {
            $this->skus[$p->sku] = $p->id;
        }
        foreach (['SITE-01', 'SITE-02'] as $code) {
            foreach (DB::table('warehouses')->where('site_id', $this->site($code))->where('is_active', true)->get(['id', 'type']) as $w) {
                $this->warehouses["{$code}/{$w->type}"] = (string) $w->id;
            }
        }
        Storage::put(self::PHOTO, (string) file_get_contents(__DIR__.'/demo-rebut.png'));

        $now = CarbonImmutable::now('UTC');
        $at = fn (int $daysAgo, int $hour) => Date::setTestNow($now->subDays($daysAgo)->setTime($hour, 0));
        $frozen = Date::hasTestNow() ? Date::getTestNow() : null;
        try {
            DB::transaction(function () use ($at, $now) {
                $at(3, 5);
                // Les bons confirmés seulement : le bon en attente et la demande à préparer ne sortent encore rien.
                $this->supply([...array_fill(0, 5, self::DOUGH), ...array_fill(0, 2, self::CROISSANTS), ...array_fill(0, 7, self::YOGURT), self::DIRECT]);

                // Un seul bon pour trois jours : le reste attend dans l'atelier.
                $this->issued('boulanger', self::BAKERY, self::DOUGH, 3);
                // 165 kg de pâte, soit 565 EPS par sac ; 12 rebuts sur 1 250 = 0,96 %.
                $at(3, 6);
                $batch = $this->kneading('boulanger', ['PF-0001' => 800, 'PF-0002' => 450]);
                $at(3, 8);
                $this->baking('enfourneur', $batch, [[791, [[9, ScrapReason::Burnt]]], [447, [[3, ScrapReason::Dropped]]]]);
                $this->dispatched('enfourneur', $batch, ['SITE-01' => [500, 300], 'SITE-02' => [291, 147]], ['SITE-01' => 'gerant.site1', 'SITE-02' => 'gerant']);

                // 700 × 150 g = 105 kg, soit 360 EPS par sac : sous le seuil de 400. SITE-03 compte 5 pains de moins.
                $at(2, 6);
                $batch = $this->kneading('boulanger', ['PF-0001' => 700], 'Pâte trop ferme, une partie mise de côté.');
                $at(2, 8);
                $this->baking('enfourneur', $batch, [[695, [[5, ScrapReason::Deformed]]]]);
                $this->dispatched('enfourneur', $batch, ['SITE-01' => [400], 'SITE-03' => [295]], ['SITE-01' => 'gerant.site1', 'SITE-03' => 'agent.site3'], ['SITE-03' => 5]);

                // 955 cuits + 40 rebuts pour 1 000 pâtons : 5 manquent, et 4 % de rebuts pour un seuil de 2 %.
                $at(1, 6);
                $this->goals('SITE-01', ['PF-0001' => 1000, 'PF-0005' => 150]);
                $batch = $this->kneading('boulanger', ['PF-0001' => 1000]);
                $at(1, 8);
                $this->baking('enfourneur', $batch, [[955, [[32, ScrapReason::Burnt], [8, ScrapReason::Deformed]]]]);
                $this->dispatched('enfourneur', $batch, ['SITE-01' => [700], 'SITE-02' => [255]], ['SITE-01' => 'gerant.site1', 'SITE-02' => 'gerant']);
                $this->dairyRequest('gerant.site1', 'SITE-01', ['PF-0011' => 120]);
                $this->dairyRequest('gerant', 'SITE-02', ['PF-0011' => 80]);
                $this->issued('laitier', 'SITE-01/workshop_dairy', self::YOGURT, 7);
                // Deux cuves : 210 pots cette fois, sans rendement fixe. SITE-02 en compte 2 de moins.
                $batch = $this->produced('laitier', 'SITE-01/workshop_dairy', ['MP-0004' => '2', 'MP-0005' => '3', 'MP-0009' => '0.1', 'MP-0010' => '210'], 'PF-0011', 210);
                $this->dispatched('laitier', $batch, ['SITE-01' => [120], 'SITE-02' => [80]], ['SITE-01' => 'gerant.site1', 'SITE-02' => 'gerant'], ['SITE-02' => 2]);
                $at(1, 10);
                $this->issued('patissiere', 'SITE-01/workshop_pastry', self::CROISSANTS);
                $batch = $this->croissants('patissiere', 'SITE-01/workshop_pastry', 148, 2);
                // 48 croissants restent à répartir.
                $this->dispatched('patissiere', $batch, ['SITE-01' => [100]], ['SITE-01' => 'gerant.site1']);
                $direct = $this->issue->handle($this->users['directeur'], $this->warehouses[self::STORE], $this->warehouses['SITE-02/workshop_pastry'], $this->lines(self::DIRECT, 1),
                    reason: 'Responsable de production absent, farine manquante pour la première fournée.')['id'];
                $this->decide->confirm($this->users['patissiere.site2'], $direct);

                Date::setTestNow($now);
                $this->goals('SITE-01', ['PF-0001' => 600, 'PF-0004' => 500, 'PF-0005' => 150]);
                $this->goals('SITE-02', ['PF-0001' => 800, 'PF-0002' => 450, 'PF-0005' => 160]);
                $this->issued('boulanger', self::BAKERY, self::DOUGH);
                $batch = $this->kneading('boulanger', ['PF-0001' => 600, 'PF-0004' => 500]);
                $this->toOven('enfourneur', $batch);
                $this->prepared(self::BAKERY, self::DOUGH);

                // SITE-02 : mêmes étapes, avec son propre responsable de production et le même magasinier général.
                $this->issued('boulanger.site2', 'SITE-02/workshop_bakery', self::DOUGH);
                $batch = $this->kneading('boulanger.site2', ['PF-0001' => 800, 'PF-0002' => 450], workshop: 'SITE-02/workshop_bakery');
                $this->dough->hand($this->users['boulanger.site2'], $batch);
                $this->issued('patissiere.site2', 'SITE-02/workshop_pastry', self::CROISSANTS);
                $batch = $this->croissants('patissiere.site2', 'SITE-02/workshop_pastry', 150);
                $this->dispatched('patissiere.site2', $batch, ['SITE-02' => [100], 'SITE-01' => [50]], ['SITE-02' => 'gerant']);
                $this->requested('SITE-02/workshop_pastry', self::CROISSANTS, 2);

                $this->dairyRequest('gerant.site1', 'SITE-01', ['PF-0012' => 60, 'PF-0014' => 40]);
                $this->dairyRequest('gerant', 'SITE-02', ['PF-0011' => 100, 'PF-0015' => 30], false, 'Pour le week-end.');

                $tomorrow = $now->setTimezone((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->addDay()->format('Y-m-d');
                $this->orders->create($this->users['responsable.production'], $this->site('SITE-01'), 'Hôtel du Lac (démonstration)', $tomorrow,
                    [$this->skus['PF-0001'] => 120, $this->skus['PF-0005'] => 60], 'Livrer avant 7 h.');
                $this->orders->create($this->users['caissiere'], $this->site('SITE-02'), 'Mme Adjovi (démonstration)', $tomorrow, [$this->skus['PF-0005'] => 40], null, true);
            });
        } finally {
            Date::setTestNow($frozen);
        }
    }

    /** Responsable de production du site. */
    private function planner(string $site): string
    {
        return $this->users[$site === 'SITE-02' ? 'responsable.production.site2' : 'responsable.production'];
    }

    private function site(string $code): string
    {
        return (string) ($this->sites->findByCode($code)['id'] ?? '');
    }

    /** @param list<array<string, string>> $needs matières à faire entrer au magasin général, additionnées */
    private function supply(array $needs): void
    {
        $supply = [];
        foreach ($needs as $quantities) {
            foreach ($quantities as $sku => $quantity) {
                $supply[$sku] = Decimal::round(Decimal::add($supply[$sku] ?? '0', $quantity), 3);
            }
        }
        $this->movements->handle($this->users['directeur'], array_map(fn (string $sku, string $quantity) => new MovementLine(
            $this->warehouses[self::STORE], $this->skus[$sku], MovementType::In, $quantity, 'Approvisionnement (démonstration)',
        ), array_keys($supply), array_values($supply)));
    }

    /**
     * Demande d'un gérant, validée par la direction sauf si elle attend encore.
     *
     * @param  array<string, int>  $quantities
     */
    private function dairyRequest(string $manager, string $site, array $quantities, bool $approved = true, ?string $comment = null): void
    {
        $id = $this->dairy->create($this->users[$manager], $this->site($site), $this->pieces($quantities), $comment)['id'];
        if ($approved) {
            $this->dairy->approve($this->users['directeur'], $id);
        }
    }

    /**
     * Demande du responsable de production du site, en quantités d'un jour.
     *
     * @param  array<string, string>  $daily
     */
    private function requested(string $workshop, array $daily, int $days = 1): string
    {
        $today = CarbonImmutable::now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');

        return $this->request->handle($this->planner(substr($workshop, 0, 7)), $this->warehouses[$workshop], $today, $days, $this->lines($daily, $days))['id'];
    }

    /**
     * Demande, puis bon du magasinier général.
     *
     * @param  array<string, string>  $daily
     */
    private function prepared(string $workshop, array $daily, int $days = 1): string
    {
        return $this->issue->handle($this->users['magasinier.central'], $this->warehouses[self::STORE], $this->warehouses[$workshop],
            $this->lines($daily, $days), $days, $this->requested($workshop, $daily, $days))['id'];
    }

    /** @param array<string, string> $daily */
    private function issued(string $operator, string $workshop, array $daily, int $days = 1): void
    {
        $this->decide->confirm($this->users[$operator], $this->prepared($workshop, $daily, $days));
    }

    /** @param array<string, int> $quantities */
    private function goals(string $site, array $quantities): void
    {
        $today = CarbonImmutable::now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');
        $this->targets->handle($this->planner($site), $this->site($site), $today, $this->pieces($quantities));
    }

    /**
     * @param  array<string, int>  $quantities
     * @return array<string, int>
     */
    private function pieces(array $quantities): array
    {
        $pieces = [];
        foreach ($quantities as $sku => $count) {
            $pieces[$this->skus[$sku]] = $count;
        }

        return $pieces;
    }

    /** @return list<string> */
    private function batchLines(string $batchId): array
    {
        return array_map(fn (mixed $id) => (string) $id, array_values(DB::table('production_batch_lines')->where('batch_id', $batchId)->orderBy('position')->pluck('id')->all()));
    }

    /** @param array<string, int> $shaped */
    private function kneading(string $baker, array $shaped, ?string $comment = null, string $workshop = self::BAKERY): string
    {
        return $this->knead->handle($this->users[$baker], $this->warehouses[$workshop], $this->materials(self::DOUGH), $this->pieces($shaped), $comment)['id'];
    }

    /** Remise par le boulanger du site, puis pâtons comptés justes par l'enfourneur. */
    private function toOven(string $oven, string $batchId): void
    {
        $this->dough->hand((string) DB::table('production_batches')->where('id', $batchId)->value('kneaded_by'), $batchId);
        $this->dough->receive($this->users[$oven], $batchId, array_map(fn (mixed $q) => (int) $q,
            DB::table('production_batch_lines')->where('batch_id', $batchId)->pluck('shaped_quantity', 'id')->all()));
    }

    /** @param list<array{0: int, 1: list<array{0: int, 1: ScrapReason}>}> $results conformes et rebuts, dans l'ordre des formats */
    private function baking(string $oven, string $batchId, array $results): void
    {
        $this->toOven($oven, $batchId);
        $entries = [];
        foreach ($this->batchLines($batchId) as $i => $lineId) {
            $entries[$lineId] = new BakingEntry($results[$i][0], array_map(fn (array $s) => new ScrapEntry($s[0], $s[1], self::PHOTO), $results[$i][1]));
        }
        $this->bake->handle($this->users[$oven], $batchId, $entries);
    }

    private function croissants(string $pastry, string $workshop, int $good, int $burnt = 0): string
    {
        return $this->produced($pastry, $workshop, self::CROISSANTS, 'PF-0005', $good, $burnt);
    }

    /** @param array<string, string> $materials */
    private function produced(string $operator, string $workshop, array $materials, string $sku, int $good, int $burnt = 0): string
    {
        $number = $this->produce->handle($this->users[$operator], $this->warehouses[$workshop], $this->materials($materials), [
            $this->skus[$sku] => new BakingEntry($good, $burnt === 0 ? [] : [new ScrapEntry($burnt, ScrapReason::Burnt, self::PHOTO)]),
        ])[0];

        return (string) DB::table('production_batches')->where('number', $number)->value('id');
    }

    /**
     * Répartit un lot, puis fait confirmer chaque site qui a un réceptionnaire.
     *
     * @param  array<string, list<int>>  $quantities  site => pièces, dans l'ordre des formats
     * @param  array<string, string>  $receivers  site => compte
     * @param  array<string, int>  $missing  site => pièces en moins sur la première ligne
     */
    private function dispatched(string $sender, string $batchId, array $quantities, array $receivers, array $missing = []): void
    {
        $lines = $this->batchLines($batchId);
        $sites = [];
        foreach ($quantities as $code => $pieces) {
            $sites[$this->site($code)] = array_combine(array_slice($lines, 0, count($pieces)), $pieces);
        }
        $numbers = array_combine(array_keys($quantities), $this->dispatch->handle($this->users[$sender], $batchId, $sites));
        foreach ($receivers as $code => $account) {
            $id = (string) DB::table('production_dispatches')->where('number', $numbers[$code])->value('id');
            $received = array_map(fn (mixed $q) => (int) $q, DB::table('production_dispatch_lines')->where('dispatch_id', $id)->orderBy('position')->pluck('sent_quantity', 'id')->all());
            $received[array_key_first($received)] -= $missing[$code] ?? 0;
            $this->receive->handle($this->users[$account], $id, $received);
        }
    }

    /**
     * @param  array<string, string>  $quantities
     * @return list<DeliveryLine>
     */
    private function lines(array $quantities, int $days): array
    {
        return array_map(fn (string $sku, string $q) => new DeliveryLine($this->skus[$sku], Decimal::trim(Decimal::mul($q, $days))), array_keys($quantities), array_values($quantities));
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
