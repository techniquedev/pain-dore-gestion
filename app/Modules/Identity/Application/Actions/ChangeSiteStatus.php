<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\DairyProducerGuard;
use App\Modules\Identity\Application\DirectorGuard;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
use Illuminate\Support\Facades\DB;

/**
 * Désactive ou réactive un site. Rien n'est supprimé : un site désactivé garde
 * son historique, mais on ne peut plus y affecter de compte, et les rôles qui
 * y sont attribués ne donnent plus de permission. Uniquement sur le central.
 */
final class ChangeSiteStatus
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
        private readonly CurrentSite $currentSite,
        private readonly PermissionResolver $resolver,
        private readonly DirectorGuard $directors,
        private readonly DairyProducerGuard $dairyProducer,
    ) {}

    public function deactivate(string $actorId, string $siteId): void
    {
        $this->handle($actorId, $siteId, false);
    }

    public function reactivate(string $actorId, string $siteId): void
    {
        $this->handle($actorId, $siteId, true);
    }

    private function handle(string $actorId, string $siteId, bool $active): void
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La gestion des sites se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::SITE_MANAGE);

        Transaction::run(function () use ($actorId, $siteId, $active) {
            $site = DB::table('sites')->where('id', $siteId)->whereNull('deleted_at')
                ->lockForUpdate()->first(['is_active', 'version']);
            if ($site === null) {
                throw new BusinessRuleViolation('Site inconnu.');
            }
            if ((bool) $site->is_active === $active) {
                throw new BusinessRuleViolation($active ? 'Ce site est déjà actif.' : 'Ce site est déjà désactivé.');
            }
            // Sinon l'auteur perdrait ses propres droits (ceux de son rôle sur ce site).
            if (! $active && DB::table('user_site_roles')->where('site_id', $siteId)
                ->where('user_id', $actorId)->exists()) {
                throw new BusinessRuleViolation('Vous ne pouvez pas désactiver un site où vous avez vous-même un rôle.');
            }

            $version = (int) $site->version + 1;
            DB::table('sites')->where('id', $siteId)
                ->update(['is_active' => $active, 'version' => $version, 'updated_at' => now('UTC')]);
            if (! $active) {
                $this->directors->ensureOneRemains();
            } else {
                $this->dairyProducer->ensureValid();
            }

            $action = $active ? 'identity.site.reactivated' : 'identity.site.deactivated';
            $this->audit->record($actorId, $action, 'sites', $siteId, $siteId, ['is_active' => ! $active], ['is_active' => $active]);
            $this->outbox->record($action, 'sites', $siteId, $version, ['is_active' => $active], $siteId);
        });

        $this->resolver->flush();
    }
}
