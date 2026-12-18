<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\DemoAccountController;
use App\Modules\Identity\Application\Accounts;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Alerts;
use App\Modules\Inventory\Application\Deliveries;
use App\Modules\Inventory\Application\MaterialRequests;
use App\Modules\Inventory\Application\MovementHistory;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Application\StockOverview;
use App\Modules\Inventory\Application\WorkshopIssues;
use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\DairyRequests;
use App\Modules\Production\Application\Dispatches;
use App\Modules\Production\Application\Plans;
use App\Modules\Production\Application\Thresholds;
use App\Modules\Production\Domain\DairyRequestStatus;
use App\Modules\Sales\Application\CashBlocks;
use App\Modules\Sales\Application\Handovers;
use App\Modules\Sales\Application\SalesFigures;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil selon les permissions : la vue Direction va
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
    public function home(Request $request, StockAccess $access, StockOverview $overview, MovementHistory $history, Accounts $accounts, Deliveries $deliveries, WorkshopIssues $issues, Batches $batches, Alerts $alerts, Handovers $handovers, MoneyGuard $money, MaterialRequests $requests, Dispatches $dispatches, Plans $plans, DairyRequests $dairy, CashBlocks $blocks): Response
    {
        $userId = $this->currentUser($request)->id;
        $stock = null;
        if (Gate::allows(Permissions::STOCK_VIEW)) {
            $data = $overview->build($access->visibleSiteIds($userId));
            $stock = [
                'overview' => ['value' => $data['value'], 'below' => $data['below'], 'below_count' => $data['below_count']],
                'movementForm' => $access->movementForm($userId),
            ];
        }

        return Inertia::render('home', $money->filter($userId, [
            'stock' => $stock,
            'pendingDeliveries' => $deliveries->pending($userId),
            'pendingIssues' => $issues->pending($userId),
            'pendingHandovers' => $handovers->pending($userId),
            'openExpiries' => Gate::allows(Permissions::EXPIRY_VIEW) ? $alerts->openExpiries($userId) : 0,
            'openOpeningGaps' => Gate::allows(Permissions::SESSION_CLOSE) ? $alerts->openOpeningGaps($userId) : 0,
            'openCashAlerts' => Gate::allows(Permissions::CASH_ALERT_VIEW) && ! Gate::allows(Permissions::ALL_SITES) ? $alerts->openCash($userId) : 0,
            'blockedRegisters' => Gate::allows(Permissions::CASH_BLOCK_RELEASE) ? $blocks->toRelease($userId) : 0,
            'ovenBatches' => Gate::allows(Permissions::OVEN_OPERATE) ? count($batches->forOven($userId)) : 0,
            'doughToHand' => Gate::allows(Permissions::BAKERY_OPERATE) ? $batches->toHand($userId) : 0,
            'batchesToDispatch' => Gate::any([Permissions::OVEN_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE]) ? $batches->toDispatchCount($userId) : 0,
            'ordersToPrepare' => Gate::any([Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE]) ? $plans->openOrderCount($userId) : 0,
            'pendingArrivals' => Gate::allows(Permissions::DELIVERY_RECEIVE) ? $dispatches->pending($userId) : 0,
            'dairyToProduce' => Gate::allows(Permissions::DAIRY_OPERATE) ? $dairy->count(DairyRequestStatus::Approved) : 0,
            'pendingRequests' => Gate::allows(Permissions::ISSUE_CREATE) ? $requests->pending($userId) : 0,
            'openProductionAlerts' => Gate::allows(Permissions::PRODUCTION_ALERT_VIEW) && ! Gate::allows(Permissions::ALL_SITES) ? $alerts->openProduction($userId) : 0,
            'attention' => $this->attention($request, $access, $history, $accounts),
        ]));
    }

    /**
     * Tableau de bord Direction Générale (maquette §3). Indicateurs réels : stock des
     * matières, mouvements, alertes, production, ventes ; les autres arrivent par lot.
     * Le stock est une photo « à ce jour » ; la période filtre les mouvements, la production et les ventes.
     */
    public function overview(Request $request, StockAccess $access, StockOverview $overview, MovementHistory $history, Accounts $accounts, Alerts $alerts, Deliveries $deliveries, Batches $batches, Thresholds $thresholds, SalesFigures $figures, MoneyGuard $money, DairyRequests $dairy): Response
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

        // Tous les sites actifs Production et Boutique, même sans magasin matières.
        $sites = $access->dashboardSites($userId);
        $selected = isset($filters['site']) && in_array($filters['site'], array_column($sites, 'id'), true) ? (string) $filters['site'] : null;
        if (DemoAccountController::enabled($request) && $request->user()?->email === 'directeur@paindore.demo') {
            $default = array_column($sites, 'id', 'code')['SITE-01'] ?? null;
            if (! $request->has('site') && ! $request->boolean('all')) {
                $saved = $request->session()->get('demo_site', $default);
                $selected = in_array($saved, array_column($sites, 'id'), true) ? $saved : null;
            }
            $request->session()->put('demo_site', $selected ?? 'all');
            Inertia::share('demoFocus', $selected === null ? null : array_column($sites, null, 'id')[$selected]);
        }
        $visible = $access->visibleSiteIds($userId);
        $stock = $overview->build($selected !== null ? [$selected] : $visible);

        $siteNames = array_column($sites, null, 'id');
        $productionSites = $selected !== null ? [$selected] : array_column($sites, 'id');

        $siteRows = [];
        foreach ($sites as $site) {
            if ($selected !== null && $site['id'] !== $selected) {
                continue;
            }
            $one = $site['has_stock'] ? $overview->build([$site['id']]) : null;
            $siteRows[] = $site + ['below_count' => $one['below_count'] ?? null, 'value' => $one['value'] ?? null];
        }

        $today = CarbonImmutable::now($tz)->format('Y-m-d');
        $period = $figures->bySite($productionSites, $from->format('Y-m-d'), $to->format('Y-m-d'));
        $salesRows = [];
        foreach ($figures->bySite($productionSites, $today, $today) as $id => $day) {
            $site = $siteNames[$id];
            $salesRows[] = ['id' => $id, 'code' => $site['code'], 'name' => $site['name'], 'turnover_today' => $day['turnover']] + $period[$id];
        }

        return Inertia::render('overview', $money->filter($userId, [
            'period' => ['mode' => $mode, 'date' => $date->format('Y-m-d'), 'label' => $label],
            'sites' => array_map(fn (array $s) => ['id' => $s['id'], 'code' => $s['code'], 'name' => $s['name']], $sites),
            'selectedSite' => $selected,
            'stock' => ['value' => $stock['value'], 'below_count' => $stock['below_count'], 'below' => array_map(
                fn (array $b) => ['name' => (string) $b['name'], 'location' => (string) $b['location']], $stock['below'],
            )],
            'siteRows' => $siteRows,
            'alerts' => Gate::allows(Permissions::ALERT_MANAGE)
                ? ['open_count' => $alerts->openCount($selected), 'latest' => $alerts->list(true, $selected, 5)] : null,
            'production' => $batches->yield($productionSites, $from->format('Y-m-d'), $to->format('Y-m-d')) + [
                'minimum' => $thresholds->for($selected)['min_eps_per_bag'],
                'rows' => $batches->totals('site', $productionSites, $from->format('Y-m-d'), $to->format('Y-m-d')),
            ],
            'sales' => [
                'turnover' => array_sum(array_column($salesRows, 'turnover')), 'turnover_today' => array_sum(array_column($salesRows, 'turnover_today')),
                'tickets' => array_sum(array_column($salesRows, 'tickets')), 'rows' => $salesRows,
            ],
            'deliveryChanges' => Gate::allows(Permissions::DELIVERY_CREATE) ? $deliveries->changeRequests($userId) : null,
            'dairyRequests' => Gate::allows(Permissions::DAIRY_REQUEST_DECIDE) ? $dairy->count(DairyRequestStatus::Requested) : null,
            'movements' => $history->search($userId, $visible, ['site' => $selected, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')], 1, 10)['rows'],
            'attention' => $this->attention($request, $access, $history, $accounts),
        ]));
    }

    /**
     * Données des cartes d'action de l'accueil, en lecture seule. Une valeur
     * vaut null quand la carte n'a pas de sens pour l'utilisateur (pas le droit).
     *
     * @return array{last_movement_at: string|null, locked_accounts: int|null, can_unlock: bool}
     */
    private function attention(Request $request, StockAccess $access, MovementHistory $history, Accounts $accounts): array
    {
        $userId = $this->currentUser($request)->id;

        $lastMovement = null;
        if (Gate::allows(Permissions::STOCK_VIEW)) {
            $lastMovement = $history->search($userId, $access->visibleSiteIds($userId), [], 1, 1)['rows'][0]['occurred_at'] ?? null;
        }

        $locked = null;
        if (Gate::any([Permissions::USER_MANAGE, Permissions::USER_VIEW])) {
            $users = $accounts->users($accounts->visibleSiteIds($userId));
            $locked = count(array_filter($users, fn (array $u) => $u['locked'] && $u['is_active']));
        }

        return ['last_movement_at' => $lastMovement, 'locked_accounts' => $locked, 'can_unlock' => Gate::allows(Permissions::USER_MANAGE)];
    }
}
