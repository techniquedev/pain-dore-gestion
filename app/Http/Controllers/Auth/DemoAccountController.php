<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Application\Actions\RecordLoginAttempt;
use App\Modules\Identity\Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class DemoAccountController extends Controller
{
    private const PROFILES = [
        'magasinier.central@paindore.demo' => 'Magasinier général',
        'agent.site2@paindore.demo' => 'Agent commercial · Boutique A',
        'responsable.production@paindore.demo' => 'Responsable de production',
        'responsable.production.site2@paindore.demo' => 'Responsable de production · Boutique A',
        'boulanger@paindore.demo' => 'Boulanger',
        'enfourneur@paindore.demo' => 'Enfourneur',
        'patissiere@paindore.demo' => 'Pâtissière',
        'laitier@paindore.demo' => 'Producteur laitier',
        'caissiere.site1@paindore.demo' => 'Caissière',
        'boutiquier@paindore.demo' => 'Boutiquier · Boutique A',
        'controleur.site1@paindore.demo' => 'Contrôleur',
        'controleur.site2@paindore.demo' => 'Contrôleur · Boutique A',
        'gerant.site1@paindore.demo' => 'Gérant',
        'directeur@paindore.demo' => 'Directeur général',
    ];

    public static function enabled(Request $request): bool
    {
        return app()->environment('local')
            && config('pain_dore.demo_login') === true
            && DemoSeeder::hasSecrets()
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    /** @return list<array{id: string, name: string}> */
    public static function options(Request $request): array
    {
        if (! self::enabled($request)) {
            return [];
        }

        return array_values(self::eligible()->get(['id', 'email'])->sortBy(fn (User $user) => array_search($user->email, array_keys(self::PROFILES), true))
            ->map(fn (User $user) => ['id' => $user->id, 'name' => self::PROFILES[$user->email]])->all());
    }

    /** @return Builder<User> */
    private static function eligible(): Builder
    {
        return User::query()->whereIn('email', array_keys(self::PROFILES))
            ->where('is_active', true)->whereNull('locked_at');
    }

    public function store(Request $request, RecordLoginAttempt $attempts): Response
    {
        // Comptes de démo purgés (demo:purge) : la route n'existe plus, même en local.
        abort_unless(self::enabled($request) && self::eligible()->exists(), 404);
        $data = $request->validate(['account' => ['required', 'uuid']]);
        $target = self::eligible()->whereKey($data['account'])->first();
        if ($target === null || ! password_verify(DemoSeeder::password(), $target->getAuthPassword())) {
            throw ValidationException::withMessages(['account' => 'Ce compte de démonstration est indisponible.']);
        }

        $guard = Auth::guard('web');
        if ($guard->check()) {
            $guard->logoutCurrentDevice();
        }
        $request->session()->invalidate();
        $guard->login($target);
        $request->session()->regenerate();
        Inertia::clearHistory();
        $attempts->succeeded($target->id);

        return Inertia::location(route('dashboard'));
    }
}
