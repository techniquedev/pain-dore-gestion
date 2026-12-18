<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Un seul contrôleur de caisse actif par site (décision du 18/12/2026). À appeler dans la transaction, APRÈS
 * l'écriture : une violation annule tout (rôle attribué, compte réactivé).
 */
final class ControllerGuard
{
    public function ensureValid(): void
    {
        // Verrou sur le rôle : deux attributions simultanées passent l'une après l'autre.
        $role = DB::table('roles')->where('code', Permissions::CONTROLLER_ROLE)->whereNull('deleted_at')->lockForUpdate()->value('id');
        if ($role === null) {
            return;
        }
        $site = DB::table('user_site_roles as usr')
            ->join('users as u', 'u.id', '=', 'usr.user_id')->join('sites as s', 's.id', '=', 'usr.site_id')
            ->where('usr.role_id', $role)->where('u.is_active', true)->whereNull('u.deleted_at')->whereNull('s.deleted_at')
            ->groupBy('s.code')->havingRaw('COUNT(DISTINCT usr.user_id) > 1')->orderBy('s.code')->value('s.code');
        if ($site !== null) {
            throw new BusinessRuleViolation("{$site} a déjà un contrôleur, un seul par site : désactiver d’abord son compte.");
        }
    }
}
