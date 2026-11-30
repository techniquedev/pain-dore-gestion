<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Data;

final class UserData
{
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        public readonly string $password,       // en clair : haché par le cast 'hashed' du modèle
        public readonly ?string $phone = null,
    ) {}

    /** @param array<string, mixed> $input données validées par la FormRequest */
    public static function fromArray(array $input): self
    {
        return new self(
            name: (string) $input['name'],
            email: (string) $input['email'],
            password: (string) $input['password'],
            phone: isset($input['phone']) ? (string) $input['phone'] : null,
        );
    }
}
