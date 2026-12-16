<?php

declare(strict_types=1);

namespace App\Modules\Production\Application\Actions;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Data\MaterialInput;
use App\Modules\Production\Application\ProductionBook;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Domain\BakeryYield;
use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\AlertBook;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Pétrissée (US-03, RG-01) : matières sorties du stock de l'atelier boulangerie,
 * baguettes façonnées par format, rendement en EPS par sac, lot « Créé ».
 * Sous le seuil, alerte direction ; le boulanger n'en sait rien.
 */
final class RecordKneading
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly Thresholds $thresholds,
        private readonly CodeGenerator $codes,
        private readonly AlertBook $alerts,
        private readonly ProductLookup $products,
        private readonly WorkshopStock $stock,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $workshops
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    public function availableIssues(array $workshops, array $products): array
    {
        $used = DB::table('production_runs')->whereIn('workshop_id', array_column($workshops, 'id'))
            ->whereNotNull('workshop_issue_id')->pluck('workshop_issue_id')->flip();
        $issues = [];
        $recipes = [];
        foreach ($products as $product) {
            if ($product['grams'] !== null) {
                $id = (string) $product['id'];
                $recipes[$id] = $this->products->recipeNeeds([$id => 1000]);
            }
        }

        foreach ($this->stock->confirmedIssues(array_column($workshops, 'id')) as $issue) {
            if ($used->has($issue['id'])) {
                continue;
            }
            $quantities = $this->stock->issueQuantities($issue['id']);
            $infos = $this->products->stockInfos(array_keys($quantities));
            $expected = [];
            foreach ($recipes as $productId => $recipe) {
                $count = $this->expectedPieces($quantities, $recipe, $infos);
                if ($count > 0 && $count <= 1000000) {
                    $expected[$productId] = $count;
                }
            }
            $issues[] = $issue + [
                'materials' => array_values(array_map(fn (ProductStockInfo $info) => [
                    'name' => $info->name, 'quantity' => $info->display($quantities[$info->id]),
                ], $infos)),
                'expected' => (object) $expected,
            ];
        }

        return $issues;
    }

    /** @return array{id: string, number: string} */
    public function fromIssue(string $actorId, string $issueId, string $productId, ?string $comment): array
    {
        return Transaction::run(function () use ($actorId, $issueId, $productId, $comment) {
            $workshopId = $this->stock->lockConfirmedIssue($issueId)
                ?? throw new BusinessRuleViolation('Confirmer la réception du bon avant de lancer une cuisson.');
            $this->book->workshop($actorId, $workshopId, [ProductionLine::Bakery]);
            if (DB::table('production_runs')->where('workshop_issue_id', $issueId)->exists()) {
                throw new BusinessRuleViolation('Ce bon a déjà servi à lancer une cuisson.');
            }

            $quantities = $this->stock->issueQuantities($issueId);
            $count = $this->expectedPieces($quantities, $this->products->recipeNeeds([$productId => 1000]), $this->products->stockInfos(array_keys($quantities)));
            if ($count === 0) {
                throw new BusinessRuleViolation('Les matières de ce bon ne permettent pas de produire ce format selon sa recette.');
            }
            if ($count > 1000000) {
                throw new BusinessRuleViolation('Ce bon dépasse la limite de 1 000 000 de pains par cuisson.');
            }
            $materials = [];
            foreach ($quantities as $id => $quantity) {
                $materials[] = new MaterialInput($id, $quantity, 'stock');
            }

            return $this->handle($actorId, $workshopId, $materials, [$productId => $count], $comment, $issueId);
        });
    }

    /**
     * @param  array<string, string>  $quantities
     * @param  array<string, string>|null  $recipe  quantités pour 1 000 pièces
     * @param  array<string, ProductStockInfo>  $infos
     */
    private function expectedPieces(array $quantities, ?array $recipe, array $infos): int
    {
        $pieces = [];
        foreach ($recipe ?? [] as $id => $need) {
            if (($infos[$id]->isFlour ?? false) && Decimal::compare($need, '0') > 0) {
                $pieces[] = (int) Decimal::div(Decimal::mul($quantities[$id], 1000), $need);
            }
        }

        return $pieces === [] ? 0 : min($pieces);
    }

    /**
     * @param  list<MaterialInput>  $materials
     * @param  array<string, int>  $shaped  produit => baguettes façonnées
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $workshopId, array $materials, array $shaped, ?string $comment = null, ?string $issueId = null): array
    {
        $workshop = $this->book->workshop($actorId, $workshopId, [ProductionLine::Bakery]);
        $inputs = $this->book->inputs($materials);
        $infos = $this->book->outputs($shaped, $workshop['line']);

        $pieces = [];
        foreach ($shaped as $productId => $count) {
            $grams = $infos[$productId]->unitWeightGrams ?? throw new BusinessRuleViolation("{$infos[$productId]->title()} n’a pas de grammage : la direction doit le renseigner.");
            $pieces[] = ['pieces' => $count, 'grams' => $grams];
        }
        $yield = BakeryYield::of($pieces, $this->flourKg($inputs));
        $minimum = (int) $this->thresholds->for($workshop['site_id'])['min_eps_per_bag'];

        return Transaction::run(function () use ($actorId, $workshop, $inputs, $infos, $shaped, $comment, $yield, $minimum, $issueId) {
            $number = $this->codes->batch();
            $run = $this->book->run($actorId, Permissions::BAKERY_OPERATE, $workshop, $inputs, null, "Pétrissée {$number}", [
                'dough_grams' => $issueId === null ? Decimal::round($yield->doughGrams, 3) : null,
                'eps' => $issueId === null ? $yield->eps() : null,
                'flour_bags' => Decimal::round($yield->bags, 3),
                'yield_per_bag' => $issueId === null ? $yield->perBag() : null,
                'min_yield' => $minimum, 'comment' => ProductionBook::comment($comment),
                'workshop_issue_id' => $issueId, 'expected_pieces' => $issueId === null ? null : array_sum($shaped),
            ]);
            $id = $this->book->batch($actorId, $run, $number, $workshop, $shaped, $infos, null);
            $this->book->unissuedAlert($actorId, $run, $workshop, ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number], [$number]);

            if ($issueId === null) {
                $this->checkYield($actorId, $workshop['site_id'], $id, $number, $yield, $minimum);
            }

            return ['id' => $id, 'number' => $number];
        });
    }

    /** @param array<string, int> $shaped */
    public function recordActualYield(string $actorId, string $runId, string $siteId, string $batchId, string $number, array $shaped): void
    {
        $quantities = DB::table('production_run_inputs')->where('run_id', $runId)->pluck('quantity', 'product_id')->all();
        $inputs = [];
        foreach ($this->products->stockInfos(array_keys($quantities)) as $id => $info) {
            $inputs[$id] = ['info' => $info, 'quantity' => (string) $quantities[$id]];
        }
        $pieces = [];
        foreach ($this->products->stockInfos(array_keys($shaped)) as $id => $info) {
            $grams = $info->unitWeightGrams ?? throw new BusinessRuleViolation("{$info->title()} n’a pas de grammage.");
            $pieces[] = ['pieces' => $shaped[$id], 'grams' => $grams];
        }
        $yield = BakeryYield::of($pieces, $this->flourKg($inputs));
        $minimum = (int) DB::table('production_runs')->where('id', $runId)->value('min_yield');
        $this->book->recordYield($actorId, $runId, $siteId, [
            'dough_grams' => Decimal::round($yield->doughGrams, 3),
            'eps' => $yield->eps(), 'yield_per_bag' => $yield->perBag(),
        ]);
        $this->checkYield($actorId, $siteId, $batchId, $number, $yield, $minimum);
    }

    private function checkYield(string $actorId, string $siteId, string $batchId, string $number, BakeryYield $yield, int $minimum): void
    {
        if ($yield->isBelow($minimum)) {
            $this->alerts->open($actorId, 'low_yield', 'high', $siteId, sprintf(
                'Rendement de %s EPS par sac, seuil %s (%s EPS pour %s sacs de farine).',
                ...array_map(fn (string $v) => str_replace('.', ',', Decimal::trim(Decimal::round($v, 1))), [$yield->perBag(), (string) $minimum, $yield->eps(), $yield->bags]),
            ), ['type' => ProductionBook::BATCH, 'id' => $batchId, 'number' => $number]);
        }
    }

    /** @param array<string, array{info: ProductStockInfo, quantity: string}> $inputs */
    private function flourKg(array $inputs): string
    {
        $total = '0';
        foreach ($inputs as ['info' => $info, 'quantity' => $quantity]) {
            if ($info->isFlour) {
                $total = Decimal::add($total, match ($info->stockUnitCode) {
                    'kg' => $quantity,
                    'g' => Decimal::div($quantity, 1000),
                    default => throw new BusinessRuleViolation("{$info->name} doit être suivie en kg pour calculer le rendement."),
                });
            }
        }
        if (Decimal::compare($total, '0') <= 0) {
            throw new BusinessRuleViolation('Indiquer la farine utilisée : elle sert au calcul du rendement.');
        }

        return $total;
    }
}
