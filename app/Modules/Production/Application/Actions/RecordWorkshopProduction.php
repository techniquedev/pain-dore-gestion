<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Production\Application\Data\BakingEntry;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\Data\ScrapEntry;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Domain\Gap;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pâtisserie, et produits laitiers (US-05, US-23), sans enfourneur : l'opérateur fabrique, cuit et déclare
 * lui-même matières, pièces conformes et rebuts (motif et photo). Un lot par produit, avec fabrication et date
 * limite, à répartir ensuite par site. Taux de rebut au-dessus du seuil : alerte.
 * Pâtisserie : si tous les produits ont une recette, le consommé est comparé au théorique ; au-delà du seuil, alerte.
 * Produits laitiers : pas de rendement fixe, donc aucune comparaison ; le producteur peut avancer la date limite.
 */
final class RecordWorkshopProduction
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly Thresholds $thresholds,
        private readonly CodeGenerator $codes,
        private readonly ProductLookup $products,
        private readonly AlertBook $alerts,
    ) {}

    /**
     * @param  list<MaterialInput>  $materials
     * @param  array<string, BakingEntry>  $results  produit => conformes et rebuts
     * @return list<string> numéros des lots
     */
    public function handle(string $actorId, string $workshopId, array $materials, array $results, ?string $comment = null): array
    {
        $workshop = $this->book->workshop($actorId, $workshopId, [ProductionLine::Pastry, ProductionLine::Dairy]);
        $dairy = $workshop['line'] === ProductionLine::Dairy->value;
        $inputs = $this->book->inputs($materials);
        // Les matières d'une pièce ratée ont été consommées : la recette se compare au total fabriqué.
        $produced = array_map(fn (BakingEntry $r) => $r->good + array_sum(array_map(fn (ScrapEntry $s) => $s->quantity, $r->scraps)), $results);
        $infos = $this->book->outputs($produced, $workshop['line']);
        foreach ($results as $id => $result) {
            ProductionBook::scrapped($result, $infos[$id]->title());
        }
        if (count(array_unique(array_map(fn (ProductStockInfo $i) => (string) $i->categoryId, $infos))) > 1) {
            throw new BusinessRuleViolation('Une production concerne une seule catégorie.');
        }
        $today = CarbonImmutable::parse($this->book->today());
        $expiries = [];
        foreach ($infos as $id => $info) {
            if ($info->isPerishable && $info->shelfLifeDays === null) {
                throw new BusinessRuleViolation("{$info->title()} n’a pas de durée de conservation : la direction doit la renseigner.");
            }
            $expiries[$id] = $info->shelfLifeDays === null ? null : $today->addDays($info->shelfLifeDays)->format('Y-m-d');
            $declared = $dairy ? $results[$id]->expiresOn : null;
            if ($declared !== null) {
                if ($declared < $today->format('Y-m-d')) {
                    throw new BusinessRuleViolation("{$info->title()} : la date limite est déjà passée.");
                }
                if ($expiries[$id] !== null && $declared > $expiries[$id]) {
                    throw new BusinessRuleViolation("{$info->title()} : la date limite dépasse la durée de conservation de la fiche produit ({$info->shelfLifeDays} jours).");
                }
                $expiries[$id] = $declared;
            }
        }
        $expected = $dairy ? null : $this->products->recipeNeeds($produced);

        $thresholds = $this->thresholds->for($workshop['site_id']);
        $permission = ProductionLine::from($workshop['line'])->permission();

        return Transaction::run(function () use ($actorId, $permission, $workshop, $inputs, $infos, $results, $produced, $comment, $expiries, $expected, $thresholds) {
            $numbers = [];
            foreach (array_keys($produced) as $productId) {
                $numbers[$productId] = $this->codes->batch();
            }
            $label = 'Production '.implode(', ', $numbers);
            $run = $this->book->run($actorId, $permission, $workshop, $inputs, $expected, mb_substr($label, 0, 200), ['comment' => ProductionBook::comment($comment)]);

            $first = null;
            foreach ($numbers as $productId => $number) {
                $count = $produced[$productId];
                $id = $this->book->batch($actorId, $run, $number, $workshop, [$productId => $count], $infos, $expiries[$productId],
                    [$productId => $results[$productId]], $thresholds['max_scrap_percent']);
                $batch = ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number];
                $reasons = [];
                $lineId = (string) DB::table('production_batch_lines')->where('batch_id', $id)->value('id');
                $scrapped = $this->book->scraps($actorId, $lineId, $results[$productId], $infos[$productId]->title(), $reasons);
                $this->book->scrapAlert($actorId, $workshop['site_id'], $scrapped, $count, $thresholds['max_scrap_percent'], $reasons, $batch);
                $first ??= $batch;
            }
            if ($first !== null) {
                $this->book->unissuedAlert($actorId, $run, $workshop, $first, array_values($numbers));
            }

            $gaps = $expected === null ? [] : $this->gaps($inputs, $expected, $thresholds['max_recipe_gap_percent']);
            if ($gaps !== [] && $first !== null) {
                $this->alerts->open($actorId, 'recipe_gap', 'medium', $workshop['site_id'], "{$label}\n".implode("\n", $gaps), $first);
            }

            return array_values($numbers);
        });
    }

    /**
     * @param  array<string, array{info: ProductStockInfo, quantity: string}>  $inputs
     * @param  array<string, string>  $expected
     * @return list<string>
     */
    private function gaps(array $inputs, array $expected, string $percent): array
    {
        $gaps = [];
        foreach ($this->products->stockInfos(array_keys($expected + $inputs)) as $id => $info) {
            $theory = $expected[$id] ?? '0';
            $used = $inputs[$id]['quantity'] ?? '0';
            if (Gap::exceeds($theory, $used, $percent)) {
                $gaps[] = "{$info->name} : recette {$info->display($theory)}, consommé {$info->display($used)}";
            }
        }

        return $gaps;
    }
}
