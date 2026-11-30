<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Site;

/**
 * Site courant de l'instance.
 * - APP_ROLE=site    : l'id du site, fixé à l'installation (site:register).
 * - APP_ROLE=central : null, le central voit tous les sites.
 */
final class CurrentSite
{
    public function __construct(
        private readonly string $role,
        private ?string $siteId,
    ) {
    }

    public function role(): string
    {
        return $this->role;
    }

    public function isCentral(): bool
    {
        return $this->role === 'central';
    }

    public function isSite(): bool
    {
        return $this->role === 'site';
    }

    public function id(): ?string
    {
        return $this->siteId;
    }

    /** Pour les tests et la commande site:register uniquement. */
    public function set(?string $siteId): void
    {
        $this->siteId = $siteId;
    }
}
