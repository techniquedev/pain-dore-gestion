<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Data;

final class SiteData
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $type,
        public readonly ?string $address = null,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        return new self(
            code: (string) ($input['code'] ?? ''),
            name: (string) $input['name'],
            type: (string) $input['type'],
            address: isset($input['address']) ? (string) $input['address'] : null,
        );
    }
}
