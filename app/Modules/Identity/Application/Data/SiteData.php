<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Data;

final class SiteData
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly ?string $address = null,
        public readonly bool $producesBakery = false,
        public readonly bool $producesPastry = false,
        public readonly bool $producesDairy = false,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        return new self(
            name: (string) $input['name'],
            type: (string) $input['type'],
            address: isset($input['address']) ? (string) $input['address'] : null,
            producesBakery: (bool) ($input['produces_bakery'] ?? false),
            producesPastry: (bool) ($input['produces_pastry'] ?? false),
            producesDairy: (bool) ($input['produces_dairy'] ?? false),
        );
    }
}
