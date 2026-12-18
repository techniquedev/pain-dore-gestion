<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\RecipeCost;
use App\Modules\Shared\Domain\Decimal;
use App\Modules\Shared\Domain\Id;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lectures du catalogue pour les écrans (aucune écriture). Le coût de revient
 * est calculé à chaque lecture depuis la dernière version de la fiche et les
 * coûts de référence en cours : il suit tout changement de coût (US-13 crit. 3).
 */
final class CatalogQueries
{
    /** @var array<string, array<string, mixed>|null>|null */
    private ?array $recipeCache = null;

    /** @return list<array{id: string, code: string, label: string, base_code: string, factor_to_base: string, short_label: string|null, short_plural: string|null}> */
    public function units(): array
    {
        return array_values(DB::table('units')->whereNull('deleted_at')->orderBy('base_code')->orderBy('factor_to_base')->get()
            ->map(fn (object $u) => [
                'id' => (string) $u->id, 'code' => (string) $u->code, 'label' => (string) $u->label,
                'base_code' => (string) $u->base_code, 'factor_to_base' => Decimal::trim((string) $u->factor_to_base),
                'short_label' => $u->short_label === null ? null : (string) $u->short_label,
                'short_plural' => $u->short_plural === null ? null : (string) $u->short_plural,
            ])->all());
    }

    /** @return list<array{id: string, code: string, name: string, kind: string, default_locations: list<string>}> */
    public function categories(?string $kind = null): array
    {
        return array_values(DB::table('product_categories')->whereNull('deleted_at')
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->orderBy('name')->get(['id', 'code', 'name', 'kind', 'default_locations'])
            ->map(fn (object $c) => ['id' => (string) $c->id, 'code' => (string) $c->code, 'name' => (string) $c->name, 'kind' => (string) $c->kind,
                'default_locations' => json_decode((string) $c->default_locations, true, 4, JSON_THROW_ON_ERROR)])->all());
    }

    /**
     * Produits finis : prix détail et gros en cours, fiche technique, coût de revient.
     *
     * @return list<array<string, mixed>>
     */
    public function finishedProducts(): array
    {
        $prices = $this->currentPrices();

        return array_values($this->productRows('finished')->map(function (object $p) use ($prices) {
            $id = (string) $p->id;
            $recipe = $p->recipe_code === null ? null : $this->currentRecipe((string) $p->recipe_code);

            return [
                ...$this->sheet($p),
                'format' => $p->format === null ? null : (string) $p->format,
                'unit_weight_grams' => $p->unit_weight_grams === null ? null : Decimal::trim((string) $p->unit_weight_grams),
                'retail_price' => $prices[$id]['retail'] ?? null,
                'wholesale_price' => $prices[$id]['wholesale'] ?? null,
                'recipe_code' => $p->recipe_code === null ? null : (string) $p->recipe_code,
                'recipe_label' => $recipe === null ? null : $recipe['code'].($recipe['kind'] === 'eps' ? ' (EPS)' : '').' · '.$recipe['name'],
                'cost' => $recipe === null ? null : $this->costPerPiece($recipe, $p->unit_weight_grams === null ? null : (string) $p->unit_weight_grams),
            ];
        })->all());
    }

    /**
     * Matières premières : unités, minimum, coût de référence en cours.
     *
     * @return list<array<string, mixed>>
     */
    public function rawMaterials(): array
    {
        $costs = DB::table('product_costs')->whereNull('valid_to')->pluck('amount', 'product_id');

        return array_values($this->productRows('raw')->map(fn (object $p) => $this->sheet($p) + [
            'reference_cost' => isset($costs[$p->id]) ? (int) $costs[$p->id] : null,
        ])->all());
    }

    /**
     * Sans les articles archivés : listes et choix des écrans.
     *
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    public static function active(array $products): array
    {
        return array_values(array_filter($products, fn (array $p) => $p['is_active'] === true));
    }

    /** Chemin de la photo d'un produit sur le disque privé, ou null. */
    public function photoPath(string $productId): ?string
    {
        $path = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->value('photo_path');

        return $path === null ? null : (string) $path;
    }

    /** @return Collection<int, stdClass> */
    private function productRows(string $type): Collection
    {
        return DB::table('products as p')
            ->join('units as su', 'su.id', '=', 'p.stock_unit_id')
            ->leftJoin('units as pu', 'pu.id', '=', 'p.purchase_unit_id')
            ->leftJoin('product_categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.type', $type)->whereNull('p.deleted_at')->orderBy('p.sku')
            ->get(['p.*', 'c.name as category', 'su.code as stock_unit', 'su.label as stock_unit_label', 'su.factor_to_base as stock_factor',
                'su.short_label as stock_short', 'su.short_plural as stock_plural',
                'pu.label as purchase_unit_label', 'pu.factor_to_base as purchase_factor',
                'pu.short_label as purchase_short', 'pu.short_plural as purchase_plural']);
    }

    /** @return array<string, mixed> champs communs aux produits finis et aux matières, sans aucun montant */
    private function sheet(stdClass $p): array
    {
        $factor = $p->purchase_factor === null ? null : Decimal::trim(Decimal::div((string) $p->purchase_factor, (string) $p->stock_factor));

        return [
            'id' => (string) $p->id,
            'sku' => (string) $p->sku,
            'name' => (string) $p->name,
            'description' => $p->description === null ? null : (string) $p->description,
            'category_id' => $p->category_id === null ? null : (string) $p->category_id,
            'category' => $p->category === null ? null : (string) $p->category,
            'stock_unit' => (string) $p->stock_unit,
            'stock_unit_label' => (string) $p->stock_unit_label,
            'purchase_unit_id' => $p->purchase_unit_id === null ? null : (string) $p->purchase_unit_id,
            'purchase_unit_label' => $p->purchase_unit_label === null ? null : (string) $p->purchase_unit_label,
            'purchase_factor' => $factor,
            'minimum' => Decimal::trim((string) $p->alert_threshold),
            'minimum_purchase' => $factor === null ? null : Decimal::trim(Decimal::round(Decimal::div((string) $p->alert_threshold, $factor), 2)),
            'stock_unit_short' => (string) ($p->stock_short ?? $p->stock_unit),
            'stock_unit_plural' => (string) ($p->stock_plural ?? $p->stock_unit),
            'purchase_unit_short' => $p->purchase_short === null ? null : (string) $p->purchase_short,
            'purchase_unit_plural' => $p->purchase_plural === null ? null : (string) $p->purchase_plural,
            'is_perishable' => (bool) $p->is_perishable,
            'shelf_life_days' => $p->shelf_life_days === null ? null : (int) $p->shelf_life_days,
            'is_flour' => (bool) $p->is_flour,
            'locations' => json_decode((string) $p->locations, true, 4, JSON_THROW_ON_ERROR),
            'main_location' => (string) $p->main_location,
            'has_photo' => $p->photo_path !== null,
            'is_active' => (bool) $p->is_active,
            'version' => (int) $p->version,
        ];
    }

    /**
     * Fiche produit : informations, historique des prix (détail, gros) ou des coûts de référence.
     *
     * @return array<string, mixed>|null
     */
    public function product(string $productId): ?array
    {
        $type = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->value('type');
        if ($type === null) {
            return null;
        }
        $list = $type === 'finished' ? $this->finishedProducts() : $this->rawMaterials();
        $product = collect($list)->firstWhere('id', $productId);
        if ($product === null) {
            return null;
        }

        $history = $type === 'finished'
            ? DB::table('product_prices')->where('product_id', $productId)->whereNull('site_id')
                ->orderByDesc('valid_from')->get(['price_type', 'amount', 'valid_from', 'valid_to', 'created_by'])
            : DB::table('product_costs')->where('product_id', $productId)
                ->orderByDesc('valid_from')->get(['amount', 'valid_from', 'valid_to', 'created_by']);
        $authors = DB::table('users')->whereIn('id', $history->pluck('created_by')->filter()->all())->pluck('name', 'id');

        return $product + [
            'type' => (string) $type,
            'price_history' => array_values($history->map(fn (object $h) => [
                'price_type' => (string) ($h->price_type ?? 'reference_cost'),
                'amount' => (int) $h->amount,
                'valid_from' => self::iso($h->valid_from),
                'valid_to' => self::iso($h->valid_to),
                'author' => $h->created_by !== null && isset($authors[$h->created_by]) ? (string) $authors[$h->created_by] : null,
            ])->all()),
        ];
    }

    /** @return list<array{code: string, name: string, kind: string, revision: int}> dernières versions */
    public function recipes(): array
    {
        $codes = DB::table('recipes')->whereNotNull('code')->whereNull('deleted_at')->distinct()->orderBy('code')->pluck('code');

        return array_values($codes->map(function ($code) {
            $r = $this->currentRecipe((string) $code);

            return ['code' => (string) $code, 'name' => (string) ($r['name'] ?? ''), 'kind' => (string) ($r['kind'] ?? 'standard'), 'revision' => (int) ($r['revision'] ?? 1)];
        })->all());
    }

    /**
     * Fiche technique (une version), avec coûts et produits qui l'utilisent.
     *
     * @return array<string, mixed>|null
     */
    public function recipe(string $code, ?int $revision = null): ?array
    {
        $code = mb_strtoupper($code);
        $revisions = DB::table('recipes')->where('code', $code)->whereNull('deleted_at')->orderByDesc('revision')
            ->get(['revision', 'created_at', 'created_by']);
        if ($revisions->isEmpty()) {
            return null;
        }
        $revision ??= (int) $revisions->first()->revision;
        $recipe = $this->loadRecipe($code, $revision);
        if ($recipe === null) {
            return null;
        }
        $authors = DB::table('users')->whereIn('id', $revisions->pluck('created_by')->filter()->all())->pluck('name', 'id');

        $batchCost = $this->batchCostOf($recipe);
        $products = DB::table('products')->where('recipe_code', $code)->where('is_active', true)->whereNull('deleted_at')->orderBy('sku')
            ->get(['id', 'sku', 'name', 'format', 'unit_weight_grams']);

        return [
            'code' => $code,
            'revision' => $revision,
            'is_latest' => $revision === (int) $revisions->first()->revision,
            'name' => $recipe['name'],
            'kind' => $recipe['kind'],
            'batch_label' => $recipe['batch_label'],
            'dough_weight_grams' => $recipe['dough_weight_grams'],
            'expected_pieces' => $recipe['kind'] === 'standard' ? $recipe['yield'] : null,
            'eps' => $recipe['kind'] === 'eps' ? Decimal::trim(RecipeCost::epsCount((string) $recipe['dough_weight_grams'])) : null,
            'instructions' => $recipe['instructions'],
            'batch_cost' => $batchCost === null ? null : Decimal::toInt($batchCost),
            'lines' => array_map(fn (array $l) => array_diff_key($l, ['cost_input' => true]), $recipe['lines']),
            'products' => array_values($products->map(function (object $p) use ($recipe) {
                $weight = $p->unit_weight_grams === null ? null : (string) $p->unit_weight_grams;

                return [
                    'id' => (string) $p->id, 'sku' => (string) $p->sku, 'name' => (string) $p->name,
                    'format' => $p->format === null ? null : (string) $p->format,
                    'expected_pieces' => $recipe['kind'] === 'eps'
                        ? ($weight === null ? null : (string) RecipeCost::piecesFor((string) $recipe['dough_weight_grams'], $weight))
                        : Decimal::trim($recipe['yield']),
                    'cost' => $this->costPerPiece($recipe, $weight),
                ];
            })->all()),
            'versions' => array_values($revisions->map(fn (object $r) => [
                'revision' => (int) $r->revision,
                'created_at' => self::iso($r->created_at),
                'author' => $r->created_by !== null && isset($authors[$r->created_by]) ? (string) $authors[$r->created_by] : null,
            ])->all()),
        ];
    }

    /**
     * Coût de revient d'une pièce, ou null (matière sans coût de référence, grammage manquant).
     *
     * @param  array<string, mixed>  $recipe
     */
    private function costPerPiece(array $recipe, ?string $unitWeightGrams): ?int
    {
        $batch = $this->batchCostOf($recipe);
        if ($batch === null) {
            return null;
        }
        if ($recipe['kind'] === 'eps') {
            return $unitWeightGrams === null ? null : RecipeCost::perPieceByWeight($batch, (string) $recipe['dough_weight_grams'], $unitWeightGrams);
        }

        return RecipeCost::perPiece($batch, (string) $recipe['yield']);
    }

    /**
     * Coût d'une pièce avec la recette actuelle et des coûts de référence donnés, ou null.
     *
     * @param  array<string, int>  $costs  matière => FCFA par unité d'achat
     */
    public function costWith(string $productId, array $costs): ?int
    {
        $product = DB::table('products')->where('id', $productId)->first(['recipe_code', 'unit_weight_grams']);
        $recipe = $product === null || $product->recipe_code === null ? null : $this->currentRecipe((string) $product->recipe_code);
        if ($product === null || $recipe === null) {
            return null;
        }
        /** @var list<array{ingredient_id: string, cost_input: array<string, mixed>}> $lines */
        $lines = $recipe['lines'];
        $recipe['lines'] = array_map(
            fn (array $l) => ['cost_input' => ['reference_cost' => $costs[$l['ingredient_id']] ?? null] + $l['cost_input']], $lines,
        );

        return $this->costPerPiece($recipe, $product->unit_weight_grams === null ? null : (string) $product->unit_weight_grams);
    }

    /**
     * Matières théoriques de plusieurs produits d'après leur recette actuelle, en unité
     * de stock. Null si un produit n'a pas de recette utilisable.
     *
     * @param  array<string, int>  $pieces  produit => pièces
     * @return array<string, string>|null matière => quantité
     */
    public function recipeNeeds(array $pieces): ?array
    {
        $stockFactors = DB::table('products as p')->join('units as u', 'u.id', '=', 'p.stock_unit_id')->where('p.type', 'raw')->pluck('u.factor_to_base', 'p.id');
        $needs = [];
        foreach ($pieces as $productId => $count) {
            $product = DB::table('products')->where('id', $productId)->first(['recipe_code', 'unit_weight_grams']);
            $recipe = $product === null || $product->recipe_code === null ? null : $this->currentRecipe((string) $product->recipe_code);
            if ($product === null || $recipe === null || ($recipe['kind'] === 'eps' && $product->unit_weight_grams === null)) {
                return null;
            }
            // Nombre d'unités de production (fournée, cuve…) que représentent ces pièces.
            $batches = $recipe['kind'] === 'eps'
                ? Decimal::div(Decimal::mul($count, (string) $product->unit_weight_grams), (string) $recipe['dough_weight_grams'])
                : Decimal::div($count, (string) $recipe['yield']);
            /** @var list<array{ingredient_id: string, cost_input: array{quantity: string, unit_factor: string}}> $lines */
            $lines = $recipe['lines'];
            foreach ($lines as $line) {
                $id = $line['ingredient_id'];
                $quantity = Decimal::div(Decimal::mul($line['cost_input']['quantity'], $line['cost_input']['unit_factor']), (string) $stockFactors[$id]);
                $needs[$id] = Decimal::add($needs[$id] ?? '0', Decimal::mul($quantity, $batches));
            }
        }

        return array_map(fn (string $q) => Decimal::round($q, 3), $needs);
    }

    /**
     * Coût matières d'une unité de production, ou null.
     *
     * @param  array<string, mixed>  $recipe
     */
    private function batchCostOf(array $recipe): ?string
    {
        /** @var list<array{cost_input: array{quantity: string, unit_factor: string, purchase_factor: string, reference_cost: int|null}}> $lines */
        $lines = $recipe['lines'];

        return RecipeCost::batchCost(array_map(fn (array $l) => $l['cost_input'], $lines));
    }

    /** @return array<string, mixed>|null */
    private function currentRecipe(string $code): ?array
    {
        $this->recipeCache ??= [];
        if (! array_key_exists($code, $this->recipeCache)) {
            $revision = DB::table('recipes')->where('code', $code)->whereNull('deleted_at')->max('revision');
            $this->recipeCache[$code] = $revision === null ? null : $this->loadRecipe($code, (int) $revision);
        }

        return $this->recipeCache[$code];
    }

    /** @return array<string, mixed>|null */
    private function loadRecipe(string $code, int $revision): ?array
    {
        $recipe = DB::table('recipes')->where('code', $code)->where('revision', $revision)->whereNull('deleted_at')->first();
        if ($recipe === null) {
            return null;
        }
        $costs = DB::table('product_costs')->whereNull('valid_to')->pluck('amount', 'product_id');
        $lines = DB::table('recipe_lines as l')
            ->join('products as p', 'p.id', '=', 'l.ingredient_id')
            ->join('units as lu', 'lu.id', '=', 'l.unit_id')
            ->join('units as su', 'su.id', '=', 'p.stock_unit_id')
            ->leftJoin('units as pu', 'pu.id', '=', 'p.purchase_unit_id')
            ->where('l.recipe_id', $recipe->id)->orderBy('l.position')
            ->get(['p.id as ingredient_id', 'p.sku', 'p.name', 'l.quantity', 'l.unit_id', 'lu.code as unit', 'lu.factor_to_base as unit_factor',
                'su.factor_to_base as stock_factor', 'pu.factor_to_base as purchase_factor', 'pu.label as purchase_unit_label']);

        return [
            'code' => $code,
            'revision' => $revision,
            'name' => (string) $recipe->name,
            'kind' => (string) $recipe->kind,
            'batch_label' => (string) $recipe->batch_label,
            'dough_weight_grams' => $recipe->dough_weight_grams === null ? null : Decimal::trim((string) $recipe->dough_weight_grams),
            'yield' => (string) $recipe->yield_quantity,
            'instructions' => $recipe->instructions === null ? null : (string) $recipe->instructions,
            'lines' => array_values($lines->map(function (object $l) use ($costs) {
                $reference = isset($costs[$l->ingredient_id]) ? (int) $costs[$l->ingredient_id] : null;
                $input = [
                    'quantity' => (string) $l->quantity,
                    'unit_factor' => (string) $l->unit_factor,
                    'purchase_factor' => (string) ($l->purchase_factor ?? $l->stock_factor),
                    'reference_cost' => $reference,
                ];

                return [
                    'ingredient_id' => (string) $l->ingredient_id,
                    'sku' => (string) $l->sku,
                    'name' => (string) $l->name,
                    'quantity' => Decimal::trim((string) $l->quantity),
                    'unit_id' => (string) $l->unit_id,
                    'unit' => (string) $l->unit,
                    'reference_cost' => $reference,
                    'purchase_unit_label' => $l->purchase_unit_label === null ? null : (string) $l->purchase_unit_label,
                    'line_cost' => $reference === null ? null
                        : Decimal::toInt(RecipeCost::lineCost($input['quantity'], $input['unit_factor'], $input['purchase_factor'], $reference)),
                    'cost_input' => $input,
                ];
            })->all()),
        ];
    }

    /** @return array<string, array{retail?: int, wholesale?: int}> prix enseigne en cours, par produit */
    private function currentPrices(): array
    {
        $result = [];
        foreach (DB::table('product_prices')->whereNull('site_id')->whereNull('valid_to')->get(['product_id', 'price_type', 'amount']) as $row) {
            $result[(string) $row->product_id][(string) $row->price_type] = (int) $row->amount;
        }

        return $result;
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601ZuluString();
    }
}
