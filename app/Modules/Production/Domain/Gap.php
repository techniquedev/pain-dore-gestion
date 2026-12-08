<?php

declare(strict_types=1);

namespace App\Modules\Production\Domain;

use App\Modules\Shared\Domain\Decimal;

/** Écart entre une quantité attendue et une quantité déclarée. */
final class Gap
{
    /** L'écart dépasse $percent % de l'attendu ; sans attendu, toute quantité déclarée est un écart. */
    public static function exceeds(string $expected, string $actual, string $percent): bool
    {
        $gap = ltrim(Decimal::sub($actual, $expected), '-');

        return Decimal::compare(Decimal::mul($gap, 100), Decimal::mul($expected, $percent)) > 0;
    }

    /** Part en pourcentage, 2 décimales : percent(3, 150) = « 2.00 ». */
    public static function percent(string|int $part, string|int $total): string
    {
        return Decimal::compare($total, '0') === 0 ? '0' : Decimal::round(Decimal::div(Decimal::mul($part, 100), $total), 2);
    }
}
