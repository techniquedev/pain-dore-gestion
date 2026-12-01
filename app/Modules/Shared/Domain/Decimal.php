<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use InvalidArgumentException;

/**
 * Calcul décimal exact sur chaînes (extension bcmath), jamais de float.
 * Utilisé pour les conversions d'unités et les coûts : « 19,52 sacs »,
 * coût de revient d'une pièce, valeur d'un stock.
 */
final class Decimal
{
    /** Précision des calculs intermédiaires. */
    private const SCALE = 12;

    /**
     * Valide et normalise une valeur décimale (« 12,5 » accepté).
     *
     * @return numeric-string
     */
    public static function normalize(string|int $value): string
    {
        $value = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1 || ! is_numeric($value)) {
            throw new InvalidArgumentException("Nombre décimal invalide : {$value}");
        }

        return $value;
    }

    /** @return numeric-string */
    public static function add(string|int $a, string|int $b): string
    {
        return bcadd(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function sub(string|int $a, string|int $b): string
    {
        return bcsub(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function mul(string|int $a, string|int $b): string
    {
        return bcmul(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function div(string|int $a, string|int $b): string
    {
        if (self::compare($b, '0') === 0) {
            throw new InvalidArgumentException('Division par zéro.');
        }

        return bcdiv(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function compare(string|int $a, string|int $b): int
    {
        return bccomp(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /**
     * Arrondi au plus proche, demi éloigné de zéro : round('2.345', 2) = '2.35'.
     *
     * @return numeric-string
     */
    public static function round(string|int $value, int $scale): string
    {
        $value = self::normalize($value);
        $half = self::normalize('0.'.str_repeat('0', $scale).'5');
        $shifted = str_starts_with($value, '-') ? bcsub($value, $half, $scale + 1) : bcadd($value, $half, $scale + 1);

        $rounded = bcadd(self::normalize($shifted), '0', $scale);   // bcadd tronque à $scale décimales

        return self::compare($rounded, '0') === 0 ? bcadd('0', '0', $scale) : $rounded;
    }

    /** Entier arrondi (francs CFA). */
    public static function toInt(string|int $value): int
    {
        return (int) self::round($value, 0);
    }

    /** Supprime les zéros inutiles : '19.520000' → '19.52', '20.000' → '20'. */
    public static function trim(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }
        $value = rtrim(rtrim($value, '0'), '.');

        return $value === '-0' ? '0' : $value;
    }
}
