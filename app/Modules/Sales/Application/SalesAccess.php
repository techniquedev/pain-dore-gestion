<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\SalesStock;

/** Sites et points de vente selon les droits de l'utilisateur. */
final class SalesAccess
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Sites $sites,
        private readonly SalesStock $stock,
    ) {}

    /** @return list<array{id: string, code: string, name: string}> sites actifs où l'utilisateur a ce droit */
    public function sites(string $userId, string $permission): array
    {
        return array_values(array_map(
            fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']],
            array_filter($this->sites->all(), fn (array $s) => $s['is_active'] && $this->authorizer->allows($userId, $permission, $s['id'])),
        ));
    }

    /** @return list<array{id: string, code: string, name: string, site_id: string}> stocks de vente où l'utilisateur peut ouvrir une caisse */
    public function locations(string $userId): array
    {
        return $this->stock->locations(array_column($this->sites($userId, Permissions::SALE_CREATE), 'id'));
    }
}
