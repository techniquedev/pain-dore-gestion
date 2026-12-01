<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

use App\Modules\Shared\Domain\Decimal;

/**
 * Coût de revient théorique d'une fiche technique (US-13).
 *
 *   coût d'une unité de production = Σ (quantité de la ligne, convertie en unités
 *                                        d'achat de la matière × coût de référence)
 *   coût d'une pièce               = coût de l'unité de production ÷ pièces attendues
 *
 * Recette EPS (RG-01) : les pièces attendues se déduisent du grammage,
 * pièces = poids de pâte ÷ grammage ; 1 EPS = 146 g de pâte façonnée.
 * Tous les calculs sont décimaux exacts ; le coût d'une pièce est arrondi au franc.
 */
final class RecipeCost
{
    public const EPS_GRAMS = '146';

    /** Seuil par défaut du rendement : 400 EPS par sac de farine (RG-01). */
    public const DEFAULT_MIN_EPS_PER_BATCH = 400;

    /**
     * Coût d'une unité de production, ou null si une matière n'a pas de coût de référence.
     * Par ligne : quantity dans l'unité de la ligne, unit_factor = factor_to_base de cette
     * unité, purchase_factor = factor_to_base de l'unité d'achat de la matière,
     * reference_cost = FCFA par unité d'achat.
     *
     * @param  list<array{quantity: string, unit_factor: string, purchase_factor: string, reference_cost: int|null}>  $lines
     */
    public static function batchCost(array $lines): ?string
    {
        $total = '0';
        foreach ($lines as $line) {
            if ($line['reference_cost'] === null) {
                return null;
            }
            $total = Decimal::add($total, self::lineCost($line['quantity'], $line['unit_factor'], $line['purchase_factor'], $line['reference_cost']));
        }

        return $total;
    }

    /** Coût d'une ligne : quantité convertie en unités d'achat × coût de référence. */
    public static function lineCost(string $quantity, string $unitFactor, string $purchaseFactor, int $referenceCost): string
    {
        $purchaseUnits = Decimal::div(Decimal::mul($quantity, $unitFactor), $purchaseFactor);

        return Decimal::mul($purchaseUnits, $referenceCost);
    }

    /** Coût d'une pièce, arrondi au franc. */
    public static function perPiece(string $batchCost, string $pieces): int
    {
        return Decimal::toInt(Decimal::div($batchCost, $pieces));
    }

    /** Recette EPS : coût d'une pièce = coût de l'unité de production × grammage ÷ poids de pâte. */
    public static function perPieceByWeight(string $batchCost, string $doughGrams, string $unitWeightGrams): int
    {
        return Decimal::toInt(Decimal::div(Decimal::mul($batchCost, $unitWeightGrams), $doughGrams));
    }

    /** Recette EPS : nombre d'équivalents pain standard d'une unité de production (2 décimales). */
    public static function epsCount(string $doughGrams): string
    {
        return Decimal::round(Decimal::div($doughGrams, self::EPS_GRAMS), 2);
    }

    /** Recette EPS : pièces entières attendues pour un grammage donné. */
    public static function piecesFor(string $doughGrams, string $unitWeightGrams): int
    {
        $exact = Decimal::div($doughGrams, $unitWeightGrams);

        return (int) explode('.', $exact)[0];
    }
}
