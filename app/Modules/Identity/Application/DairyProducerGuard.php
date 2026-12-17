<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Un seul producteur laitier actif pour tous les sites, rattaché à un site dont la production laitière est
 * cochée (décision du 17/12/2026, bloc 4). À appeler dans la transaction, APRÈS l'écriture : une violation
 * annule tout (rôle attribué, compte ou site réactivé, production décochée).
 */
final class DairyProducerGuard
{
    public function ensureValid(): void
    {
        // Verrou sur le rôle : deux attributions simultanées passent l'une après l'autre.
        $role = DB::table('roles')->where('code', Permissions::DAIRY_PRODUCER_ROLE)->whereNull('deleted_at')->lockForUpdate()->value('id');
        if ($role === null) {
            return;
        }
        $producers = DB::table('user_site_roles as usr')
            ->join('users as u', 'u.id', '=', 'usr.user_id')->join('sites as s', 's.id', '=', 'usr.site_id')
            ->where('usr.role_id', $role)
            ->where('u.is_active', true)->whereNull('u.deleted_at')
            ->where('s.is_active', true)->whereNull('s.deleted_at')
            ->get(['usr.user_id', 's.produces_dairy']);

        if ($producers->contains(fn (object $p) => ! $p->produces_dairy)) {
            throw new BusinessRuleViolation('Le producteur laitier se rattache à un site dont la production de produits laitiers est cochée (voir la fiche du site).');
        }
        if ($producers->pluck('user_id')->unique()->count() > 1) {
            throw new BusinessRuleViolation('Il y a déjà un producteur laitier, un seul pour tous les sites : désactiver d’abord son compte.');
        }
    }
}
