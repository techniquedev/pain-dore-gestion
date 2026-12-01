<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Il doit toujours rester au moins un Directeur Général actif (compte actif,
 * rôle director, sur un site actif) : sinon plus personne ne peut gérer les
 * comptes. À appeler dans la transaction, APRÈS l'écriture : une violation
 * annule tout (désactivation, changement de rôle, désactivation de site).
 */
final class DirectorGuard
{
    public function ensureOneRemains(): void
    {
        $remaining = DB::table('users as u')
            ->join('user_site_roles as usr', 'usr.user_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'usr.role_id')
            ->join('sites as s', 's.id', '=', 'usr.site_id')
            ->where('r.code', Permissions::BOOTSTRAP_ROLE)->whereNull('r.deleted_at')
            ->where('u.is_active', true)->whereNull('u.deleted_at')
            ->where('s.is_active', true)->whereNull('s.deleted_at')
            ->lockForUpdate()
            ->exists();

        if (! $remaining) {
            throw new BusinessRuleViolation('Impossible : il doit rester au moins un Directeur Général actif.');
        }
    }
}
