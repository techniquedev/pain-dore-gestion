<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Déverrouille un compte bloqué après trop d'échecs de connexion.
 * Possible sur le central comme sur un site : le verrou est posé sur
 * l'instance où les échecs ont eu lieu.
 */
final class UnlockUser
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(string $actorId, string $userId): void
    {
        $this->authorizer->ensure($actorId, Permissions::USER_MANAGE);

        Transaction::run(function () use ($actorId, $userId) {
            $user = DB::table('users')->where('id', Id::toBytes($userId))->whereNull('deleted_at')
                ->lockForUpdate()->first(['locked_at', 'failed_login_count', 'version']);
            if ($user === null) {
                throw new BusinessRuleViolation('Utilisateur inconnu.');
            }
            if ($user->locked_at === null) {
                throw new BusinessRuleViolation("Ce compte n'est pas verrouillé.");
            }

            $version = (int) $user->version + 1;
            DB::table('users')->where('id', Id::toBytes($userId))->update([
                'locked_at' => null, 'failed_login_count' => 0, 'version' => $version, 'updated_at' => now('UTC'),
            ]);

            $this->audit->record(
                $actorId, 'identity.user.unlocked', 'users', $userId, null,
                ['locked_at' => (string) $user->locked_at, 'failed_login_count' => (int) $user->failed_login_count],
                ['locked_at' => null, 'failed_login_count' => 0],
            );
            $this->outbox->record('identity.user.unlocked', 'users', $userId, $version, ['locked_at' => null], null);
        });
    }
}
