<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Catalogue de démonstration (maquette-reference.md §4 et §5) : unités et
 * conditionnements, catégories, 12 matières premières (unité d'achat, minimum,
 * coût de référence = CMP de la maquette), 16 produits finis (prix détail et gros),
 * fiches techniques R-BOUL-01 (EPS), R-VIEN-01 (croissant), R-YAO-01 (yaourt vanille).
 *
 * Idempotent : une donnée déjà présente (même code d'unité, nom de catégorie,
 * SKU, prix ou coût en cours, code de fiche) est conservée telle quelle.
 * Les stocks initiaux sont créés par le DemoSeeder d'Inventory, par des mouvements.
 */
final class DemoSeeder extends Seeder
{
    /** code => [libellé, unité de base, facteur vers la base, court, pluriel] */
    public const UNITS = [
        'kg' => ['Kilogramme', 'g', '1000', 'kg', 'kg'],
        'g' => ['Gramme', 'g', '1', 'g', 'g'],
        'L' => ['Litre', 'mL', '1000', 'L', 'L'],
        'mL' => ['Millilitre', 'mL', '1', 'ml', 'ml'],
        'pc' => ['Pièce', 'pc', '1', 'unité', 'unités'],
        // Unités d'achat (conditionnements) : converties par leur facteur vers la base.
        'SAC50' => ['Sac de 50 kg', 'g', '50000', 'sac', 'sacs'],
        'SAC25' => ['Sac de 25 kg', 'g', '25000', 'sac', 'sacs'],
        'CRT-LEV' => ['Carton de 10 sachets de 500 g', 'g', '5000', 'carton', 'cartons'],
        'CRT25KG' => ['Carton de 25 kg', 'g', '25000', 'carton', 'cartons'],
        'CRT10KG' => ['Carton de 10 kg', 'g', '10000', 'carton', 'cartons'],
        'PLT30' => ['Plateau de 30', 'pc', '30', 'plateau', 'plateaux'],
        'BLOC20' => ['Bloc de 20 kg', 'g', '20000', 'bloc', 'blocs'],
        'L-KG' => ['Litre / kg', 'mL', '1000', 'litre', 'litres'],
        'CRT1000' => ['Carton de 1 000', 'pc', '1000', 'carton', 'cartons'],
        'CRT500' => ['Carton de 500', 'pc', '500', 'carton', 'cartons'],
        'PQT100' => ['Paquet de 100', 'pc', '100', 'paquet', 'paquets'],
    ];

    /** nom => type */
    public const CATEGORIES = [
        'Boulangerie' => 'finished',
        'Viennoiserie' => 'finished',
        'Pâtisserie' => 'finished',
        'Yaourt' => 'finished',
        'Glace' => 'finished',
        'Matières premières' => 'raw',
    ];

    /** sku => [nom, unité de stock, unité d'achat, minimum (unité de stock), coût de référence FCFA / unité d'achat] */
    public const RAW_MATERIALS = [
        'MP-01' => ['Farine de blé type 55', 'kg', 'SAC50', '500', 28500],
        'MP-02' => ['Levure boulangère', 'kg', 'CRT-LEV', '20', 9000],
        'MP-03' => ['Sel alimentaire', 'kg', 'SAC25', '50', 8000],
        'MP-04' => ['Sucre en poudre', 'kg', 'SAC50', '150', 32000],
        'MP-05' => ['Lait en poudre', 'kg', 'CRT25KG', '50', 72000],
        'MP-06' => ['Œufs frais', 'pc', 'PLT30', '300', 3600],
        'MP-07' => ['Margarine / beurre', 'kg', 'CRT10KG', '30', 18000],
        'MP-08' => ['Glace (eau glacée)', 'kg', 'BLOC20', '100', 1000],
        'MP-09' => ['Arôme vanille / cacao', 'L', 'L-KG', '2', 6500],
        'MP-10' => ['Pots yaourt 125 ml + opercules', 'pc', 'CRT1000', '1000', 25000],
        'MP-11' => ['Cônes et pots glace', 'pc', 'CRT500', '500', 17500],
        'MP-12' => ['Sachets papier pain', 'pc', 'PQT100', '1000', 2000],
    ];

    /** sku => [nom, catégorie, format, grammage, prix détail, prix gros, fiche technique] */
    public const FINISHED_PRODUCTS = [
        'PF-01' => ['Pain standard', 'Boulangerie', '150 g', '150', 150, 130, 'R-BOUL-01'],
        'PF-02' => ['Pain standard', 'Boulangerie', '100 g', '100', 100, 85, 'R-BOUL-01'],
        'PF-03' => ['Pain standard', 'Boulangerie', '50 g', '50', 50, 45, 'R-BOUL-01'],
        'PF-04' => ['Pain découpé', 'Boulangerie', '115 g', '115', 115, 100, 'R-BOUL-01'],
        'PF-05' => ['Croissant', 'Viennoiserie', '70 g', '70', 350, 300, 'R-VIEN-01'],
        'PF-06' => ['Pain au chocolat', 'Viennoiserie', '80 g', '80', 400, 350, null],
        'PF-07' => ['Éclair vanille', 'Pâtisserie', 'pièce', null, 500, 420, null],
        'PF-08' => ['Beignet sucré', 'Pâtisserie', 'pièce', null, 150, 120, null],
        'PF-09' => ['Gâteau moyen 20 cm', 'Pâtisserie', 'pièce', null, 15000, null, null],
        'PF-10' => ['Gâteau 2 étages', 'Pâtisserie', 'pièce', null, 25000, null, null],
        'PF-11' => ['Yaourt vanille', 'Yaourt', 'pot 125 ml', null, 200, 170, 'R-YAO-01'],
        'PF-12' => ['Yaourt nature', 'Yaourt', 'pot 125 ml', null, 175, 150, null],
        'PF-13' => ['Yaourt grand format', 'Yaourt', 'pot 500 ml', null, 750, 650, null],
        'PF-14' => ['Crème glacée cornet', 'Glace', 'cornet 100 ml', null, 300, 250, null],
        'PF-15' => ['Crème glacée pot', 'Glace', 'pot 125 ml', null, 500, 430, null],
        'PF-16' => ['Crème glacée bac familial', 'Glace', '1 L', null, 3000, 2600, null],
    ];

    /**
     * code => [nom, type, unité de production, pièces attendues | poids de pâte (g), [sku => [quantité, unité]]]
     * R-BOUL-01 : 80 kg de pâte par sac de farine, soit 547,9 EPS de 146 g (RG-01 : au moins 400).
     */
    public const RECIPES = [
        'R-BOUL-01' => ['Pain standard (EPS)', 'eps', '1 sac de farine (50 kg)', '80000', [
            'MP-01' => ['1', 'SAC50'], 'MP-02' => ['0.5', 'kg'], 'MP-03' => ['1', 'kg'], 'MP-04' => ['0.5', 'kg'], 'MP-08' => ['10', 'kg'],
        ]],
        'R-VIEN-01' => ['Pâte feuilletée : croissant', 'standard', '1 fournée (10 kg de farine)', '150', [
            'MP-01' => ['10', 'kg'], 'MP-07' => ['5', 'kg'], 'MP-04' => ['1', 'kg'], 'MP-06' => ['30', 'pc'],
            'MP-02' => ['0.3', 'kg'], 'MP-03' => ['0.2', 'kg'], 'MP-05' => ['0.5', 'kg'],
        ]],
        'R-YAO-01' => ['Yaourt vanille', 'standard', '1 cuve (100 pots)', '100', [
            'MP-05' => ['1.5', 'kg'], 'MP-04' => ['1', 'kg'], 'MP-09' => ['0.05', 'L'], 'MP-10' => ['100', 'pc'],
        ]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $now = now('UTC');
            $common = ['version' => 1, 'created_at' => $now, 'updated_at' => $now];

            foreach (self::UNITS as $code => [$label, $base, $factor, $short, $plural]) {
                $id = $this->existingId(DB::table('units')->where('code', $code));
                if ($id === null) {
                    DB::table('units')->insert(['id' => Id::toBytes(Id::generate()), 'code' => $code, 'label' => $label,
                        'base_code' => $base, 'factor_to_base' => $factor, 'short_label' => $short, 'short_plural' => $plural] + $common);
                } else {
                    DB::table('units')->where('id', $id)->whereNull('short_label')->update(['short_label' => $short, 'short_plural' => $plural]);
                }
            }

            foreach (self::CATEGORIES as $name => $kind) {
                if ($this->existingId($this->categoryQuery($name)) === null) {
                    DB::table('product_categories')->insert(['id' => Id::toBytes(Id::generate()), 'name' => $name, 'kind' => $kind] + $common);
                }
            }

            foreach (self::RAW_MATERIALS as $sku => [$name, $unit, $purchaseUnit, $minimum, $cost]) {
                $id = $this->product($sku, [
                    'name' => $name, 'type' => 'raw', 'category_id' => $this->categoryId('Matières premières'),
                    'stock_unit_id' => $this->unitId($unit), 'purchase_unit_id' => $this->unitId($purchaseUnit),
                    'alert_threshold' => $minimum,
                ], $common);
                if (! DB::table('product_costs')->where('product_id', $id)->whereNull('valid_to')->exists()) {
                    DB::table('product_costs')->insert(['id' => Id::toBytes(Id::generate()), 'product_id' => $id, 'amount' => $cost, 'valid_from' => $now] + $common);
                }
            }

            foreach (self::RECIPES as $code => [$name, $kind, $batch, $yield, $lines]) {
                $this->recipe($code, $name, $kind, $batch, $yield, $lines, $common);
            }

            foreach (self::FINISHED_PRODUCTS as $sku => [$name, $category, $format, $weight, $retail, $wholesale, $recipe]) {
                $id = $this->product($sku, [
                    'name' => $name, 'type' => 'finished', 'category_id' => $this->categoryId($category),
                    'stock_unit_id' => $this->unitId('pc'), 'format' => $format, 'unit_weight_grams' => $weight,
                    'recipe_code' => $recipe, 'alert_threshold' => '0',
                ], $common);
                foreach (['retail' => $retail, 'wholesale' => $wholesale] as $type => $amount) {
                    $exists = DB::table('product_prices')->where('product_id', $id)->where('price_type', $type)->whereNull('site_id')->exists();
                    if ($amount !== null && ! $exists) {
                        DB::table('product_prices')->insert(['id' => Id::toBytes(Id::generate()), 'product_id' => $id, 'price_type' => $type,
                            'site_id' => null, 'amount' => $amount, 'valid_from' => $now] + $common);
                    }
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $common
     * @return string id binaire du produit
     */
    private function product(string $sku, array $values, array $common): string
    {
        $existing = $this->existingId(DB::table('products')->where('sku', $sku));
        if ($existing !== null) {
            return $existing;
        }
        $id = Id::toBytes(Id::generate());
        DB::table('products')->insert(['id' => $id, 'sku' => $sku, 'allow_negative_stock' => false] + $values + $common);

        return $id;
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $lines
     * @param  array<string, mixed>  $common
     */
    private function recipe(string $code, string $name, string $kind, string $batch, string $yield, array $lines, array $common): void
    {
        if (DB::table('recipes')->where('code', $code)->exists()) {
            return;
        }
        $id = Id::toBytes(Id::generate());
        DB::table('recipes')->insert([
            'id' => $id, 'code' => $code, 'revision' => 1, 'name' => $name, 'kind' => $kind, 'batch_label' => $batch,
            'dough_weight_grams' => $kind === 'eps' ? $yield : null, 'product_id' => null,
            'yield_quantity' => $kind === 'eps' ? Decimal::round(Decimal::div($yield, '146'), 3) : $yield, 'yield_unit_id' => $this->unitId('pc'),
            'is_active' => true,
        ] + $common);
        $position = 0;
        foreach ($lines as $sku => [$quantity, $unit]) {
            DB::table('recipe_lines')->insert([
                'id' => Id::toBytes(Id::generate()), 'recipe_id' => $id,
                'ingredient_id' => $this->existingId(DB::table('products')->where('sku', $sku)) ?? throw new LogicException("Matière {$sku} absente."),
                'quantity' => $quantity, 'unit_id' => $this->unitId($unit), 'position' => $position++,
            ] + $common);
        }
    }

    private function unitId(string $code): string
    {
        return $this->existingId(DB::table('units')->where('code', $code))
            ?? throw new LogicException("Unité {$code} absente.");
    }

    private function categoryId(string $name): string
    {
        return $this->existingId($this->categoryQuery($name))
            ?? throw new LogicException("Catégorie {$name} absente.");
    }

    private function categoryQuery(string $name): Builder
    {
        return DB::table('product_categories')->where('name', $name)->whereNull('deleted_at');
    }

    /** Id binaire de la première ligne trouvée, ou null. */
    private function existingId(Builder $query): ?string
    {
        $id = $query->value('id');

        return is_string($id) ? $id : null;
    }
}
