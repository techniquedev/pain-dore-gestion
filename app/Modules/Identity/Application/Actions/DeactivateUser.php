<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

/** Désactive un compte : il ne peut plus se connecter. Son historique est conservé. */
final class DeactivateUser
{
    public function __construct(private readonly ChangeUserStatus $status) {}

    public function handle(string $actorId, string $userId): void
    {
        $this->status->handle($actorId, $userId, active: false);
    }
}
