<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\SalesAccess;
use App\Modules\Sales\Application\SalesHistory;
use App\Modules\Sales\Application\SoldProducts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Tickets : liste, fiche, impression, annulation ; « Mes ventes » : produits vendus. */
final class SaleController extends Controller
{
    public function index(Request $request, SalesHistory $history, SalesAccess $access): Response
    {
        $this->authorizeAny([Permissions::SALE_CREATE, Permissions::SALE_VIEW]);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'], 'site' => ['nullable', 'uuid'], 'number' => ['nullable', 'string', 'max:30'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $userId = $this->currentUser($request)->id;
        $date = (string) ($filters['date'] ?? now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d'));
        $site = $filters['site'] ?? null;
        $number = trim((string) ($filters['number'] ?? ''));

        return Inertia::render('shop/sales', [
            'history' => $history->search($userId, $date, $site, $number, (int) ($filters['page'] ?? 1)),
            'filters' => ['date' => $date, 'site' => $site, 'number' => $number],
            'sites' => $access->sites($userId, Permissions::SALE_VIEW),
        ]);
    }

    /** Mes ventes : une ligne par produit vendu ; aujourd'hui par défaut. */
    public function products(Request $request, SoldProducts $sold, SalesAccess $access): Response
    {
        $this->authorizeAny([Permissions::SALE_CREATE, Permissions::SALE_VIEW]);
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'product' => ['nullable', 'uuid'], 'seller' => ['nullable', 'uuid'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $userId = $this->currentUser($request)->id;
        $today = now((string) config('pain_dore.timezone_display', 'Africa/Porto-Novo'))->format('Y-m-d');
        $days = [(string) ($input['from'] ?? $today), (string) ($input['to'] ?? $today)];
        sort($days);
        // Le filtre par vendeur n'existe que pour qui voit les ventes des autres.
        $seesOthers = $access->sites($userId, Permissions::SALE_VIEW) !== [];
        $filters = ['from' => $days[0], 'to' => $days[1], 'product' => $input['product'] ?? null, 'seller' => $seesOthers ? $input['seller'] ?? null : null];

        return Inertia::render('shop/my-sales', [
            'history' => $sold->search($userId, $filters, (int) ($input['page'] ?? 1)),
            'totals' => $sold->totals($userId, $filters),
            'filters' => $filters,
            'products' => $sold->products($userId, $filters),
            'sellers' => $seesOthers ? $sold->sellers($userId, $filters) : null,
        ]);
    }

    /** Fiche d'un ticket, dans l'application. */
    public function show(Request $request, string $sale, SalesHistory $history): Response
    {
        return $this->ticket('shop/sale', $request, $sale, $history);
    }

    /** Ticket de 80 mm, à imprimer. */
    public function print(Request $request, string $sale, SalesHistory $history): Response
    {
        return $this->ticket('shop/ticket', $request, $sale, $history);
    }

    public function cancel(Request $request, string $sale, CancelSale $action): RedirectResponse
    {
        $this->authorize(Permissions::SALE_CANCEL);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $number = $action->handle($this->currentUser($request)->id, $sale, (string) $data['reason']);

        return back()->with('success', "Ticket {$number} annulé : les articles sont revenus en stock.");
    }

    private function ticket(string $page, Request $request, string $sale, SalesHistory $history): Response
    {
        $this->authorizeAny([Permissions::SALE_CREATE, Permissions::SALE_VIEW]);

        return Inertia::render($page, ['sale' => $history->find($this->currentUser($request)->id, $sale) ?? abort(404)]);
    }

    /** @param list<string> $permissions */
    private function authorizeAny(array $permissions): void
    {
        abort_unless(Gate::any($permissions), 403);
    }
}
