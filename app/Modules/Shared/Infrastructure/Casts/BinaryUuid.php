<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Casts;

use App\Modules\Shared\Domain\Id;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * BINARY(16) en base <-> chaîne UUID dans le code et le JSON.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class BinaryUuid implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return Id::fromBytes($value === null ? null : (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return Id::toBytes($value === null ? null : (string) $value);
    }
}
