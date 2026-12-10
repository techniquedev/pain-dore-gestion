<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\Auth\PermissionResolver;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Revérification des droits dans les Actions (le contrôleur a déjà fait
 * authorize(), l'écran a masqué ; l'Action vérifie une dernière fois).
 * Interface publique du module Identity pour les autres modules.
 */
final class Authorizer
{
    public function __construct(private readonly PermissionResolver $resolver) {}

    public function allows(string $userId, string $permission, ?string $siteId = null): bool
    {
        return $this->resolver->has($userId, $permission, $siteId);
    }

    /** Permission tenue sur au moins un site, quel que soit le site courant. */
    public function holdsAnywhere(string $userId, string $permission): bool
    {
        return isset($this->resolver->permissionsFor($userId, null)[$permission]);
    }

    /** @throws AuthorizationException */
    public function ensure(string $userId, string $permission, ?string $siteId = null): void
    {
        if (! $this->resolver->has($userId, $permission, $siteId)) {
            throw new AuthorizationException("Permission refusée : {$permission}");
        }
    }
}
