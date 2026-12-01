<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Domain\SiteType;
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
    public const SITE_CODE_PATTERN = '/^[A-Z0-9_-]{2,20}$/';

    public function __construct(
        private readonly CreateUser $createUser,
        private readonly Outbox $outbox,
    ) {}

    /** @return array{site_id: string, user_id: string, site_created: bool} */
    public function handle(string $siteCode, ?string $siteName, UserData $user): array
    {
        $siteCode = mb_strtoupper(trim($siteCode));
        if (preg_match(self::SITE_CODE_PATTERN, $siteCode) !== 1) {
            throw new BusinessRuleViolation('Code de site invalide : 2 à 20 caractères parmi A-Z, 0-9, « - » et « _ ».');
        }

        return Transaction::run(function () use ($siteCode, $siteName, $user) {
            $now = now('UTC');
            $site = DB::table('sites')->where('code', $siteCode)->lockForUpdate()->first();

            if ($site !== null && $site->deleted_at !== null) {
                throw new BusinessRuleViolation("Le site {$siteCode} a été supprimé : choisir un autre code.");
            }

            $siteCreated = $site === null;
            if ($siteCreated) {
                $name = trim((string) $siteName);
                if ($name === '' || mb_strlen($name) > 255) {
                    throw new BusinessRuleViolation('Le nom du site est obligatoire (255 caractères au plus).');
                }
                $siteId = Id::generate();
                DB::table('sites')->insert([
                    'id' => Id::toBytes($siteId), 'code' => $siteCode, 'name' => $name, 'type' => SiteType::Headquarters->value,
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } else {
                $siteId = (string) Id::fromBytes($site->id);
            }

            $role = DB::table('roles')->where('code', Permissions::BOOTSTRAP_ROLE)->whereNull('deleted_at')->first();
            if ($role === null) {
                throw new BusinessRuleViolation('Rôle « '.Permissions::BOOTSTRAP_ROLE.' » absent : lancer IdentitySeeder.');
            }

            $created = $this->createUser->handle(null, $user);

            $assignmentId = Id::generate();
            DB::table('user_site_roles')->insert([
                'id' => Id::toBytes($assignmentId), 'user_id' => Id::toBytes($created->id),
                'site_id' => Id::toBytes($siteId), 'role_id' => $role->id,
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

            return ['site_id' => $siteId, 'user_id' => $created->id, 'site_created' => $siteCreated];
        });
    }

    /** @param array<string, mixed> $after */
    private function audit(string $action, string $entity, string $entityId, string $siteId, string $userId, array $after): void
    {
        DB::table('audit_logs')->insert([
            'id' => Id::toBytes(Id::generate()),
            'site_id' => Id::toBytes($siteId),
            'user_id' => Id::toBytes($userId),   // amorçage : l'auteur est le compte créé
            'action' => $action,
            'entity' => $entity,
            'entity_id' => Id::toBytes($entityId),
            'before' => null,
            'after' => json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now('UTC'),
        ]);
    }
}
