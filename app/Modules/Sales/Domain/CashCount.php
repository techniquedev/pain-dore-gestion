<?php

declare(strict_types=1);

namespace App\Modules\Sales\Domain;

use App\Modules\Shared\Domain\BusinessRuleViolation;

/** Espèces comptées par coupure à la clôture (US-28). */
final class CashCount
{
    /** Billets et pièces FCFA, du plus grand au plus petit. */
    public const DENOMINATIONS = [10000, 5000, 2000, 1000, 500, 250, 200, 100, 50, 25, 10, 5];

    /** @param array<int, int> $pieces coupure => nombre, sans les zéros */
    private function __construct(public readonly array $pieces, public readonly int $total) {}

    /** @param array<int|string, int> $pieces coupure => nombre */
    public static function of(array $pieces): self
    {
        $kept = [];
        $total = 0;
        foreach ($pieces as $denomination => $count) {
            if (! in_array((int) $denomination, self::DENOMINATIONS, true) || $count < 0) {
                throw new BusinessRuleViolation('Comptage invalide : vérifier les coupures et leurs nombres.');
            }
            if ($count > 0) {
                $kept[(int) $denomination] = $count;
                $total += (int) $denomination * $count;
            }
        }

        return new self($kept, $total);
    }

    /**
     * Comptage enregistré, du plus grand billet à la plus petite pièce.
     *
     * @param  array<int|string, int>  $pieces  coupure => nombre
     * @return list<array{denomination: int, count: int}>
     */
    public static function rows(array $pieces): array
    {
        return array_values(array_map(
            fn (int $d) => ['denomination' => $d, 'count' => (int) $pieces[$d]], array_filter(self::DENOMINATIONS, fn (int $d) => isset($pieces[$d])),
        ));
    }
}
