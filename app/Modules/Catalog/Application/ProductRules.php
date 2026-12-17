<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Application\Data\ProductSheet;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\Quantity;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/** Contrôles communs à la création et à la modification d'un produit. */
final class ProductRules
{
    public function __construct(private readonly CodeGenerator $codes) {}

    /**
     * Colonnes de la fiche, validées. À appeler dans la transaction de l'Action :
     * un nouveau conditionnement est créé au passage.
     *
     * @return array<string, mixed>
     */
    public function values(string $actorId, ProductSheet $sheet, string $type, string $stockUnitId): array
    {
        $name = trim($sheet->name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le nom est obligatoire (255 caractères au plus).');
        }
        $minimum = $this->quantity($sheet->minimum);
        if ($minimum->isNegative()) {
            throw new BusinessRuleViolation('Le stock minimum ne peut pas être négatif.');
        }
        $weight = $sheet->unitWeightGrams === null ? null : $this->quantity($sheet->unitWeightGrams);
        if ($weight !== null && ! $weight->isPositive()) {
            throw new BusinessRuleViolation('Le grammage doit être positif.');
        }

        if ($sheet->shelfLifeDays !== null && $sheet->shelfLifeDays < 0) {
            throw new BusinessRuleViolation('La durée de conservation ne peut pas être négative.');
        }

        $values = [
            'name' => $name,
            'description' => $sheet->description === null ? null : trim($sheet->description),
            'category_id' => $this->category($sheet->categoryId, $type),
            'purchase_unit_id' => $this->purchaseUnit($actorId, $sheet, $stockUnitId),
            'alert_threshold' => $minimum->toDecimal(),
            'is_perishable' => $sheet->isPerishable,
            'shelf_life_days' => $sheet->isPerishable ? $sheet->shelfLifeDays : null,
            'is_flour' => $type === 'raw' && $sheet->isFlour,
            'locations' => json_encode($this->locations($sheet), JSON_THROW_ON_ERROR),
            'main_location' => $sheet->mainLocation,
        ];
        if ($sheet->photoPath !== null) {
            $values['photo_path'] = $sheet->photoPath;
        }
        if ($type === 'finished') {
            $values += [
                'format' => $sheet->format === null ? null : mb_substr(trim($sheet->format), 0, 30),
                'unit_weight_grams' => $weight?->toDecimal(),
                'recipe_code' => $this->recipeCode($sheet->recipeCode),
            ];
        }

        return $values;
    }

    /** @return list<string> emplacements autorisés, dans l'ordre de StockLocation */
    private function locations(ProductSheet $sheet): array
    {
        if ($sheet->locations === [] || array_diff($sheet->locations, StockLocation::values()) !== []) {
            throw new BusinessRuleViolation('Choisir au moins un emplacement autorisé parmi ceux des sites.');
        }
        if (! in_array($sheet->mainLocation, $sheet->locations, true)) {
            throw new BusinessRuleViolation('L’emplacement principal est obligatoire et doit faire partie des emplacements autorisés.');
        }

        return array_values(array_intersect(StockLocation::values(), $sheet->locations));
    }

    private function quantity(string $value): Quantity
    {
        try {
            return Quantity::of($value, 'x');
        } catch (InvalidArgumentException) {
            throw new BusinessRuleViolation('Quantité invalide (3 décimales au plus).');
        }
    }

    private function category(?string $categoryId, string $productType): ?string
    {
        if ($categoryId === null) {
            return null;
        }
        $category = DB::table('product_categories')->where('id', $categoryId)->whereNull('deleted_at')->first(['id', 'kind']);
        if ($category === null) {
            throw new BusinessRuleViolation('Catégorie inconnue.');
        }
        if ($category->kind !== $productType) {
            throw new BusinessRuleViolation('Cette catégorie ne correspond pas au type du produit.');
        }

        return (string) $category->id;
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

    /**
     * Unité d'achat choisie dans la liste, ou nouveau conditionnement (« carton »
     * de 12 unités de stock). Elle doit se convertir dans l'unité de stock.
     */
    private function purchaseUnit(string $actorId, ProductSheet $sheet, string $stockUnitId): ?string
    {
        $stock = DB::table('units')->where('id', $stockUnitId)->whereNull('deleted_at')->first()
            ?? throw new BusinessRuleViolation('Unité de stock inconnue.');

        if ($sheet->packagingName !== null) {
            return $this->packaging($actorId, $sheet->packagingName, (string) $sheet->packagingQuantity, $stock);
        }
        if ($sheet->purchaseUnitId === null) {
            return null;
        }
        $unit = DB::table('units')->where('id', $sheet->purchaseUnitId)->whereNull('deleted_at')->first(['id', 'base_code'])
            ?? throw new BusinessRuleViolation('Unité d’achat inconnue.');
        if ($unit->base_code !== $stock->base_code) {
            throw new BusinessRuleViolation('Cette unité d’achat ne se convertit pas dans l’unité de stock du produit.');
        }

        return (string) $unit->id;
    }

    private function packaging(string $actorId, string $name, string $quantity, stdClass $stock): string
    {
        $name = mb_strtolower(trim($name));
        $perPack = $this->quantity($quantity);
        if ($name === '' || mb_strlen($name) > 20 || ! $perPack->isPositive()) {
            throw new BusinessRuleViolation('Conditionnement invalide : un nom (ex. carton) et une quantité positive.');
        }
        $count = str_replace('.', ',', Decimal::trim($perPack->toDecimal()));
        $label = mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1)." de {$count} ".($stock->short_plural ?? $stock->code);
        $factor = Decimal::round(Decimal::mul($perPack->toDecimal(), (string) $stock->factor_to_base), 3);

        $existing = DB::table('units')->where('label', $label)->where('base_code', $stock->base_code)
            ->where('factor_to_base', $factor)->whereNull('deleted_at')->value('id');
        if ($existing !== null) {
            return (string) $existing;
        }

        $id = Id::generate();
        $now = now('UTC');
        DB::table('units')->insert([
            'id' => $id, 'code' => $this->codes->packaging(), 'label' => $label, 'base_code' => $stock->base_code,
            'factor_to_base' => $factor, 'short_label' => $name, 'short_plural' => self::plural($name),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now, 'created_by' => $actorId,
        ]);

        return $id;
    }

    private static function plural(string $name): string
    {
        return match (true) {
            preg_match('/[sxz]$/u', $name) === 1 => $name,
            str_ends_with($name, 'au') => $name.'x',
            default => $name.'s',
        };
    }
}
