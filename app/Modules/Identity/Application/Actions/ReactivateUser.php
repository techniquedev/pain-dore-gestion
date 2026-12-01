<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

/** Réactive un compte désactivé. */
final class ReactivateUser
{
    public function __construct(private readonly ChangeUserStatus $status) {}

    public function handle(string $actorId, string $userId): void
    {
        $this->status->handle($actorId, $userId, active: true);
    }
}
