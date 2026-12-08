<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\MoneyGuard;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Actions\SetStockMinimum;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\MovementHistory;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Application\StockEvolution;
use App\Modules\Inventory\Application\StockLots;
use App\Modules\Inventory\Application\StockOverview;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Inventory\Http\Requests\RecordMovementRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Stocks › Magasin & stocks et Stocks › Mouvements. */
final class StockController extends Controller
{
    public function index(Request $request, StockAccess $access, StockOverview $overview, MoneyGuard $money): Response
    {
        $this->authorize(Permissions::STOCK_VIEW);
        $userId = $this->currentUser($request)->id;
        $sites = $access->filterSites($userId);
        $selected = $request->query('site');
        $selected = is_string($selected) && in_array($selected, array_column($sites, 'id'), true) ? $selected : null;
        $visible = $access->visibleSiteIds($userId);

        $seesFinished = $access->seesFinished($userId);
        $tab = $seesFinished && $request->query('tab') === 'finished' ? 'finished' : 'raw';
        $scope = $selected !== null ? [$selected] : $visible;

        return Inertia::render('stocks/index', $money->filter($userId, [
            'tab' => $tab,
            'overview' => $tab === 'finished' ? $overview->finished($scope) : $overview->build($scope),
            'sites' => $sites,
            'selectedSite' => $selected,
            'consolidated' => $visible === null,
            'movementForm' => $access->movementForm($userId),
            'can' => ['minimum' => Gate::allows(Permissions::MINIMUM_MANAGE), 'view_values' => $money->allows($userId), 'view_finished' => $seesFinished],
        ]));
    }

    public function movements(Request $request, StockAccess $access, MovementHistory $history): Response
    {
        $this->authorize(Permissions::STOCK_VIEW);
        $filters = $request->validate([
            'site' => ['nullable', 'uuid'], 'warehouse' => ['nullable', 'uuid'], 'product' => ['nullable', 'uuid'],
            'type' => ['nullable', 'in:in,out,adjustment,transfer_out,transfer_in,count'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $userId = $this->currentUser($request)->id;

        return Inertia::render('stocks/movements', [
            'history' => $history->search($userId, $access->visibleSiteIds($userId), $filters, (int) ($filters['page'] ?? 1)),
            'filters' => array_merge(array_fill_keys(['site', 'warehouse', 'product', 'type', 'from', 'to'], null), array_diff_key($filters, ['page' => true])),
            'sites' => $access->filterSites($userId),
            'types' => array_map(fn (MovementType $t) => ['value' => $t->value, 'label' => $t->label()], MovementType::cases()),
            'warehouses' => $access->warehouses($userId),
            'products' => $access->productOptions($userId),
            'movementForm' => $access->movementForm($userId),
        ]);
    }

    /** Stocks › Évolution : un produit, mois par mois ; montants pour la direction seulement. */
    public function evolution(Request $request, StockAccess $access, StockEvolution $evolution, MoneyGuard $money): Response
    {
        $this->authorize(Permissions::STOCK_VIEW);
        $filters = $request->validate([
            'type' => ['nullable', 'in:raw,finished'], 'product' => ['nullable', 'uuid'],
            'site' => ['nullable', 'uuid'], 'warehouse' => ['nullable', 'uuid'],
        ]);
        $userId = $this->currentUser($request)->id;
        $seesFinished = $access->seesFinished($userId);
        $type = $seesFinished ? (string) ($filters['type'] ?? 'raw') : 'raw';
        $products = array_values(array_filter($access->productOptions($userId), fn (array $p) => $p['type'] === $type));
        $product = array_column($products, null, 'id')[$filters['product'] ?? ''] ?? $products[0] ?? null;
        $sites = $access->filterSites($userId);
        $site = in_array($filters['site'] ?? null, array_column($sites, 'id'), true) ? (string) $filters['site'] : null;
        $warehouses = array_values(array_filter($access->warehouses($userId), fn (array $w) => $site === null || $w['site_id'] === $site));
        $warehouse = in_array($filters['warehouse'] ?? null, array_column($warehouses, 'id'), true) ? (string) $filters['warehouse'] : null;

        // Vue d'un site : livraisons à part, pour qui peut les voir ; sinon comprises dans les entrées et sorties.
        $scope = $site !== null ? [$site] : $access->visibleSiteIds($userId);
        $single = $warehouse !== null || ($scope !== null && count($scope) === 1);

        return Inertia::render('stocks/evolution', $money->filter($userId, [
            'filters' => ['type' => $type, 'product' => $product['id'] ?? null, 'site' => $site, 'warehouse' => $warehouse],
            'products' => $products,
            'sites' => $sites,
            'warehouses' => $warehouses,
            'months' => $product === null ? []
                : $evolution->build($scope, (string) $product['id'], $warehouse, $single && $seesFinished, $single && Gate::allows(Permissions::DELIVERY_VIEW_SENT)),
            'can' => ['view_values' => $money->allows($userId), 'view_finished' => $seesFinished],
        ]));
    }

    public function store(RecordMovementRequest $request, RecordStockMovement $action, StockLots $lots): RedirectResponse
    {
        $data = $request->validated();
        $scrap = $data['type'] === 'scrap';
        $type = $scrap ? MovementType::Out : MovementType::from((string) $data['type']);
        $lines = array_map(fn (array $line) => new MovementLine(
            warehouseId: (string) $data['warehouse_id'],
            productId: (string) $line['product_id'],
            type: $type,
            quantity: (string) $line['quantity'],
            reason: isset($data['reason']) ? ($scrap ? 'Rebut : ' : '').$data['reason'] : null,
            unit: (string) $line['unit'],
            firstLot: $type === MovementType::Out ? $lots->chosen($line['lot_id'] ?? null, (string) $data['warehouse_id'], (string) $line['product_id']) : null,
            scrap: $scrap,
        ), array_values((array) $data['lines']));

        $action->handle($this->currentUser($request)->id, $lines);

        return back()->with('success', count($lines) === 1 ? 'Mouvement enregistré.' : count($lines).' mouvements enregistrés.');
    }

    public function minimum(Request $request, SetStockMinimum $action): RedirectResponse
    {
        $this->authorize(Permissions::MINIMUM_MANAGE);
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'product_id' => ['required', 'uuid'],
            'quantity' => ['nullable', 'regex:/^\d+([.,]\d{1,3})?$/'],
        ], [], ['quantity' => 'minimum']);

        $action->handle($this->currentUser($request)->id, (string) $data['site_id'], (string) $data['product_id'],
            isset($data['quantity']) && $data['quantity'] !== '' ? (string) $data['quantity'] : null);

        return back()->with('success', 'Minimum du site enregistré.');
    }
}
