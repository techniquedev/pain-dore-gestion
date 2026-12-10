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
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;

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
    ) {}

    /**
     * @param  list<MaterialInput>  $materials
     * @param  array<string, int>  $shaped  produit => baguettes façonnées
     * @return array{id: string, number: string}
     */
    public function handle(string $actorId, string $workshopId, array $materials, array $shaped, ?string $comment = null): array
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
        $minimum = $this->thresholds->for($workshop['site_id'])['min_eps_per_bag'];

        return Transaction::run(function () use ($actorId, $workshop, $inputs, $infos, $shaped, $comment, $yield, $minimum) {
            $number = $this->codes->batch();
            $run = $this->book->run($actorId, Permissions::BAKERY_OPERATE, $workshop, $inputs, null, "Pétrissée {$number}", [
                'dough_grams' => Decimal::round($yield->doughGrams, 3), 'eps' => $yield->eps(), 'flour_bags' => Decimal::round($yield->bags, 3),
                'yield_per_bag' => $yield->perBag(), 'min_yield' => (int) $minimum, 'comment' => ProductionBook::comment($comment),
            ]);
            $id = $this->book->batch($actorId, $run, $number, $workshop, $shaped, $infos, null);
            $this->book->unissuedAlert($actorId, $run, $workshop, ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number], [$number]);

            if ($yield->isBelow($minimum)) {
                $this->alerts->open($actorId, 'low_yield', 'high', $workshop['site_id'], sprintf(
                    'Rendement de %s EPS par sac, seuil %s (%s EPS pour %s sacs de farine).',
                    ...array_map(fn (string $v) => str_replace('.', ',', Decimal::trim(Decimal::round($v, 1))), [$yield->perBag(), $minimum, $yield->eps(), $yield->bags]),
                ), ['type' => ProductionBook::BATCH, 'id' => $id, 'number' => $number]);
            }

            return ['id' => $id, 'number' => $number];
        });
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
