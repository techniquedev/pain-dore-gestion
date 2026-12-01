<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Domain\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil selon les permissions : la vue Direction (directeur, contrôleur) va
 * au tableau de bord DG, les autres à leur page d'accueil avec leurs raccourcis.
 */
final class HomeController extends Controller
{
    public function dashboard(): RedirectResponse
    {
        return Gate::allows(Permissions::ALL_SITES) ? to_route('overview') : to_route('home');
    }

    /** Les raccourcis sont les écrans du menu partagé (props « navigation »). */
    public function home(): Response
    {
        return Inertia::render('home');
    }

    public function overview(): Response
    {
        $this->authorize(Permissions::ALL_SITES);

        return Inertia::render('overview');
    }
}
