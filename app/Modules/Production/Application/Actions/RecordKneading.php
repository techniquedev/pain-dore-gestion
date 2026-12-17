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
 * pâtons par format, rendement en EPS par sac, lot « Pâtons faits » à remettre à l'enfourneur.
 * Un bon de sortie peut préremplir la saisie, et servir à plusieurs pétrissées s'il couvre plusieurs jours :
 * le boulanger déclare toujours ce qu'il a vraiment utilisé et fait.
 * Sous le seuil, alerte (direction, responsable de production) ; le boulanger n'en sait rien.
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
     * Bons confirmés dont il reste des matières : de quoi préremplir la pétrissée du jour. Pour un bon de
     * plusieurs jours, la part d'un jour, sans dépasser ce qui reste du bon ni du stock de l'atelier.
     *
     * @param  list<array<string, mixed>>  $workshops
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    public function availableIssues(array $workshops, array $products): array
    {
        $recipes = [];
        foreach ($products as $product) {
            if ($product['grams'] !== null) {
                $recipes[(string) $product['id']] = $this->products->recipeNeeds([(string) $product['id'] => 1000]);
            }
        }
        $confirmed = $this->stock->confirmedIssues(array_column($workshops, 'id'));
        $used = [];
        foreach (DB::table('production_run_inputs as i')->join('production_runs as r', 'r.id', '=', 'i.run_id')->whereIn('r.workshop_issue_id', array_column($confirmed, 'id'))
            ->groupBy('r.workshop_issue_id', 'i.product_id')->selectRaw('r.workshop_issue_id AS issue_id, i.product_id, SUM(i.quantity) AS quantity')->get() as $row) {
            $used[(string) $row->issue_id][(string) $row->product_id] = (string) $row->quantity;
        }
        $levels = [];
        $issues = [];
        foreach ($confirmed as $issue) {
            $levels[$issue['workshop_id']] ??= $this->stock->levels($issue['workshop_id']);
            $day = [];
            foreach ($this->stock->issueQuantities($issue['id']) as $id => $quantity) {
                $share = Decimal::round(Decimal::div($quantity, $issue['days']), 3);
                foreach ([Decimal::sub($quantity, $used[$issue['id']][$id] ?? '0'), $levels[$issue['workshop_id']][$id] ?? '0'] as $left) {
                    $share = Decimal::compare($left, $share) < 0 ? $left : $share;
                }
                if (Decimal::compare($share, '0') > 0) {
                    $day[$id] = Decimal::trim($share);
                }
            }
            $infos = $this->products->stockInfos(array_keys($day));
            if (array_filter($infos, fn (ProductStockInfo $i) => $i->isFlour) === []) {
                continue;       // plus de farine : le bon est fini
            }
            $expected = [];
            foreach ($recipes as $productId => $recipe) {
                $count = $this->expectedPieces($day, $recipe, $infos);
                if ($count > 0 && $count <= 1000000) {
                    $expected[$productId] = $count;
                }
            }
            $issues[] = $issue + [
                'materials' => array_values(array_map(fn (ProductStockInfo $info) => [
                    'id' => $info->id, 'name' => $info->name, 'quantity' => $day[$info->id], 'label' => $info->display($day[$info->id]),
                ], $infos)),
                'expected' => (object) $expected,
            ];
        }

        return $issues;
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
                $pieces[] = (int) Decimal::div(Decimal::mul($quantities[$id] ?? '0', 1000), $need);
            }
        }

        return $pieces === [] ? 0 : min($pieces);
    }

    /**
     * @param  list<MaterialInput>  $materials
     * @param  array<string, int>  $shaped  produit => pâtons
     * @param  string|null  $issueId  bon de sortie qui a prérempli la saisie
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
            if ($issueId !== null && $this->stock->lockConfirmedIssue($issueId) !== $workshop['id']) {
                throw new BusinessRuleViolation('Ce bon n’est pas confirmé par votre atelier.');
            }
            $number = $this->codes->batch();
            $run = $this->book->run($actorId, Permissions::BAKERY_OPERATE, $workshop, $inputs, null, "Pétrissée {$number}", [
                'dough_grams' => Decimal::round($yield->doughGrams, 3),
                'eps' => $yield->eps(),
                'flour_bags' => Decimal::round($yield->bags, 3),
                'yield_per_bag' => $yield->perBag(),
                'min_yield' => $minimum, 'comment' => ProductionBook::comment($comment),
                'workshop_issue_id' => $issueId, 'expected_pieces' => $this->expected($inputs, $shaped),
            ]);
            $id = $this->book->batch($actorId, $run, $number, $workshop, $shaped, $infos, null);
            $this->book->unissuedAlert($actorId, $run, $workshop, ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number], [$number]);

            $this->checkYield($actorId, $workshop['site_id'], $id, $number, $yield, $minimum);

            return ['id' => $id, 'number' => $number];
        });
    }

    /**
     * Pâtons attendus d'après la recette et la farine déclarée, pour information. Un seul format, sinon null.
     *
     * @param  array<string, array{info: ProductStockInfo, quantity: string}>  $inputs
     * @param  array<string, int>  $shaped
     */
    private function expected(array $inputs, array $shaped): ?int
    {
        if (count($shaped) !== 1) {
            return null;
        }
        $count = $this->expectedPieces(
            array_map(fn (array $i) => $i['quantity'], $inputs), $this->products->recipeNeeds([(string) array_key_first($shaped) => 1000]), array_map(fn (array $i) => $i['info'], $inputs),
        );

        return $count > 0 && $count <= 1000000 ? $count : null;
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
