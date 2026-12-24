<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\Actions\DecideStockCount;
use App\Modules\Inventory\Application\Actions\SubmitStockCount;
use App\Modules\Inventory\Application\StockCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Stocks › Inventaire : le magasinier compte, la direction valide. */
final class StockCountController extends Controller
{
    public function index(Request $request, StockCounts $counts): Response
    {
        $userId = $this->currentUser($request)->id;
        abort_unless($counts->canOpen($userId), 403);

        return Inertia::render('stocks/counts', ['form' => $counts->form($userId), 'counts' => $counts->recent($userId)]);
    }

    public function store(Request $request, SubmitStockCount $action): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'regex:/^\d{1,8}([.,]\d{1,3})?$/'],
        ], ['lines.required' => 'Saisissez au moins une quantité comptée.'], [
            'warehouse_id' => 'emplacement', 'lines' => 'articles', 'lines.*.product_id' => 'article', 'lines.*.quantity' => 'quantité',
        ]);
        $action->handle($this->currentUser($request)->id, (string) $data['warehouse_id'],
            array_column(array_values((array) $data['lines']), 'quantity', 'product_id'));

        return back()->with('success', 'Inventaire envoyé : il attend la validation de la direction.');
    }

    public function validateCount(Request $request, string $count, DecideStockCount $action): RedirectResponse
    {
        $action->validate($this->currentUser($request)->id, $count);

        return back()->with('success', 'Inventaire validé : le stock est à jour.');
    }

    public function cancel(Request $request, string $count, DecideStockCount $action): RedirectResponse
    {
        $action->cancel($this->currentUser($request)->id, $count);

        return back()->with('success', 'Inventaire annulé : le stock n’a pas changé.');
    }
}
