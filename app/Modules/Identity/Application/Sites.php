<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Lecture des sites, interface publique du module Identity pour les autres
 * modules (qui n'accèdent pas à la table sites).
 */
final class Sites
{
    /** Premier site créé (non supprimé), ou null. */
    public function firstId(): ?string
    {
        $id = DB::table('sites')->whereNull('deleted_at')->orderBy('created_at')->orderBy('id')->value('id');

        return $id === null ? null : Id::fromBytes((string) $id);
    }

    /** @return array{id: string, name: string, type: string, is_active: bool, deleted: bool}|null */
    public function findByCode(string $code): ?array
    {
        $site = DB::table('sites')->where('code', mb_strtoupper(trim($code)))->first(['id', 'name', 'type', 'is_active', 'deleted_at']);
        if ($site === null) {
            return null;
        }

        return [
            'id' => (string) Id::fromBytes($site->id), 'name' => (string) $site->name, 'type' => (string) $site->type,
            'is_active' => (bool) $site->is_active, 'deleted' => $site->deleted_at !== null,
        ];
    }

    /** @return array{id: string, code: string, name: string, type: string, is_active: bool}|null site non supprimé */
    public function find(string $siteId): ?array
    {
        $site = DB::table('sites')->where('id', Id::toBytes($siteId))->whereNull('deleted_at')->first(['code', 'name', 'type', 'is_active']);
        if ($site === null) {
            return null;
        }

        return [
            'id' => (string) Id::fromBytes($siteId), 'code' => (string) $site->code, 'name' => (string) $site->name,
            'type' => (string) $site->type, 'is_active' => (bool) $site->is_active,
        ];
    }

    /**
     * Sites non supprimés, actifs puis désactivés, par code.
     *
     * @param  list<string>|null  $onlyIds  null = tous
     * @return list<array{id: string, code: string, name: string, type: string, type_label: string, type_short_label: string, address: string|null, is_active: bool}>
     */
    public function all(?array $onlyIds = null): array
    {
        $query = DB::table('sites')->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('code');
        if ($onlyIds !== null) {
            $query->whereIn('id', array_map(fn (string $id) => Id::toBytes($id), $onlyIds));
        }

        return array_values($query->get(['id', 'code', 'name', 'type', 'address', 'is_active'])
            ->map(fn (object $s) => [
                'id' => (string) Id::fromBytes($s->id),
                'code' => (string) $s->code,
                'name' => (string) $s->name,
                'type' => (string) $s->type,
                'type_label' => SiteType::tryFrom((string) $s->type)?->label() ?? (string) $s->type,
                'type_short_label' => SiteType::tryFrom((string) $s->type)?->shortLabel() ?? (string) $s->type,
                'address' => $s->address === null ? null : (string) $s->address,
                'is_active' => (bool) $s->is_active,
            ])->all());
    }

    /**
     * Sites où l'utilisateur a un rôle.
     *
     * @return list<string>
     */
    public function idsAssignedTo(string $userId): array
    {
        return array_values(DB::table('user_site_roles')->where('user_id', Id::toBytes($userId))
            ->pluck('site_id')->map(fn ($id) => (string) Id::fromBytes((string) $id))->all());
    }
}
