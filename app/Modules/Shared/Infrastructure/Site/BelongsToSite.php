<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Site;

/**
 * À utiliser sur tout modèle d'une table multisite.
 * Ajoute le scope global SiteScope (filtrage technique, pas de règle métier).
 */
trait BelongsToSite
{
    public static function bootBelongsToSite(): void
    {
        static::addGlobalScope(new SiteScope());
    }
}
