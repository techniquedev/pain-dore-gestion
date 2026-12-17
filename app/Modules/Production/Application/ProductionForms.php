<?php

declare(strict_types=1);

namespace App\Modules\Production\Application;

use App\Modules\Production\Domain\ProductionLine;
use App\Modules\Shared\Application\Contracts\ProductLookup;
use App\Modules\Shared\Application\Contracts\ProductStockInfo;
use App\Modules\Shared\Application\Contracts\WorkshopStock;
use App\Modules\Shared\Domain\Decimal;

/** Données des formulaires d'atelier : ateliers, matières présentes, produits fabriqués. Aucun montant. */
final class ProductionForms
{
    public function __construct(
        private readonly ProductionBook $book,
        private readonly WorkshopStock $stock,
        private readonly ProductLookup $products,
    ) {}

    /**
     * @param  list<ProductionLine>  $lines
     * @return array{workshops: list<array<string, mixed>>, products: list<array<string, mixed>>}
     */
    public function build(string $userId, array $lines): array
    {
        $materials = $this->products->rawMaterials();
        $workshops = array_map(function (array $w) use ($materials) {
            $levels = $this->stock->levels($w['id']);

            // Toutes les matières actives : le boulanger déclare ce qu'il a utilisé, même absent du stock de l'atelier.
            return $w + ['materials' => array_values(array_map(fn (ProductStockInfo $m) => [
                'id' => $m->id, 'name' => $m->name, 'stock' => $levels[$m->id] ?? '0', 'stock_label' => $m->display($levels[$m->id] ?? '0'), 'is_flour' => $m->isFlour,
                'stock_unit_code' => $m->stockUnitCode, 'stock_unit_plural' => $m->stockUnitPlural,
                'purchase_unit_label' => $m->purchaseUnitLabel, 'purchase_unit_plural' => $m->purchaseUnitPlural, 'purchase_factor' => $m->purchaseFactor,
            ], $materials))];
        }, $this->book->workshops($userId, $lines));
        $values = array_map(fn (ProductionLine $l) => $l->value, $lines);

        return [
            'workshops' => $workshops,
            'products' => array_values(array_map(fn (ProductStockInfo $p) => [
                'id' => $p->id, 'title' => $p->title(), 'line' => $p->productionLine, 'category_id' => $p->categoryId, 'category' => $p->category,
                'grams' => $p->unitWeightGrams === null ? null : Decimal::trim($p->unitWeightGrams), 'shelf_life_days' => $p->shelfLifeDays,
                // Matières de la recette : affichées d'office ; les autres matières de l'atelier s'ajoutent à la main.
                'ingredients' => array_keys($this->products->recipeNeeds([$p->id => 1]) ?? []),
            ], array_filter($this->products->finishedProducts(), fn (ProductStockInfo $p) => in_array($p->productionLine, $values, true)))),
        ];
    }

    /** @return list<array<string, mixed>> stock de chaque atelier de l'opérateur et produits finis de sa ligne sur le site */
    public function stock(string $userId): array
    {
        $result = [];
        foreach ($this->book->workshops($userId, ProductionLine::cases()) as $w) {
            $result[] = ['id' => $w['id'], 'name' => $w['name'], 'kind' => 'raw', 'rows' => $this->rows($this->stock->levels($w['id']), null)];
        }
        foreach (ProductionLine::cases() as $line) {
            foreach ($this->book->sitesWith($userId, $line->permission()) as $siteId) {
                $result[] = ['id' => "{$siteId}-{$line->value}", 'name' => "{$line->label()} : produits finis du site", 'kind' => 'finished', 'rows' => $this->rows($this->stock->siteLevels($siteId), [$line->value])];
            }
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $levels
     * @param  list<string>|null  $lines
     * @return list<array{id: string, sku: string, name: string, quantity: string}>
     */
    private function rows(array $levels, ?array $lines): array
    {
        $infos = array_filter($this->products->stockInfos(array_keys($levels)), fn (ProductStockInfo $i) => $lines === null || in_array($i->productionLine, $lines, true));

        return array_values(array_map(fn (ProductStockInfo $i) => ['id' => $i->id, 'sku' => $i->sku, 'name' => $i->title(), 'quantity' => $i->display($levels[$i->id])], $infos));
    }
}
