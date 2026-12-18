<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\ControllerGuard;
use App\Modules\Identity\Application\DairyProducerGuard;
use App\Modules\Identity\Application\DirectorGuard;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Désactivation et réactivation d'un compte (jamais de suppression), utilisée
 * par DeactivateUser et ReactivateUser. Uniquement sur le central : le compte
 * est un référentiel synchronisé vers les sites. Un compte désactivé ne peut
 * plus se connecter et perd toutes ses permissions. Le dernier Directeur
 * Général actif ne peut pas être désactivé (DirectorGuard).
 */
final class ChangeUserStatus
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
        private readonly PermissionResolver $resolver,
        private readonly DirectorGuard $directors,
        private readonly DairyProducerGuard $dairyProducer,
        private readonly ControllerGuard $controllers,
    ) {}

    public function handle(string $actorId, string $userId, bool $active): void
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La désactivation des comptes se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::USER_MANAGE);
        if (! $active && Id::same($actorId, $userId)) {
            throw new BusinessRuleViolation('Vous ne pouvez pas désactiver votre propre compte.');
        }

        Transaction::run(function () use ($actorId, $userId, $active) {
            $user = DB::table('users')->where('id', $userId)->whereNull('deleted_at')
                ->lockForUpdate()->first(['is_active', 'version']);
            if ($user === null) {
                throw new BusinessRuleViolation('Utilisateur inconnu.');
            }
            if ((bool) $user->is_active === $active) {
                throw new BusinessRuleViolation($active ? 'Ce compte est déjà actif.' : 'Ce compte est déjà désactivé.');
            }

            $version = (int) $user->version + 1;
            $changes = ['is_active' => $active, 'version' => $version, 'updated_at' => now('UTC')];
            if (! $active) {
                $changes['remember_token'] = null;     // invalide les cookies « se souvenir de moi »
            }
            DB::table('users')->where('id', $userId)->update($changes);
            if (! $active) {
                $this->directors->ensureOneRemains();
            } else {
                $this->dairyProducer->ensureValid();
                $this->controllers->ensureValid();
            }

            $action = $active ? 'identity.user.reactivated' : 'identity.user.deactivated';
            $this->audit->record($actorId, $action, 'users', $userId, null, ['is_active' => ! $active], ['is_active' => $active]);
            $this->outbox->record($action, 'users', $userId, $version, ['is_active' => $active], null);
        });

        $this->resolver->flush();
    }
}
