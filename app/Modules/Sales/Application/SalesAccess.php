<?php

declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Sites;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\SalesStock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Sites, caisses et ventes selon les droits de l'utilisateur. */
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

    /**
     * Ventes visibles (sales s, cash_sessions c), pour les tickets comme pour « Mes ventes » :
     * celles de ses sites avec sales.sale.view (direction : tous), et toujours les siennes.
     */
    public function visibleSales(string $userId): Builder
    {
        $all = array_column($this->sites($userId, Permissions::SALE_VIEW), 'id');

        return DB::table('sales as s')->join('cash_sessions as c', 'c.id', '=', 's.session_id')
            ->where(fn (Builder $q) => $q->whereIn('s.site_id', $all)->orWhere('c.cashier_id', $userId));
    }
}
