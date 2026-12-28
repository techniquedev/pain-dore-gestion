<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\DemoAccountController;
use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\Navigation;
use App\Modules\Identity\Application\Sites;
use App\Modules\Shared\Infrastructure\Site\CurrentSite;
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
        if ($user?->email === 'agent.site2@paindore.demo'
            && (DemoAccountController::enabled($request) || config('pain_dore.demo_boutique_scope') === true)) {
            $boutique = app(Sites::class)->findByCode('SITE-02');
            if ($boutique !== null && $boutique['is_active'] && ! $boutique['deleted']
                && $user->siteRoles()->where('site_id', $boutique['id'])->exists()) {
                app(CurrentSite::class)->set($boutique['id']);
            }
        }

        $profile = null;
        $navigation = [];
        if ($user !== null) {
            $profile = app(Accounts::class)->profile((string) $user->getAuthIdentifier());
            $navigation = app(Navigation::class)->for($profile['id'], $profile['permissions']);
        }

        $focus = null;
        if (DemoAccountController::enabled($request) && $user?->email === 'directeur@paindore.demo') {
            $sites = app(Sites::class);
            $id = $request->session()->get('demo_site', config('pain_dore.site_id'));
            $focus = is_string($id) && $id !== 'all' ? $sites->find($id) : null;
            if ($focus !== null) {
                $request->attributes->set('demo_site', $focus['id']);
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'siteLabel' => is_string(config('pain_dore.site_label')) && trim(config('pain_dore.site_label')) !== '' ? trim(config('pain_dore.site_label')) : null,
            'auth' => ['user' => $profile],
            'demoFocus' => $focus,
            'demoAccounts' => fn () => DemoAccountController::options($request),
            'navigation' => $navigation,
            'flash' => ['success' => $request->session()->get('success')],
        ];
    }
}
