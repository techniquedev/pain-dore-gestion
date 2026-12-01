<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\Authorizer;
use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Crée un compte utilisateur. Une transaction : utilisateur + audit + outbox.
 * Le mot de passe est reçu en clair et haché (Argon2id) par le cast 'hashed' ;
 * le PIN (4 à 6 chiffres, facultatif ici, exigé par l'écran) est haché de même.
 *
 * $actorId null = amorçage (aucun utilisateur n'existe encore pour autoriser
 * l'opération) : accepté uniquement en console, jamais depuis une requête HTTP.
 */
final class CreateUser
{
    public const MIN_PASSWORD_LENGTH = 8;

    public const PIN_PATTERN = '/^\d{4,6}$/';

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Outbox $outbox,
    ) {}

    public function handle(?string $actorId, UserData $data): User
    {
        if ($actorId === null) {
            if (! App::runningInConsole()) {
                throw new AuthorizationException('Création de compte sans auteur réservée aux commandes console.');
            }
        } else {
            $this->authorizer->ensure($actorId, Permissions::USER_MANAGE);
        }

        $name = trim($data->name);
        $email = mb_strtolower(trim($data->email));
        $phone = $data->phone === null || trim($data->phone) === '' ? null : trim($data->phone);

        if ($name === '' || mb_strlen($name) > 255) {
            throw new BusinessRuleViolation('Le nom est obligatoire (255 caractères au plus).');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            throw new BusinessRuleViolation("Adresse e-mail invalide : {$email}");
        }
        if (mb_strlen($data->password) < self::MIN_PASSWORD_LENGTH) {
            throw new BusinessRuleViolation('Le mot de passe doit contenir au moins '.self::MIN_PASSWORD_LENGTH.' caractères.');
        }
        if ($data->pin !== null && preg_match(self::PIN_PATTERN, $data->pin) !== 1) {
            throw new BusinessRuleViolation('Le code PIN doit contenir 4 à 6 chiffres.');
        }

        // Hachage hors transaction (Argon2id est volontairement lent).
        $pinHash = $data->pin === null ? null : Hash::make($data->pin);

        return Transaction::run(function () use ($actorId, $data, $name, $email, $phone, $pinHash) {
            // Comptes supprimés compris : la contrainte UNIQUE porte sur toute la table.
            if (User::withTrashed()->where('email', $email)->exists()) {
                throw new BusinessRuleViolation("Un compte existe déjà avec l'adresse {$email}.");
            }

            $user = new User;
            $user->fill([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password' => $data->password,
                'is_active' => true,
            ]);
            $user->pin_hash = $pinHash;
            $user->created_by = $actorId;

            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                // Création simultanée de la même adresse.
                throw new BusinessRuleViolation("Un compte existe déjà avec l'adresse {$email}.");
            }

            $after = ['name' => $name, 'email' => $email, 'phone' => $phone, 'is_active' => true];

            DB::table('audit_logs')->insert([
                'id' => Id::toBytes(Id::generate()),
                'site_id' => null,
                'user_id' => Id::toBytes($actorId),
                'action' => 'identity.user.created',
                'entity' => 'users',
                'entity_id' => Id::toBytes($user->id),
                'before' => null,
                'after' => json_encode($after + ['has_pin' => $pinHash !== null], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),   // jamais de secret
                'created_at' => now('UTC'),
            ]);

            // Les hachages sont synchronisés vers les sites (connexion hors ligne), jamais les secrets en clair.
            $this->outbox->record('identity.user.created', 'users', $user->id, 1, $after + [
                'password_hash' => $user->getAuthPassword(),
                'pin_hash' => $pinHash,
            ], null);

            return $user;
        });
    }
}
