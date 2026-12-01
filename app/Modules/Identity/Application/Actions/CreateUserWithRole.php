<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\Data\UserData;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Shared\Application\Transaction;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;

/**
 * Écran Administration › Utilisateurs : crée le compte et lui attribue son
 * rôle sur un site, tout ou rien. Comme AssignRole, uniquement sur le central
 * (en développement local : APP_ROLE=central).
 */
final class CreateUserWithRole
{
    public function __construct(
        private readonly CreateUser $createUser,
        private readonly AssignRole $assignRole,
        private readonly CurrentSite $currentSite,
    ) {}

    public function handle(string $actorId, UserData $data, string $siteId, string $roleCode): User
    {
        if (! $this->currentSite->isCentral()) {
            throw new BusinessRuleViolation('La création des comptes se fait uniquement en ligne, sur le central.');
        }
        if ($data->pin === null) {
            throw new BusinessRuleViolation('Le code PIN est obligatoire (4 à 6 chiffres).');
        }

        return Transaction::run(function () use ($actorId, $data, $siteId, $roleCode) {
            $user = $this->createUser->handle($actorId, $data);
            $this->assignRole->handle($actorId, $user->id, $siteId, $roleCode);

            return $user;
        });
    }
}
