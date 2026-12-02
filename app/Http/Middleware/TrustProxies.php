<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Proxys de confiance lus dans la configuration (TRUSTED_PROXIES), au moment de la requête :
 * vide par défaut (localhost, serveurs de site : rien ne change) ; « * » pendant une démonstration
 * derrière un tunnel HTTPS (docs/demo-pwa.md), pour que Laravel lise X-Forwarded-Proto/Host
 * et génère des URL en https.
 */
final class TrustProxies extends Middleware
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $configured = config('app.trusted_proxies');
        if (! is_string($configured) || trim($configured) === '') {
            return parent::proxies();
        }

        return trim($configured) === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $configured))));
    }
}
