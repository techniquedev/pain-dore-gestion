<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Actions;

use App\Modules\Catalog\Application\Data\ProductUpdateData;
use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Modifie la fiche d'un produit (nom, catégorie, format, grammage, recette ;
 * pour une matière : unité d'achat et stock minimum). Le SKU, le type et l'unité
 * de stock ne changent pas (le journal des stocks en dépend).
 *
 * Verrouillage optimiste : l'écran envoie la version qu'il a lue ; si le produit
 * a été modifié entre-temps, rien n'est écrit.
 */
final class UpdateProduct
{
    public const CONFLICT = 'Ce produit a été modifié entre-temps, rechargez la page.';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(string $actorId, string $productId, ProductUpdateData $data): void
    {
        $this->authorizer->ensure($actorId, Permissions::PRODUCT_UPDATE);

        $name = trim($data->name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le nom est obligatoire (255 caractères au plus).');
        }
        try {
            $minimum = Quantity::of($data->minimum, 'stock');
            $weight = $data->unitWeightGrams === null ? null : Quantity::of($data->unitWeightGrams, 'g');
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation('Quantité invalide (3 décimales au plus).');
        }
        if ($minimum->isNegative()) {
            throw new BusinessRuleViolation('Le stock minimum ne peut pas être négatif.');
        }
        if ($weight !== null && ! $weight->isPositive()) {
            throw new BusinessRuleViolation('Le grammage doit être positif.');
        }

        Transaction::run(function () use ($actorId, $productId, $data, $name, $minimum, $weight) {
            $product = DB::table('products')->where('id', Id::toBytes($productId))->whereNull('deleted_at')
                ->lockForUpdate()->first();
            if ($product === null) {
                throw new BusinessRuleViolation('Produit inconnu.');
            }
            if ((int) $product->version !== $data->expectedVersion) {
                throw new BusinessRuleViolation(self::CONFLICT);
            }

            $values = ['name' => $name, 'is_active' => $data->isActive, 'category_id' => $this->category($data->categoryId, (string) $product->type)];
            if ($product->type === 'finished') {
                $values += [
                    'format' => $data->format === null ? null : mb_substr(trim($data->format), 0, 30),
                    'unit_weight_grams' => $weight?->toDecimal(),
                    'recipe_code' => $this->recipeCode($data->recipeCode),
                ];
            } else {
                $values += [
                    'purchase_unit_id' => $this->purchaseUnit($data->purchaseUnitId, (string) $product->stock_unit_id),
                    'alert_threshold' => $minimum->toDecimal(),
                ];
            }

            $version = $data->expectedVersion + 1;
            $updated = DB::table('products')->where('id', Id::toBytes($productId))->where('version', $data->expectedVersion)
                ->update($values + ['version' => $version, 'updated_at' => now('UTC')]);
            if ($updated !== 1) {
                throw new BusinessRuleViolation(self::CONFLICT);
            }

            $after = self::printable($values);
            $before = self::printable(array_intersect_key((array) $product, $values));
            $this->audit->record($actorId, 'catalog.product.updated', 'products', $productId, null, $before, $after);
            $this->outbox->record('catalog.product.updated', 'products', $productId, $version, $after, null);
        });
    }

    private function category(?string $categoryId, string $productType): ?string
    {
        if ($categoryId === null) {
            return null;
        }
        $category = DB::table('product_categories')->where('id', Id::toBytes($categoryId))->whereNull('deleted_at')->first(['id', 'kind']);
        if ($category === null) {
            throw new BusinessRuleViolation('Catégorie inconnue.');
        }
        if ($category->kind !== $productType) {
            throw new BusinessRuleViolation('Cette catégorie ne correspond pas au type du produit.');
        }

        return $category->id;
    }

    private function recipeCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        $code = mb_strtoupper(trim($code));
        if (! DB::table('recipes')->where('code', $code)->whereNull('deleted_at')->exists()) {
            throw new BusinessRuleViolation("Fiche technique inconnue : {$code}");
        }

        return $code;
    }

    /** L'unité d'achat doit se convertir dans l'unité de stock (même unité de base). */
    private function purchaseUnit(?string $unitId, string $stockUnitBin): ?string
    {
        if ($unitId === null) {
            return null;
        }
        $unit = DB::table('units')->where('id', Id::toBytes($unitId))->whereNull('deleted_at')->first(['id', 'base_code']);
        $stock = DB::table('units')->where('id', $stockUnitBin)->first(['base_code']);
        if ($unit === null || $stock === null) {
            throw new BusinessRuleViolation('Unité d’achat inconnue.');
        }
        if ($unit->base_code !== $stock->base_code) {
            throw new BusinessRuleViolation('Cette unité d’achat ne se convertit pas dans l’unité de stock de la matière.');
        }

        return $unit->id;
    }

    /**
     * Valeurs lisibles pour l'audit et l'outbox (ids binaires en texte).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function printable(array $values): array
    {
        foreach (['category_id', 'purchase_unit_id'] as $key) {
            if (isset($values[$key]) && is_string($values[$key])) {
                $values[$key] = Id::fromBytes($values[$key]);
            }
        }

        return $values;
    }
}
