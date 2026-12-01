<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Application\StockOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    /**
     * Raccourcis = écrans du menu partagé (props « navigation »). Avec l'accès
     * aux stocks (magasiniers, gérant) : cartes de stock de ses sites et
     * « Nouveau mouvement ».
     */
    public function home(Request $request, StockAccess $access, StockOverview $overview): Response
    {
        $stock = null;
        if (Gate::allows(Permissions::STOCK_VIEW)) {
            $userId = $this->currentUser($request)->id;
            $data = $overview->build($access->visibleSiteIds($userId));
            $stock = [
                'overview' => ['value' => $data['value'], 'below' => $data['below'], 'below_count' => $data['below_count']],
                'movementForm' => $access->movementForm($userId),
            ];
        }

        return Inertia::render('home', ['stock' => $stock]);
    }

    public function overview(): Response
    {
        $this->authorize(Permissions::ALL_SITES);

        return Inertia::render('overview');
    }
}
