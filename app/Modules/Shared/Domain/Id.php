<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use Ramsey\Uuid\Uuid;

/**
 * Identifiants UUIDv7 : générés par l'application, uniques partout,
 * stockés dans le type natif uuid de PostgreSQL et manipulés en chaîne
 * (36 caractères, minuscules) dans le code comme en base.
 */
final class Id
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public static function generate(): string
    {
        return Uuid::uuid7()->toString();
    }

    public static function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /** Deux identifiants désignent-ils la même ligne ? (PostgreSQL ignore la casse des UUID.) */
    public static function same(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && strcasecmp($a, $b) === 0;
    }
}
