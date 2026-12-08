<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\Actions\CancelSale;
use App\Modules\Sales\Application\CashSessions;
use App\Modules\Sales\Application\SalesAccess;
use App\Modules\Sales\Application\SalesHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Tickets (liste, impression, annulation) et sessions de caisse. */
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

    public function show(Request $request, string $sale, SalesHistory $history): Response
    {
        $this->authorizeAny([Permissions::SALE_CREATE, Permissions::SALE_VIEW]);

        return Inertia::render('shop/ticket', ['sale' => $history->find($this->currentUser($request)->id, $sale) ?? abort(404)]);
    }

    public function cancel(Request $request, string $sale, CancelSale $action): RedirectResponse
    {
        $this->authorize(Permissions::SALE_CANCEL);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $number = $action->handle($this->currentUser($request)->id, $sale, (string) $data['reason']);

        return back()->with('success', "Ticket {$number} annulé : les articles sont revenus en stock.");
    }

    public function sessions(Request $request, CashSessions $sessions): Response
    {
        $this->authorizeAny([Permissions::SALE_CREATE, Permissions::CASH_GAP_VIEW]);
        $userId = $this->currentUser($request)->id;
        $gaps = Gate::allows(Permissions::CASH_GAP_VIEW);

        return Inertia::render('shop/sessions', ['sessions' => $gaps ? $sessions->all($userId) : $sessions->mine($userId), 'can' => ['view_gaps' => $gaps]]);
    }

    /** @param list<string> $permissions */
    private function authorizeAny(array $permissions): void
    {
        abort_unless(Gate::any($permissions), 403);
    }
}
