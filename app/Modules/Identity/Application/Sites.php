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

        return $id === null ? null : (string) $id;
    }

    /** Site principal actif, le seul à porter le magasin général, ou null. */
    public function mainId(): ?string
    {
        $id = DB::table('sites')->where('type', SiteType::Main->value)->where('is_active', true)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (string) $id;
    }

    /** @return array{id: string, name: string, type: string, is_active: bool, deleted: bool}|null */
    public function findByCode(string $code): ?array
    {
        $site = DB::table('sites')->where('code', mb_strtoupper(trim($code)))->first(['id', 'name', 'type', 'is_active', 'deleted_at']);
        if ($site === null) {
            return null;
        }

        return [
            'id' => (string) $site->id, 'name' => (string) $site->name, 'type' => (string) $site->type,
            'is_active' => (bool) $site->is_active, 'deleted' => $site->deleted_at !== null,
        ];
    }

    /** @return array{id: string, code: string, name: string, type: string, is_active: bool, produces: list<string>}|null site non supprimé */
    public function find(string $siteId): ?array
    {
        $site = DB::table('sites')->where('id', $siteId)->whereNull('deleted_at')->first(['code', 'name', 'type', 'is_active', 'produces_bakery', 'produces_pastry', 'produces_dairy']);
        if ($site === null) {
            return null;
        }

        return [
            'id' => (string) $siteId, 'code' => (string) $site->code, 'name' => (string) $site->name,
            'type' => (string) $site->type, 'is_active' => (bool) $site->is_active, 'produces' => self::produces($site),
        ];
    }

    /** @return list<string> lignes de production du site : bakery, pastry, dairy */
    private static function produces(object $site): array
    {
        $values = (array) $site;

        return array_values(array_filter(['bakery', 'pastry', 'dairy'], fn (string $line) => (bool) $values["produces_{$line}"]));
    }

    /**
     * Sites non supprimés, actifs puis désactivés, par code.
     *
     * @param  list<string>|null  $onlyIds  null = tous
     * @return list<array{id: string, code: string, name: string, type: string, type_label: string, type_short_label: string, address: string|null, is_active: bool, produces: list<string>}>
     */
    public function all(?array $onlyIds = null): array
    {
        $query = DB::table('sites')->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('code');
        if ($onlyIds !== null) {
            $query->whereIn('id', $onlyIds);
        }

        return array_values($query->get(['id', 'code', 'name', 'type', 'address', 'is_active', 'produces_bakery', 'produces_pastry', 'produces_dairy'])
            ->map(fn (object $s) => [
                'id' => (string) $s->id,
                'code' => (string) $s->code,
                'name' => (string) $s->name,
                'type' => (string) $s->type,
                'type_label' => SiteType::tryFrom((string) $s->type)?->label() ?? (string) $s->type,
                'type_short_label' => SiteType::tryFrom((string) $s->type)?->shortLabel() ?? (string) $s->type,
                'address' => $s->address === null ? null : (string) $s->address,
                'is_active' => (bool) $s->is_active,
                'produces' => self::produces($s),
            ])->all());
    }

    /**
     * Sites où l'utilisateur a un rôle.
     *
     * @return list<string>
     */
    public function idsAssignedTo(string $userId): array
    {
        return array_values(DB::table('user_site_roles')->where('user_id', $userId)
            ->pluck('site_id')->map(fn ($id) => (string) $id)->all());
    }
}
