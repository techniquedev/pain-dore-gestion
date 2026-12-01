<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\MovementHistory;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Application\StockOverview;
use Carbon\CarbonImmutable;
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
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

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

    /**
     * Tableau de bord Direction Générale (maquette §3). Indicateurs réels de la
     * semaine 2 : stock des matières et mouvements ; les autres arrivent par lot.
     * Le stock est une photo « à ce jour » ; la période filtre les mouvements.
     */
    public function overview(Request $request, StockAccess $access, StockOverview $overview, MovementHistory $history): Response
    {
        $this->authorize(Permissions::ALL_SITES);
        $filters = $request->validate([
            'site' => ['nullable', 'uuid'], 'mode' => ['nullable', 'in:day,month,year'], 'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $userId = $this->currentUser($request)->id;
        $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');

        $mode = (string) ($filters['mode'] ?? 'day');
        $date = isset($filters['date']) ? CarbonImmutable::parse((string) $filters['date'], $tz) : CarbonImmutable::now($tz);
        [$from, $to, $label] = match ($mode) {
            'month' => [$date->startOfMonth(), $date->endOfMonth(), self::MONTHS[$date->month - 1].' '.$date->year],
            'year' => [$date->startOfYear(), $date->endOfYear(), $date->format('Y')],
            default => [$date, $date, $date->format('d/m/Y')],
        };

        $sites = $access->filterSites($userId);
        $selected = isset($filters['site']) && in_array($filters['site'], array_column($sites, 'id'), true) ? (string) $filters['site'] : null;
        $visible = $access->visibleSiteIds($userId);
        $stock = $overview->build($selected !== null ? [$selected] : $visible);

        $siteRows = [];
        foreach ($sites as $site) {
            if ($selected !== null && $site['id'] !== $selected) {
                continue;
            }
            $one = $overview->build([$site['id']]);
            $siteRows[] = $site + ['below_count' => $one['below_count'], 'value' => $one['value']];
        }

        return Inertia::render('overview', [
            'period' => ['mode' => $mode, 'date' => $date->format('Y-m-d'), 'label' => $label],
            'sites' => $sites,
            'selectedSite' => $selected,
            'stock' => ['value' => $stock['value'], 'below_count' => $stock['below_count'], 'below' => array_map(
                fn (array $b) => ['name' => (string) $b['name'], 'location' => (string) $b['location']], $stock['below'],
            )],
            'siteRows' => $siteRows,
            'movements' => $history->search($visible, ['site' => $selected, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')], 1, 10)['rows'],
        ]);
    }
}
