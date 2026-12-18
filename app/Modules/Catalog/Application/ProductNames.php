<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\ProductName;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/** Doublons du catalogue, produits finis et matières confondus. */
final class ProductNames
{
    private const SHOWN = 3;

    /**
     * Avertissement à confirmer si des articles ressemblent à ce nom, archivés compris ; null sinon.
     * Un nom identique à un article actif ne se confirme pas : ensureFree() le refuse.
     */
    public function warning(string $name, ?string $exceptId = null): ?string
    {
        $scores = [];
        $labels = [];
        foreach ($this->others($exceptId) as $product) {
            $score = ProductName::similarity($name, (string) $product->name);
            if ($score === 0.0) {
                continue;
            }
            if ($score === 3.0 && $product->is_active) {
                return null;
            }
            $scores[(string) $product->sku] = $score;
            $labels[(string) $product->sku] = "{$product->name}, {$product->sku}".($product->is_active ? '' : ' (archivé)');
        }
        if ($scores === []) {
            return null;
        }
        arsort($scores);
        $shown = array_map(fn (string $sku) => $labels[$sku], array_slice(array_keys($scores), 0, self::SHOWN));

        return count($shown) === 1
            ? "Un article proche existe déjà : {$shown[0]}"
            : 'Des articles proches existent déjà : '.implode(' ; ', $shown);
    }

    /** Vrai si le nouveau nom n'est pas celui de la fiche, à la casse, aux accents et aux espaces près. */
    public function isRenamed(string $productId, string $name): bool
    {
        $current = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->value('name');

        return $current !== null && ProductName::key((string) $current) !== ProductName::key($name);
    }

    /**
     * Refuse un nom déjà porté par un article actif. À appeler dans la transaction de l'Action :
     * le verrou empêche deux créations simultanées du même nom.
     *
     * @param  string|null  $format  réactivation : des articles de même nom se distinguent par leur format
     */
    public function ensureFree(string $name, ?string $exceptId = null, bool $compareFormat = false, ?string $format = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Un nom se réserve dans la transaction d’une Action.');
        }
        DB::select("SELECT pg_advisory_xact_lock(hashtext('catalog.product.name'))");
        foreach ($this->others($exceptId) as $product) {
            if ($product->is_active && ProductName::key((string) $product->name) === ProductName::key($name)
                && (! $compareFormat || ProductName::key((string) $product->format) === ProductName::key((string) $format))) {
                throw new BusinessRuleViolation("Un article actif porte déjà ce nom : {$product->name}, {$product->sku}.");
            }
        }
    }

    /** @return list<stdClass> */
    private function others(?string $exceptId): array
    {
        return array_values(DB::table('products')->whereNull('deleted_at')
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))
            ->orderBy('sku')->get(['sku', 'name', 'format', 'is_active'])->all());
    }
}
