<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Auth;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Permissions effectives d'un utilisateur sur un site.
 * - Sur le central (site courant null), on prend l'union de ses rôles.
 * - Sur un site donné, seuls comptent les rôles attribués sur ce site,
 *   sauf si l'un de ses rôles porte identity.scope.all_sites (Direction) :
 *   ses permissions valent alors partout.
 * Un compte désactivé n'a aucune permission ; un rôle sur un site désactivé
 * n'en donne aucune. Cache pour la durée de la requête.
 */
final class PermissionResolver
{
    /** @var array<string, array<string, true>> */
    private array $cache = [];

    public function __construct(private readonly CurrentSite $site) {}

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
        $rows = DB::table('user_site_roles as usr')
            ->join('roles as r', 'r.id', '=', 'usr.role_id')
            ->join('role_permission as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('users as u', 'u.id', '=', 'usr.user_id')
            ->join('sites as s', 's.id', '=', 'usr.site_id')
            ->where('usr.user_id', Id::toBytes($userId))
            ->where('u.is_active', true)
            ->whereNull('u.deleted_at')
            ->where('s.is_active', true)
            ->whereNull('s.deleted_at')
            ->whereNull('r.deleted_at')
            ->distinct()
            ->get(['usr.site_id', 'p.name']);

        $all = [];
        $onSite = [];
        $siteBytes = $siteId === null ? null : Id::toBytes($siteId);
        foreach ($rows as $row) {
            $all[(string) $row->name] = true;
            if ($siteBytes !== null && $row->site_id === $siteBytes) {
                $onSite[(string) $row->name] = true;
            }
        }

        if ($siteId === null || isset($all[Permissions::ALL_SITES])) {
            return $all;
        }

        return $onSite;
    }
}
