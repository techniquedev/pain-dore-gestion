<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Catalogue de démonstration (maquette-reference.md §4 et §5) : unités et
 * conditionnements, catégories, 12 matières premières (unité d'achat, minimum,
 * coût de référence = CMP de la maquette), 16 produits finis (prix détail et gros),
 * fiches techniques REC-0001 (EPS), REC-0002 (croissant), REC-0003 (yaourt vanille).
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

    /** nom => type ; codes CAT-0001… dans cet ordre */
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
        'MP-0001' => ['Farine de blé type 55', 'kg', 'SAC50', '500', 28500],
        'MP-0002' => ['Levure boulangère', 'kg', 'CRT-LEV', '20', 9000],
        'MP-0003' => ['Sel alimentaire', 'kg', 'SAC25', '50', 8000],
        'MP-0004' => ['Sucre en poudre', 'kg', 'SAC50', '150', 32000],
        'MP-0005' => ['Lait en poudre', 'kg', 'CRT25KG', '50', 72000],
        'MP-0006' => ['Œufs frais', 'pc', 'PLT30', '300', 3600],
        'MP-0007' => ['Margarine / beurre', 'kg', 'CRT10KG', '30', 18000],
        'MP-0008' => ['Glace (eau glacée)', 'kg', 'BLOC20', '100', 1000],
        'MP-0009' => ['Arôme vanille / cacao', 'L', 'L-KG', '2', 6500],
        'MP-0010' => ['Pots yaourt 125 ml + opercules', 'pc', 'CRT1000', '1000', 25000],
        'MP-0011' => ['Cônes et pots glace', 'pc', 'CRT500', '500', 17500],
        'MP-0012' => ['Sachets papier pain', 'pc', 'PQT100', '1000', 2000],
    ];

    /** Lot et DLC demandés à la réception : levure, œufs, margarine. Les produits finis le sont tous. */
    public const PERISHABLE_MATERIALS = ['MP-0002', 'MP-0006', 'MP-0007'];

    /**
     * Emplacements autorisés, le principal en premier (retours cliente du 15/12) : l'arôme va partout,
     * la levure seulement en Boulangerie-Pâtisserie. Les matières absentes d'ici suivent la levure.
     */
    public const MATERIAL_LOCATIONS = [
        'MP-0004' => ['bakery_pastry', 'grocery', 'dairy'],
        'MP-0005' => ['bakery_pastry', 'dairy'],
        'MP-0009' => ['bakery_pastry', 'grocery', 'dairy'],
        'MP-0010' => ['dairy'],
        'MP-0011' => ['dairy'],
    ];

    /** Produits finis vendus ailleurs que dans l'emplacement de leur catégorie : le pain découpé, aussi en Alimentation générale. */
    public const FINISHED_LOCATIONS = ['PF-0004' => ['bakery_pastry', 'grocery']];

    /** Ateliers des catégories ; les autres se font en pâtisserie. */
    public const LINES = ['Boulangerie' => 'bakery', 'Yaourt' => 'dairy', 'Glace' => 'dairy'];

    /** catégorie => durée de conservation en jours (valeurs de démonstration, à confirmer) */
    public const SHELF_LIFE = ['Boulangerie' => 2, 'Viennoiserie' => 2, 'Pâtisserie' => 3, 'Yaourt' => 21, 'Glace' => 180];

    /** sku => [nom, catégorie, format, grammage, prix détail, prix gros, fiche technique] */
    public const FINISHED_PRODUCTS = [
        'PF-0001' => ['Pain standard', 'Boulangerie', '150 g', '150', 150, 130, 'REC-0001'],
        'PF-0002' => ['Pain standard', 'Boulangerie', '100 g', '100', 100, 85, 'REC-0001'],
        'PF-0003' => ['Pain standard', 'Boulangerie', '50 g', '50', 50, 45, 'REC-0001'],
        'PF-0004' => ['Pain découpé', 'Boulangerie', '115 g', '115', 115, 100, 'REC-0001'],
        'PF-0005' => ['Croissant', 'Viennoiserie', '70 g', '70', 350, 300, 'REC-0002'],
        'PF-0006' => ['Pain au chocolat', 'Viennoiserie', '80 g', '80', 400, 350, null],
        'PF-0007' => ['Éclair vanille', 'Pâtisserie', 'pièce', null, 500, 420, null],
        'PF-0008' => ['Beignet sucré', 'Pâtisserie', 'pièce', null, 150, 120, null],
        'PF-0009' => ['Gâteau moyen 20 cm', 'Pâtisserie', 'pièce', null, 15000, null, null],
        'PF-0010' => ['Gâteau 2 étages', 'Pâtisserie', 'pièce', null, 25000, null, null],
        'PF-0011' => ['Yaourt vanille', 'Yaourt', 'pot 125 ml', null, 200, 170, 'REC-0003'],
        'PF-0012' => ['Yaourt nature', 'Yaourt', 'pot 125 ml', null, 175, 150, null],
        'PF-0013' => ['Yaourt grand format', 'Yaourt', 'pot 500 ml', null, 750, 650, null],
        'PF-0014' => ['Crème glacée cornet', 'Glace', 'cornet 100 ml', null, 300, 250, null],
        'PF-0015' => ['Crème glacée pot', 'Glace', 'pot 125 ml', null, 500, 430, null],
        'PF-0016' => ['Crème glacée bac familial', 'Glace', '1 L', null, 3000, 2600, null],
    ];

    /**
     * code => [nom, type, unité de production, pièces attendues | poids de pâte (g), [sku => [quantité, unité]]]
     * REC-0001 : 80 kg de pâte par sac de farine, soit 547,9 EPS de 146 g (RG-01 : au moins 400).
     */
    public const RECIPES = [
        'REC-0001' => ['Pain standard (EPS)', 'eps', '1 sac de farine (50 kg)', '80000', [
            'MP-0001' => ['1', 'SAC50'], 'MP-0002' => ['0.5', 'kg'], 'MP-0003' => ['1', 'kg'], 'MP-0004' => ['0.5', 'kg'], 'MP-0008' => ['10', 'kg'],
        ]],
        'REC-0002' => ['Pâte feuilletée : croissant', 'standard', '1 fournée (10 kg de farine)', '150', [
            'MP-0001' => ['10', 'kg'], 'MP-0007' => ['5', 'kg'], 'MP-0004' => ['1', 'kg'], 'MP-0006' => ['30', 'pc'],
            'MP-0002' => ['0.3', 'kg'], 'MP-0003' => ['0.2', 'kg'], 'MP-0005' => ['0.5', 'kg'],
        ]],
        'REC-0003' => ['Yaourt vanille', 'standard', '1 cuve (100 pots)', '100', [
            'MP-0005' => ['1.5', 'kg'], 'MP-0004' => ['1', 'kg'], 'MP-0009' => ['0.05', 'L'], 'MP-0010' => ['100', 'pc'],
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
                    DB::table('units')->insert(['id' => Id::generate(), 'code' => $code, 'label' => $label,
                        'base_code' => $base, 'factor_to_base' => $factor, 'short_label' => $short, 'short_plural' => $plural] + $common);
                } else {
                    DB::table('units')->where('id', $id)->whereNull('short_label')->update(['short_label' => $short, 'short_plural' => $plural]);
                }
            }

            foreach (array_keys(self::CATEGORIES) as $i => $name) {
                if ($this->existingId($this->categoryQuery($name)) === null) {
                    DB::table('product_categories')->insert(['id' => Id::generate(), 'code' => CodeGenerator::CATEGORY.sprintf('%04d', $i + 1),
                        'name' => $name, 'kind' => self::CATEGORIES[$name], 'production_line' => self::LINES[$name] ?? 'pastry',
                        'default_locations' => (self::LINES[$name] ?? null) === 'dairy' ? '["dairy"]' : '["bakery_pastry"]'] + $common);
                }
            }
            CodeGenerator::reserve(CodeGenerator::CATEGORY, count(self::CATEGORIES));
            CodeGenerator::reserve(CodeGenerator::RAW_MATERIAL, count(self::RAW_MATERIALS));
            CodeGenerator::reserve(CodeGenerator::FINISHED_PRODUCT, count(self::FINISHED_PRODUCTS));
            CodeGenerator::reserve(CodeGenerator::RECIPE, count(self::RECIPES));

            foreach (self::RAW_MATERIALS as $sku => [$name, $unit, $purchaseUnit, $minimum, $cost]) {
                $id = $this->product($sku, [
                    'name' => $name, 'type' => 'raw', 'category_id' => $this->categoryId('Matières premières'),
                    'stock_unit_id' => $this->unitId($unit), 'purchase_unit_id' => $this->unitId($purchaseUnit),
                    'alert_threshold' => $minimum, 'is_perishable' => in_array($sku, self::PERISHABLE_MATERIALS, true),
                    'is_flour' => $sku === 'MP-0001',
                ] + $this->locations(self::MATERIAL_LOCATIONS[$sku] ?? ['bakery_pastry']), $common);
                if (! DB::table('product_costs')->where('product_id', $id)->whereNull('valid_to')->exists()) {
                    DB::table('product_costs')->insert(['id' => Id::generate(), 'product_id' => $id, 'amount' => $cost, 'valid_from' => $now] + $common);
                }
            }

            foreach (self::RECIPES as $code => [$name, $kind, $batch, $yield, $lines]) {
                $this->recipe($code, $name, $kind, $batch, $yield, $lines, $common);
            }

            foreach (self::FINISHED_PRODUCTS as $sku => [$name, $category, $format, $weight, $retail, $wholesale, $recipe]) {
                $id = $this->product($sku, [
                    'name' => $name, 'type' => 'finished', 'category_id' => $this->categoryId($category),
                    'stock_unit_id' => $this->unitId('pc'), 'format' => $format, 'unit_weight_grams' => $weight,
                    'recipe_code' => $recipe, 'alert_threshold' => '0', 'is_perishable' => true,
                    'shelf_life_days' => self::SHELF_LIFE[$category],
                    // Yaourts et glaces : aussi autorisés en Boulangerie-Pâtisserie (à confirmer par la cliente).
                ] + $this->locations(self::FINISHED_LOCATIONS[$sku]
                    ?? ((self::LINES[$category] ?? 'pastry') === 'dairy' ? ['dairy', 'bakery_pastry'] : ['bakery_pastry'])), $common);
                DB::table('products')->where('id', $id)->whereNull('shelf_life_days')->update(['shelf_life_days' => self::SHELF_LIFE[$category]]);
                foreach (['retail' => $retail, 'wholesale' => $wholesale] as $type => $amount) {
                    $exists = DB::table('product_prices')->where('product_id', $id)->where('price_type', $type)->whereNull('site_id')->exists();
                    if ($amount !== null && ! $exists) {
                        DB::table('product_prices')->insert(['id' => Id::generate(), 'product_id' => $id, 'price_type' => $type,
                            'site_id' => null, 'amount' => $amount, 'valid_from' => $now] + $common);
                    }
                }
            }
        });
    }

    /**
     * @param  list<string>  $locations  le principal en premier
     * @return array{locations: string, main_location: string}
     */
    private function locations(array $locations): array
    {
        return [
            'locations' => json_encode(array_values(array_intersect(StockLocation::values(), $locations)), JSON_THROW_ON_ERROR),
            'main_location' => $locations[0],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $common
     * @return string id du produit
     */
    private function product(string $sku, array $values, array $common): string
    {
        $existing = $this->existingId(DB::table('products')->where('sku', $sku));
        if ($existing !== null) {
            return $existing;
        }
        $id = Id::generate();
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
        $id = Id::generate();
        DB::table('recipes')->insert([
            'id' => $id, 'code' => $code, 'revision' => 1, 'name' => $name, 'kind' => $kind, 'batch_label' => $batch,
            'dough_weight_grams' => $kind === 'eps' ? $yield : null, 'product_id' => null,
            'yield_quantity' => $kind === 'eps' ? Decimal::round(Decimal::div($yield, '146'), 3) : $yield, 'yield_unit_id' => $this->unitId('pc'),
            'is_active' => true,
        ] + $common);
        $position = 0;
        foreach ($lines as $sku => [$quantity, $unit]) {
            DB::table('recipe_lines')->insert([
                'id' => Id::generate(), 'recipe_id' => $id,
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

    /** Id de la première ligne trouvée, ou null. */
    private function existingId(Builder $query): ?string
    {
        $id = $query->value('id');

        return is_string($id) ? $id : null;
    }
}
