<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\SalesStock;

/** Sites et caisses selon les droits de l'utilisateur. */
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

    /** @return list<array{id: string, code: string, name: string}> sites où l'utilisateur peut ouvrir la caisse */
    public function registers(string $userId): array
    {
        $sites = $this->sites($userId, Permissions::SALE_CREATE);
        $selling = $this->stock->sellingSites(array_column($sites, 'id'));

        return array_values(array_filter($sites, fn (array $s) => in_array($s['id'], $selling, true)));
    }
}
