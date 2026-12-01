<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\AuditTrail;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\Id;
use Illuminate\Support\Facades\DB;

/**
 * Suivi des connexions d'un compte existant, appelé par l'écran de connexion
 * (sans auteur : la personne n'est pas encore authentifiée).
 * - échec : compteur + 1 ; au 5e échec consécutif, le compte est verrouillé
 *   jusqu'à son déverrouillage par le directeur (UnlockUser) ;
 * - succès : compteur remis à zéro, date de dernière connexion enregistrée.
 */
final class RecordLoginAttempt
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly AuditTrail $audit,
    ) {}

    public static function maxFailures(): int
    {
        return (int) config('pain_dore.security.max_failed_logins', 5);
    }

    /** @return bool true si cet échec verrouille le compte */
    public function failed(string $userId): bool
    {
        return Transaction::run(function () use ($userId) {
            $user = DB::table('users')->where('id', Id::toBytes($userId))->lockForUpdate()
                ->first(['failed_login_count', 'locked_at', 'version']);
            if ($user === null || $user->locked_at !== null) {
                return false;
            }

            $count = (int) $user->failed_login_count + 1;
            $lock = $count >= self::maxFailures();
            $now = now('UTC');
            $changes = ['failed_login_count' => min($count, 255)];
            if ($lock) {
                $changes += ['locked_at' => $now, 'version' => (int) $user->version + 1, 'updated_at' => $now];
            }
            DB::table('users')->where('id', Id::toBytes($userId))->update($changes);

            if ($lock) {
                $this->audit->record(null, 'identity.user.locked', 'users', $userId, null, null, ['failed_login_count' => $count]);
                $this->outbox->record('identity.user.locked', 'users', $userId, (int) $user->version + 1, [
                    'locked_at' => $now->format('Y-m-d H:i:s.u'),
                ], null);
            }

            return $lock;
        });
    }

    public function succeeded(string $userId): void
    {
        Transaction::run(function () use ($userId) {
            DB::table('users')->where('id', Id::toBytes($userId))->update([
                'failed_login_count' => 0, 'last_login_at' => now('UTC'),
            ]);
        });
    }
}
