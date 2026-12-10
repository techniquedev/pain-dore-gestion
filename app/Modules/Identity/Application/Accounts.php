<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\Screens;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lectures des comptes et rôles pour les écrans (aucune écriture ici).
 * Les dates sont rendues en ISO 8601 UTC : l'interface les affiche en heure de Porto-Novo.
 */
final class Accounts
{
    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly CurrentSite $currentSite,
        private readonly Sites $sites,
    ) {}

    /**
     * Profil affiché dans la barre du haut : rôle et site de la première affectation.
     *
     * @return array{id: string, name: string, email: string, role_label: string|null, site_name: string|null, permissions: list<string>}
     */
    public function profile(string $userId): array
    {
        $user = DB::table('users')->where('id', $userId)->first(['name', 'email']);
        $assignment = DB::table('user_site_roles as usr')
            ->join('roles as r', 'r.id', '=', 'usr.role_id')
            ->join('sites as s', 's.id', '=', 'usr.site_id')
            ->where('usr.user_id', $userId)
            ->when($this->currentSite->id() !== null, fn ($q) => $q->orderByRaw('usr.site_id = ? desc', [$this->currentSite->id()]))
            ->orderByDesc('s.is_active')
            ->orderBy('usr.created_at')
            ->first(['r.label as role_label', 's.name as site_name']);

        return [
            'id' => $userId,
            'name' => (string) ($user->name ?? ''),
            'email' => (string) ($user->email ?? ''),
            'role_label' => $assignment === null ? null : (string) $assignment->role_label,
            'site_name' => $assignment === null ? null : (string) $assignment->site_name,
            'permissions' => array_keys($this->resolver->permissionsFor($userId, $this->currentSite->id())),
        ];
    }

    /** Id d'un compte actif par son e-mail (seeders, commandes), ou null. */
    public function idByEmail(string $email): ?string
    {
        $id = DB::table('users')->where('email', mb_strtolower(trim($email)))->where('is_active', true)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * Noms d'utilisateurs, pour afficher l'auteur d'une écriture dans un autre module.
     *
     * @param  list<string>  $userIds
     * @return array<string, string> id => nom
     */
    public function names(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $result = [];
        foreach (DB::table('users')->whereIn('id', $userIds)->get(['id', 'name']) as $u) {
            $result[(string) $u->id] = (string) $u->name;
        }

        return $result;
    }

    /**
     * Comptes actifs qui ont ce droit sur ce site (mêmes règles que les contrôles d'accès).
     *
     * @return list<string>
     */
    public function holders(string $permission, string $siteId): array
    {
        $candidates = DB::table('user_site_roles as usr')
            ->join('role_permission as rp', 'rp.role_id', '=', 'usr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('users as u', 'u.id', '=', 'usr.user_id')
            ->where('p.name', $permission)->where('u.is_active', true)->whereNull('u.deleted_at')
            ->distinct()->pluck('usr.user_id')->map(fn ($id) => (string) $id)->all();

        return array_values(array_filter($candidates, fn (string $id) => $this->resolver->has($id, $permission, $siteId)));
    }

    /**
     * Sites que l'utilisateur peut consulter : tous avec la vue Direction,
     * sinon ses sites d'affectation.
     *
     * @return list<string>|null null = tous les sites
     */
    public function visibleSiteIds(string $userId): ?array
    {
        if ($this->resolver->has($userId, Permissions::ALL_SITES)) {
            return null;
        }

        return $this->sites->idsAssignedTo($userId);
    }

    /**
     * @param  list<string>|null  $siteIds  null = tous les sites
     * @return list<array{id: string, name: string, email: string, is_active: bool, locked: bool, last_login_at: string|null,
     *                    assignments: list<array{site_id: string, site_code: string, site_name: string, role_code: string, role_label: string}>}>
     */
    public function users(?array $siteIds, ?string $siteFilter = null, ?string $roleFilter = null): array
    {
        $assignments = DB::table('user_site_roles as usr')
            ->join('roles as r', 'r.id', '=', 'usr.role_id')
            ->join('sites as s', 's.id', '=', 'usr.site_id')
            ->orderBy('s.code')
            ->get(['usr.user_id', 'usr.site_id', 's.code as site_code', 's.name as site_name', 'r.code as role_code', 'r.label as role_label']);

        $byUser = [];
        foreach ($assignments as $a) {
            $byUser[(string) $a->user_id][] = [
                'site_id' => (string) $a->site_id,
                'site_code' => (string) $a->site_code,
                'site_name' => (string) $a->site_name,
                'role_code' => (string) $a->role_code,
                'role_label' => (string) $a->role_label,
            ];
        }

        $users = DB::table('users')->whereNull('deleted_at')->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active', 'locked_at', 'last_login_at']);

        $result = [];
        foreach ($users as $u) {
            $id = (string) $u->id;
            $mine = $byUser[$id] ?? [];

            if ($siteIds !== null && array_intersect(array_column($mine, 'site_id'), $siteIds) === []) {
                continue;
            }
            if ($siteFilter !== null && ! in_array($siteFilter, array_column($mine, 'site_id'), true)) {
                continue;
            }
            if ($roleFilter !== null && ! in_array($roleFilter, array_column($mine, 'role_code'), true)) {
                continue;
            }

            $result[] = [
                'id' => $id,
                'name' => (string) $u->name,
                'email' => (string) $u->email,
                'is_active' => (bool) $u->is_active,
                'locked' => $u->locked_at !== null,
                'last_login_at' => self::iso($u->last_login_at),
                'assignments' => $mine,
            ];
        }

        return $result;
    }

    /**
     * Rôles et écrans auxquels leurs permissions donnent accès.
     *
     * @return list<array{code: string, label: string, permissions: list<string>, screens: list<string>}>
     */
    public function roles(): array
    {
        $order = array_keys(Permissions::defaultRoles());
        $rows = DB::table('roles as r')
            ->leftJoin('role_permission as rp', 'rp.role_id', '=', 'r.id')
            ->leftJoin('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereNull('r.deleted_at')
            ->get(['r.code', 'r.label', 'p.name']);

        $roles = [];
        foreach ($rows as $row) {
            $code = (string) $row->code;
            $roles[$code] ??= ['code' => $code, 'label' => (string) $row->label, 'permissions' => []];
            if ($row->name !== null) {
                $roles[$code]['permissions'][] = (string) $row->name;
            }
        }

        uasort($roles, function (array $a, array $b) use ($order) {
            $ia = array_search($a['code'], $order, true);
            $ib = array_search($b['code'], $order, true);

            return ($ia === false ? PHP_INT_MAX : $ia) <=> ($ib === false ? PHP_INT_MAX : $ib);
        });

        return array_values(array_map(fn (array $role) => $role + [
            'screens' => array_map(
                fn (array $s) => Screens::GROUPS[$s['group']].' › '.$s['label'],
                Screens::accessibleWith($role['permissions']),
            ),
        ], $roles));
    }

    private static function iso(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::parse((string) $value, 'UTC')->toIso8601ZuluString();
    }
}
