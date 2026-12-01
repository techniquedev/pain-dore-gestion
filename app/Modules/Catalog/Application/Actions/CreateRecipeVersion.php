<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\Data\RecipeData;
use App\Modules\Catalog\Domain\RecipeCost;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Crée une fiche technique, ou une nouvelle version d'une fiche existante (même
 * code, révision + 1). Les versions précédentes ne sont jamais modifiées : elles
 * restent consultables et les lots déjà produits gardent la leur (US-13 critère 4).
 *
 * - standard : matières par unité de production et pièces attendues ;
 * - eps (RG-01) : poids de pâte par unité de production (par sac de farine) ;
 *   les pièces attendues de chaque produit se déduisent de son grammage.
 *   Une unité de production doit donner au moins 400 EPS de 146 g (seuil
 *   pain_dore.production.min_eps_per_batch).
 */
final class CreateRecipeVersion
{
    public const CODE_PATTERN = '/^[A-Z0-9-]{2,20}$/';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    /** @return array{id: string, code: string, revision: int} */
    public function handle(string $actorId, RecipeData $data): array
    {
        $this->authorizer->ensure($actorId, Permissions::RECIPE_MANAGE);

        $code = mb_strtoupper(trim($data->code));
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new BusinessRuleViolation('Code de fiche invalide : 2 à 20 caractères parmi A-Z, 0-9 et « - » (ex. R-BOUL-01).');
        }
        $name = trim($data->name);
        $batchLabel = trim($data->batchLabel);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le nom de la fiche est obligatoire.');
        }
        if ($batchLabel === '' || mb_strlen($batchLabel) > 100) {
            throw new BusinessRuleViolation('Précisez l’unité de production (ex. « 1 sac de farine (50 kg) »).');
        }
        [$yield, $dough] = $this->yield($data);
        $lines = $this->lines($data->lines);

        return Transaction::run(function () use ($actorId, $data, $code, $name, $batchLabel, $yield, $dough, $lines) {
            $revision = (int) DB::table('recipes')->where('code', $code)->lockForUpdate()->max('revision') + 1;
            $pieceUnit = DB::table('units')->where('code', 'pc')->value('id')
                ?? throw new BusinessRuleViolation('Unité « pc » (pièce) absente du référentiel.');

            $id = Id::generate();
            $now = now('UTC');
            DB::table('recipes')->insert([
                'id' => Id::toBytes($id), 'code' => $code, 'revision' => $revision, 'name' => $name, 'kind' => $data->kind,
                'batch_label' => $batchLabel, 'dough_weight_grams' => $dough, 'product_id' => null,
                'yield_quantity' => $yield, 'yield_unit_id' => $pieceUnit, 'instructions' => $data->instructions,
                'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
            ]);
            foreach ($lines as $position => $line) {
                DB::table('recipe_lines')->insert([
                    'id' => Id::toBytes(Id::generate()), 'recipe_id' => Id::toBytes($id),
                    'ingredient_id' => Id::toBytes($line['ingredient_id']), 'quantity' => $line['quantity'],
                    'unit_id' => Id::toBytes($line['unit_id']), 'position' => $position,
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => Id::toBytes($actorId),
                ]);
            }

            $payload = [
                'code' => $code, 'revision' => $revision, 'name' => $name, 'kind' => $data->kind, 'batch_label' => $batchLabel,
                'dough_weight_grams' => $dough, 'expected_pieces' => $yield, 'lines' => $lines,
            ];
            $this->audit->record($actorId, 'catalog.recipe.version_created', 'recipes', $id, null, null, $payload);
            $this->outbox->record('catalog.recipe.version_created', 'recipes', $id, 1, $payload, null);

            return ['id' => $id, 'code' => $code, 'revision' => $revision];
        });
    }

    /**
     * Pièces attendues (ou EPS pour une recette eps) et poids de pâte.
     *
     * @return array{0: string, 1: string|null}
     */
    private function yield(RecipeData $data): array
    {
        if ($data->kind === 'standard') {
            $pieces = $this->quantity($data->expectedPieces, 'Le nombre de pièces attendues');
            if (! $pieces->isPositive()) {
                throw new BusinessRuleViolation('Le nombre de pièces attendues doit être positif.');
            }

            return [$pieces->toDecimal(), null];
        }
        if ($data->kind !== 'eps') {
            throw new BusinessRuleViolation('Type de fiche invalide.');
        }

        $dough = $this->quantity($data->doughWeightGrams, 'Le poids de pâte');
        if (! $dough->isPositive()) {
            throw new BusinessRuleViolation('Le poids de pâte doit être positif.');
        }
        $eps = RecipeCost::epsCount($dough->toDecimal());
        $minimum = (string) config('pain_dore.production.min_eps_per_batch', RecipeCost::DEFAULT_MIN_EPS_PER_BATCH);
        if (Decimal::compare($eps, $minimum) < 0) {
            throw new BusinessRuleViolation(sprintf(
                'Recette EPS : %s g de pâte donnent %s EPS de 146 g, sous le minimum de %s par unité de production (RG-01).',
                Decimal::trim($dough->toDecimal()), str_replace('.', ',', Decimal::trim($eps)), $minimum,
            ));
        }

        return [Decimal::round($eps, 3), $dough->toDecimal()];
    }

    /**
     * @param  list<array{ingredient_id: string, quantity: string, unit_id: string}>  $lines
     * @return list<array{ingredient_id: string, quantity: string, unit_id: string}>
     */
    private function lines(array $lines): array
    {
        if ($lines === []) {
            throw new BusinessRuleViolation('Une fiche technique contient au moins une matière.');
        }
        $seen = [];
        $result = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            if (! Id::isUuid($line['ingredient_id']) || ! Id::isUuid($line['unit_id'])) {
                throw new BusinessRuleViolation("Ligne {$n} : choisissez une matière et une unité.");
            }
            $ingredient = DB::table('products as p')->join('units as u', 'u.id', '=', 'p.stock_unit_id')
                ->where('p.id', Id::toBytes($line['ingredient_id']))->whereNull('p.deleted_at')
                ->first(['p.name', 'p.type', 'p.is_active', 'u.base_code']);
            if ($ingredient === null || $ingredient->type !== 'raw' || ! $ingredient->is_active) {
                throw new BusinessRuleViolation("Ligne {$n} : matière première inconnue ou inactive.");
            }
            if (isset($seen[$line['ingredient_id']])) {
                throw new BusinessRuleViolation("Ligne {$n} : {$ingredient->name} figure deux fois.");
            }
            $seen[$line['ingredient_id']] = true;

            $unitBase = DB::table('units')->where('id', Id::toBytes($line['unit_id']))->whereNull('deleted_at')->value('base_code');
            if ($unitBase !== $ingredient->base_code) {
                throw new BusinessRuleViolation("Ligne {$n} : cette unité ne se convertit pas pour {$ingredient->name}.");
            }
            $quantity = $this->quantity($line['quantity'], "Ligne {$n} : la quantité");
            if (! $quantity->isPositive()) {
                throw new BusinessRuleViolation("Ligne {$n} : la quantité doit être positive.");
            }

            $result[] = ['ingredient_id' => (string) Id::fromBytes($line['ingredient_id']), 'quantity' => $quantity->toDecimal(), 'unit_id' => (string) Id::fromBytes($line['unit_id'])];
        }

        return $result;
    }

    private function quantity(?string $value, string $label): Quantity
    {
        try {
            return Quantity::of($value ?? '', 'x');
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation("{$label} est invalide (nombre, 3 décimales au plus).");
        }
    }
}
