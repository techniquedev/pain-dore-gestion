<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Data;

final class WarehouseData
{
    public function __construct(
        public readonly string $siteId,
        public readonly string $code,
        public readonly string $name,
        public readonly string $type,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        return new self(
            siteId: (string) $input['site_id'],
            code: (string) $input['code'],
            name: (string) $input['name'],
            type: (string) $input['type'],
        );
    }
}
