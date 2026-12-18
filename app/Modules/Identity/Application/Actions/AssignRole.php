<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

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
 * Attribue (ou remplace) le rôle d'un utilisateur sur un site.
 * Interdit hors ligne : uniquement sur le central.
 */
final class AssignRole
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly CurrentSite $currentSite,
        private readonly PermissionResolver $resolver,
        private readonly DirectorGuard $directors,
        private readonly DairyProducerGuard $dairyProducer,
        private readonly ControllerGuard $controllers,
    ) {}

    public function handle(string $actorId, string $userId, string $siteId, string $roleCode): string
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('Le changement de rôle se fait uniquement en ligne, sur le central.');
        }
        $this->authorizer->ensure($actorId, Permissions::ROLE_ASSIGN, $siteId);

        $id = Transaction::run(function () use ($actorId, $userId, $siteId, $roleCode) {
            $role = DB::table('roles')->where('code', $roleCode)->whereNull('deleted_at')->first();
            if ($role === null) {
                throw new BusinessRuleViolation("Rôle inconnu : {$roleCode}");
            }
            $site = DB::table('sites')->where('id', $siteId)->whereNull('deleted_at')->first(['is_active']);
            if ($site === null || ! $site->is_active) {
                throw new BusinessRuleViolation('Site inconnu ou désactivé : choisir un site actif.');
            }
            if (! DB::table('users')->where('id', $userId)->whereNull('deleted_at')->exists()) {
                throw new BusinessRuleViolation('Utilisateur inconnu.');
            }

            $existing = DB::table('user_site_roles')
                ->where('user_id', $userId)
                ->where('site_id', $siteId)
                ->lockForUpdate()
                ->first();

            $now = now('UTC');
            if ($existing === null) {
                $id = Id::generate();
                $version = 1;
                DB::table('user_site_roles')->insert([
                    'id' => $id, 'user_id' => $userId, 'site_id' => $siteId,
                    'role_id' => $role->id, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                    'created_by' => $actorId,
                ]);
            } else {
                $id = (string) $existing->id;
                $version = $existing->version + 1;
                DB::table('user_site_roles')->where('id', $existing->id)
                    ->update(['role_id' => $role->id, 'version' => $version, 'updated_at' => $now]);
            }

            $this->directors->ensureOneRemains();
            $this->dairyProducer->ensureValid();
            $this->controllers->ensureValid();

            DB::table('audit_logs')->insert([
                'id' => Id::generate(), 'site_id' => $siteId, 'user_id' => $actorId,
                'action' => 'identity.role.assigned', 'entity' => 'user_site_roles', 'entity_id' => $id,
                'before' => $existing ? json_encode(['role_id' => $existing->role_id]) : null,
                'after' => json_encode(['role' => $roleCode]), 'created_at' => $now,
            ]);

            $this->outbox->record('identity.role.assigned', 'user_site_roles', $id, $version, [
                'user_id' => $userId, 'site_id' => $siteId, 'role_code' => $roleCode,
            ], $siteId);

            return $id;
        });

        $this->resolver->flush();

        return $id;
    }
}
