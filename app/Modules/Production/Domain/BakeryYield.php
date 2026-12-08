<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

use App\Modules\Shared\Domain\Decimal;

/**
 * Rendement d'une pétrissée (RG-01).
 *
 *   poids de pâte = Σ (baguettes façonnées × grammage)
 *   EPS           = poids de pâte ÷ 146 g
 *   rendement     = EPS ÷ nombre de sacs de farine
 *
 * Calculs décimaux exacts. Un sac vaut toujours 50 kg : deux sacs de 25 kg comptent pour un.
 */
final class BakeryYield
{
    public const EPS_GRAMS = '146';

    public const BAG_KG = '50';

    private function __construct(
        public readonly string $doughGrams,
        public readonly string $bags,
    ) {}

    /** @param list<array{pieces: int, grams: string}> $shaped */
    public static function of(array $shaped, string $flourKg): self
    {
        $dough = '0';
        foreach ($shaped as $s) {
            $dough = Decimal::add($dough, Decimal::mul($s['pieces'], $s['grams']));
        }

        return new self($dough, Decimal::div($flourKg, self::BAG_KG));
    }

    public function eps(): string
    {
        return Decimal::round(Decimal::div($this->doughGrams, self::EPS_GRAMS), 2);
    }

    public function perBag(): string
    {
        return Decimal::round(Decimal::div($this->doughGrams, Decimal::mul(self::EPS_GRAMS, $this->bags)), 2);
    }

    /** Comparaison exacte, sans l'arrondi d'affichage. */
    public function isBelow(string|int $minimumPerBag): bool
    {
        return Decimal::compare($this->doughGrams, Decimal::mul(Decimal::mul($minimumPerBag, self::EPS_GRAMS), $this->bags)) < 0;
    }
}
