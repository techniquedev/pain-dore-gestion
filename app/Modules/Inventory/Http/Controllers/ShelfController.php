<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\MoveBetweenLocations;
use App\Modules\Inventory\Application\Actions\StockShelf;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Shelving;
use App\Modules\Shared\Domain\StockLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Stocks › Mise en rayon : magasinier général et gérant du site principal, direction ; déplacement : direction seule. */
final class ShelfController extends Controller
{
    private const LINES = [
        'lines' => ['required', 'array', 'min:1', 'max:50'],
        'lines.*.product_id' => ['required', 'uuid'],
        'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],     // pièces entières pour un produit fini (ShelfTransfer)
        'lines.*.lot_id' => ['nullable', 'uuid'],
    ];

    private const ATTRIBUTES = [
        'from_warehouse_id' => 'emplacement de départ', 'reason' => 'motif', 'lines' => 'produits',
        'lines.*.product_id' => 'produit', 'lines.*.quantity' => 'quantité', 'lines.*.lot_id' => 'lot', 'lines.*.location' => 'emplacement d’arrivée',
    ];

    public function index(Request $request, Shelving $shelving): Response
    {
        $userId = $this->currentUser($request)->id;
        abort_unless($shelving->canOpen($userId), 403);

        return Inertia::render('stocks/shelf', ['form' => $shelving->form($userId), 'recent' => $shelving->recent($userId)]);
    }

    public function store(Request $request, StockShelf $action): RedirectResponse
    {
        $this->authorize(Permissions::SHELF_STOCK);
        $data = $request->validate([...self::LINES, ...$this->location()], [], self::ATTRIBUTES);
        $action->handle($this->currentUser($request)->id, $this->lines($data));

        return back()->with('success', 'Mise en rayon enregistrée.');
    }

    public function move(Request $request, MoveBetweenLocations $action): RedirectResponse
    {
        $this->authorize(Permissions::SHELF_MOVE);
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:'.MoveBetweenLocations::REASON_MAX],
            ...self::LINES, ...$this->location(),
        ], ['reason.required' => 'Le motif du déplacement est obligatoire.'], self::ATTRIBUTES);
        $action->handle($this->currentUser($request)->id, (string) $data['from_warehouse_id'], $this->lines($data), (string) $data['reason']);

        return back()->with('success', 'Déplacement enregistré.');
    }

    /** @return array<string, list<mixed>> */
    private function location(): array
    {
        return ['lines.*.location' => ['required', Rule::in(StockLocation::values())]];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<DeliveryLine>
     */
    private function lines(array $data): array
    {
        return array_map(fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], MovementLine::UNIT_STOCK,
            $l['lot_id'] ?? null, (string) $l['location']), array_values((array) $data['lines']));
    }
}
