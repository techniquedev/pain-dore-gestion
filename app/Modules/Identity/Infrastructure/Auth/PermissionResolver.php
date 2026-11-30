<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Auth;

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Permissions effectives d'un utilisateur sur un site.
 * Sur le central (site courant null), on prend l'union de ses rôles.
 * Mise en cache pour la durée de la requête.
 */
final class PermissionResolver
{
    /** @var array<string, array<string, true>> */
    private array $cache = [];

    public function __construct(private readonly CurrentSite $site)
    {
    }

    public function has(string $userId, string $permission, ?string $siteId = null): bool
    {
        return isset($this->permissionsFor($userId, $siteId ?? $this->site->id())[$permission]);
    }

    /** @return array<string, true> */
    public function permissionsFor(string $userId, ?string $siteId): array
    {
        $key = $userId.'|'.($siteId ?? '*');

        return $this->cache[$key] ??= $this->load($userId, $siteId);
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array<string, true> */
    private function load(string $userId, ?string $siteId): array
    {
        $query = DB::table('user_site_roles as usr')
            ->join('roles as r', 'r.id', '=', 'usr.role_id')
            ->join('role_permission as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('users as u', 'u.id', '=', 'usr.user_id')
            ->where('usr.user_id', Id::toBytes($userId))
            ->where('u.is_active', true)
            ->whereNull('r.deleted_at')
            ->distinct();

        if ($siteId !== null) {
            $query->where('usr.site_id', Id::toBytes($siteId));
        }

        return array_fill_keys($query->pluck('p.name')->all(), true);
    }
}
