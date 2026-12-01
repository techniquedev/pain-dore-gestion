<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Navigation;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Données partagées par toutes les pages : profil (rôle, site, permissions),
     * menu calculé depuis les permissions, messages flash.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $profile = null;
        $navigation = [];
        if ($user !== null) {
            $profile = app(Accounts::class)->profile((string) $user->getAuthIdentifier());
            $navigation = app(Navigation::class)->for($profile['permissions']);
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => ['user' => $profile],
            'navigation' => $navigation,
            'flash' => ['success' => $request->session()->get('success')],
        ];
    }
}
