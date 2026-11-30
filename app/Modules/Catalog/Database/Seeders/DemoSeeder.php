<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Shared\Domain\Id;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Catalogue de démonstration : unités, catégories, matières premières,
 * produits finis et prix enseigne (F CFA). Idempotent : une donnée déjà
 * présente (même code, même nom ou même SKU) est conservée telle quelle.
 *
 * Les entrepôts de démonstration appartiennent au module Inventory :
 * voir App\Modules\Inventory\Database\Seeders\DemoSeeder, et
 * Database\Seeders\DemoSeeder qui enchaîne les deux.
 */
final class DemoSeeder extends Seeder
{
    /** code => [libellé, unité de base, facteur vers la base] */
    private const UNITS = [
        'kg' => ['Kilogramme', 'g', '1000.000'],
        'g' => ['Gramme', 'g', '1.000'],
        'L' => ['Litre', 'mL', '1000.000'],
        'pc' => ['Pièce', 'pc', '1.000'],
    ];

    /** nom => type */
    private const CATEGORIES = [
        'Pains' => 'finished',
        'Viennoiseries' => 'finished',
        'Matières premières' => 'raw',
    ];

    /** sku => [nom, catégorie, unité de stock, seuil d'alerte] */
    private const RAW_MATERIALS = [
        'MP-FARINE-T55' => ['Farine T55', 'Matières premières', 'kg', '50'],
        'MP-SUCRE' => ['Sucre', 'Matières premières', 'kg', '10'],
        'MP-BEURRE' => ['Beurre', 'Matières premières', 'kg', '5'],
        'MP-LEVURE' => ['Levure boulangère', 'Matières premières', 'g', '500'],
        'MP-SEL' => ['Sel', 'Matières premières', 'kg', '2'],
    ];

    /** sku => [nom, catégorie, unité de stock, prix enseigne en F CFA] */
    private const FINISHED_PRODUCTS = [
        'PF-BAGUETTE' => ['Baguette', 'Pains', 'pc', 250],
        'PF-PAIN-DE-MIE' => ['Pain de mie', 'Pains', 'pc', 1000],
        'PF-CROISSANT' => ['Croissant', 'Viennoiseries', 'pc', 400],
        'PF-PAIN-AU-CHOCOLAT' => ['Pain au chocolat', 'Viennoiseries', 'pc', 500],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $now = now('UTC');
            $common = ['version' => 1, 'created_at' => $now, 'updated_at' => $now];

            foreach (self::UNITS as $code => [$label, $base, $factor]) {
                if ($this->existingId(DB::table('units')->where('code', $code)) === null) {
                    DB::table('units')->insert(['id' => Id::toBytes(Id::generate()), 'code' => $code, 'label' => $label,
                        'base_code' => $base, 'factor_to_base' => $factor] + $common);
                }
            }

            foreach (self::CATEGORIES as $name => $kind) {
                if ($this->existingId($this->categoryQuery($name)) === null) {
                    DB::table('product_categories')->insert(['id' => Id::toBytes(Id::generate()), 'name' => $name, 'kind' => $kind] + $common);
                }
            }

            foreach (self::RAW_MATERIALS as $sku => [$name, $category, $unit, $threshold]) {
                $this->product($sku, $name, 'raw', $this->categoryId($category), $this->unitId($unit), $threshold, $common);
            }

            foreach (self::FINISHED_PRODUCTS as $sku => [$name, $category, $unit, $price]) {
                $productId = $this->product($sku, $name, 'finished', $this->categoryId($category), $this->unitId($unit), '0', $common);

                $hasPrice = DB::table('product_prices')->where('product_id', $productId)->whereNull('site_id')->exists();
                if (! $hasPrice) {
                    DB::table('product_prices')->insert([
                        'id' => Id::toBytes(Id::generate()), 'product_id' => $productId, 'site_id' => null,
                        'amount' => $price, 'valid_from' => $now,
                    ] + $common);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $common
     * @return string id binaire du produit
     */
    private function product(string $sku, string $name, string $type, string $categoryId, string $unitId, string $threshold, array $common): string
    {
        $existing = $this->existingId(DB::table('products')->where('sku', $sku));
        if ($existing !== null) {
            return $existing;
        }

        $id = Id::toBytes(Id::generate());
        DB::table('products')->insert([
            'id' => $id, 'sku' => $sku, 'name' => $name, 'type' => $type,
            'category_id' => $categoryId, 'stock_unit_id' => $unitId,
            'alert_threshold' => $threshold, 'allow_negative_stock' => false,
        ] + $common);

        return $id;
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
