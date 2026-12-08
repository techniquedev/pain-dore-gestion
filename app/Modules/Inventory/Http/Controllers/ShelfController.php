<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\StockShelf;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Shelving;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Stocks › Mise en rayon : magasinier de site, gérant, direction. */
final class ShelfController extends Controller
{
    public function index(Request $request, Shelving $shelving): Response
    {
        $this->authorize(Permissions::SHELF_STOCK);
        $userId = $this->currentUser($request)->id;

        return Inertia::render('stocks/shelf', ['form' => $shelving->form($userId), 'recent' => $shelving->recent($userId)]);
    }

    public function store(Request $request, StockShelf $action): RedirectResponse
    {
        $this->authorize(Permissions::SHELF_STOCK);
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'uuid'], 'to_warehouse_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],     // la caisse vend à la pièce entière
            'lines.*.lot_id' => ['nullable', 'uuid'],
        ], [], [
            'from_warehouse_id' => 'stock de départ', 'to_warehouse_id' => 'rayon', 'lines' => 'produits',
            'lines.*.product_id' => 'produit', 'lines.*.quantity' => 'quantité', 'lines.*.lot_id' => 'lot',
        ]);
        $action->handle($this->currentUser($request)->id, (string) $data['from_warehouse_id'], (string) $data['to_warehouse_id'], array_map(
            fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], MovementLine::UNIT_STOCK, $l['lot_id'] ?? null), array_values((array) $data['lines']),
        ));

        return back()->with('success', 'Mise en rayon enregistrée : les produits peuvent être vendus.');
    }
}
