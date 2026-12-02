<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PWA : chaque réponse authentifiée porte l'identifiant de l'utilisateur (en-tête X-PD-User).
 *
 * Le service worker (public/sw-data.js) range les pages consultables hors connexion dans des
 * caches nommés par utilisateur et supprime ceux du précédent quand l'identifiant change. Une
 * réponse sans cet en-tête (page de connexion) vide toutes les données hors connexion de l'appareil.
 */
final class TagOfflineUser
{
    public const HEADER = 'X-PD-User';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        if ($user !== null) {
            $response->headers->set(self::HEADER, (string) $user->getAuthIdentifier());
        }

        return $response;
    }
}
