<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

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

    /** @return array{id: string, name: string, deleted: bool}|null */
    public function findByCode(string $code): ?array
    {
        $site = DB::table('sites')->where('code', mb_strtoupper(trim($code)))->first(['id', 'name', 'deleted_at']);
        if ($site === null) {
            return null;
        }

        return ['id' => (string) Id::fromBytes($site->id), 'name' => (string) $site->name, 'deleted' => $site->deleted_at !== null];
    }
}
