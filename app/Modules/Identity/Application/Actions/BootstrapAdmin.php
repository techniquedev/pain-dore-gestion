<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
use App\Modules\Shared\Application\CodeGenerator;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Amorçage : crée (si besoin) un site, le premier administrateur via
 * CreateUser, et lui attribue le rôle « director » (Directeur Général) sur ce site.
 * Un site créé ici est de type « headquarters » (Direction Générale).
 * Utilisée par la commande user:create-admin. Le rôle est écrit directement :
 * AssignRole est réservée au central et exige un acteur déjà administrateur.
 * Tout ou rien : une seule transaction.
 */
final class BootstrapAdmin
{
    public function __construct(
        private readonly CreateUser $createUser,
        private readonly Outbox $outbox,
        private readonly CodeGenerator $codes,
    ) {}

    /**
     * @param  string|null  $siteCode  site existant, ou null pour en créer un (code attribué par le système)
     * @return array{site_id: string, site_code: string, user_id: string, site_created: bool}
     */
    public function handle(?string $siteCode, ?string $siteName, UserData $user): array
    {
        $siteCode = $siteCode === null ? null : mb_strtoupper(trim($siteCode));

        return Transaction::run(function () use ($siteCode, $siteName, $user) {
            $now = now('UTC');
            $site = $siteCode === null ? null : DB::table('sites')->where('code', $siteCode)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($siteCode !== null && $site === null) {
                throw new BusinessRuleViolation("Site inconnu : {$siteCode}");
            }

            $siteCreated = $site === null;
            if ($siteCreated) {
                $name = trim((string) $siteName);
                if ($name === '' || mb_strlen($name) > 255) {
                    throw new BusinessRuleViolation('Le nom du site est obligatoire (255 caractères au plus).');
                }
                $siteId = Id::generate();
                $siteCode = $this->codes->site();
                DB::table('sites')->insert([
                    'id' => $siteId, 'code' => $siteCode, 'name' => $name, 'type' => SiteType::Headquarters->value,
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } else {
                $siteId = (string) $site->id;
            }

            $role = DB::table('roles')->where('code', Permissions::BOOTSTRAP_ROLE)->whereNull('deleted_at')->first();
            if ($role === null) {
                throw new BusinessRuleViolation('Rôle « '.Permissions::BOOTSTRAP_ROLE.' » absent : lancer IdentitySeeder.');
            }

            $created = $this->createUser->handle(null, $user);

            $assignmentId = Id::generate();
            DB::table('user_site_roles')->insert([
                'id' => $assignmentId, 'user_id' => $created->id,
                'site_id' => $siteId, 'role_id' => $role->id,
                'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);

            if ($siteCreated) {
                $this->audit('identity.site.created', 'sites', $siteId, $siteId, $created->id, ['code' => $siteCode, 'name' => trim((string) $siteName), 'type' => SiteType::Headquarters->value]);
                $this->outbox->record('identity.site.created', 'sites', $siteId, 1, [
                    'code' => $siteCode, 'name' => trim((string) $siteName), 'type' => SiteType::Headquarters->value,
                ], $siteId);
            }

            $this->audit('identity.role.assigned', 'user_site_roles', $assignmentId, $siteId, $created->id, ['role' => Permissions::BOOTSTRAP_ROLE, 'bootstrap' => true]);
            $this->outbox->record('identity.role.assigned', 'user_site_roles', $assignmentId, 1, [
                'user_id' => $created->id, 'site_id' => $siteId, 'role_code' => Permissions::BOOTSTRAP_ROLE,
            ], $siteId);

            return ['site_id' => $siteId, 'site_code' => (string) $siteCode, 'user_id' => $created->id, 'site_created' => $siteCreated];
        });
    }

    /** @param array<string, mixed> $after */
    private function audit(string $action, string $entity, string $entityId, string $siteId, string $userId, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => Id::generate(),
            'site_id' => $siteId,
            'user_id' => $userId,   // amorçage : l'auteur est le compte créé
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'before' => null,
            'after' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now('UTC'),
        ]);
    }
}
