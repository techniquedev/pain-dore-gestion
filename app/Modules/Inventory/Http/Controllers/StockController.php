<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Actions\SetStockMinimum;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\MovementHistory;
use App\Modules\Inventory\Application\StockAccess;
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
    public function index(Request $request, StockAccess $access, StockOverview $overview): Response
    {
        $this->authorize(Permissions::STOCK_VIEW);
        $userId = $this->currentUser($request)->id;
        $sites = $access->filterSites($userId);
        $selected = $request->query('site');
        $selected = is_string($selected) && in_array($selected, array_column($sites, 'id'), true) ? $selected : null;
        $visible = $access->visibleSiteIds($userId);

        return Inertia::render('stocks/index', [
            'overview' => $overview->build($selected !== null ? [$selected] : $visible),
            'sites' => $sites,
            'selectedSite' => $selected,
            'consolidated' => $visible === null,
            'movementForm' => $access->movementForm($userId),
            'can' => ['minimum' => Gate::allows(Permissions::MINIMUM_MANAGE)],
        ]);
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
        $form = $access->movementForm($userId);

        return Inertia::render('stocks/movements', [
            'history' => $history->search($access->visibleSiteIds($userId), $filters, (int) ($filters['page'] ?? 1)),
            'filters' => array_merge(array_fill_keys(['site', 'warehouse', 'product', 'type', 'from', 'to'], null), array_diff_key($filters, ['page' => true])),
            'sites' => $access->filterSites($userId),
            'types' => array_map(fn (MovementType $t) => ['value' => $t->value, 'label' => $t->label()], MovementType::cases()),
            'movementForm' => $form,
        ]);
    }

    public function store(RecordMovementRequest $request, RecordStockMovement $action): RedirectResponse
    {
        $data = $request->validated();
        $type = MovementType::from((string) $data['type']);
        $lines = array_map(fn (array $line) => new MovementLine(
            warehouseId: (string) $data['warehouse_id'],
            productId: (string) $line['product_id'],
            type: $type,
            quantity: (string) $line['quantity'],
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
            unit: (string) $line['unit'],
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
