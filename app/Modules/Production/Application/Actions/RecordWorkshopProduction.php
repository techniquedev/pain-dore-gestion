<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Data\MaterialInput;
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

/**
 * Pâtisserie, yaourts et glaces (US-05, US-23) : matières sorties de l'atelier, un lot
 * par produit avec fabrication et date limite, entrée au stock produits finis.
 * Si tous les produits ont une recette, le consommé est comparé au théorique ;
 * au-delà du seuil, alerte direction.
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
     * @param  array<string, int>  $produced  produit => pièces
     * @return list<string> numéros des lots
     */
    public function handle(string $actorId, string $workshopId, array $materials, array $produced, ?string $comment = null): array
    {
        $workshop = $this->book->workshop($actorId, $workshopId, [ProductionLine::Pastry, ProductionLine::Dairy]);
        $inputs = $this->book->inputs($materials);
        $infos = $this->book->outputs($produced, $workshop['line']);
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
        }
        $expected = $this->products->recipeNeeds($produced);

        return Transaction::run(function () use ($actorId, $workshop, $inputs, $infos, $produced, $comment, $expiries, $expected) {
            $numbers = [];
            foreach (array_keys($produced) as $productId) {
                $numbers[$productId] = $this->codes->batch();
            }
            $label = 'Production '.implode(', ', $numbers);
            $run = $this->book->run($actorId, Permissions::PASTRY_OPERATE, $workshop, $inputs, $expected, mb_substr($label, 0, 200), ['comment' => ProductionBook::comment($comment)]);

            $first = null;
            foreach ($numbers as $productId => $number) {
                $count = $produced[$productId];
                $id = $this->book->batch($actorId, $run, $number, $workshop, [$productId => $count], $infos, $expiries[$productId], finished: true);
                $this->book->stockAndClose($actorId, Permissions::PASTRY_OPERATE, $id, $workshop['site_id'], [$productId => $count], "Production {$number}");
                $first ??= ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number];
            }
            if ($first !== null) {
                $this->book->unissuedAlert($actorId, $run, $workshop, $first, array_values($numbers));
            }

            $gaps = $expected === null ? [] : $this->gaps($inputs, $expected, $this->thresholds->for($workshop['site_id'])['max_recipe_gap_percent']);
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
