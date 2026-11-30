<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain;

use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

/**
 * Identifiants UUIDv7 : générés par l'application, uniques partout,
 * stockés en BINARY(16) et manipulés en chaîne (36 caractères) dans le code.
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

    /**
     * Chaîne UUID -> 16 octets. Les valeurs déjà binaires sont rendues telles quelles.
     *
     * @return ($value is null ? null : string)
     */
    public static function toBytes(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (strlen($value) === 16) {
            return $value;
        }
        if (! self::isUuid($value)) {
            throw new InvalidArgumentException("Identifiant invalide : {$value}");
        }

        return Uuid::fromString($value)->getBytes();
    }

    /**
     * 16 octets -> chaîne UUID. Les chaînes UUID sont rendues telles quelles.
     *
     * @return ($value is null ? null : string)
     */
    public static function fromBytes(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (self::isUuid($value)) {
            return strtolower($value);
        }
        if (strlen($value) !== 16) {
            throw new InvalidArgumentException('Valeur binaire de 16 octets attendue.');
        }

        return Uuid::fromBytes($value)->toString();
    }
}
