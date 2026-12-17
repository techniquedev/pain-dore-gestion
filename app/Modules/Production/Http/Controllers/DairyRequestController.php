<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\RequestDairy;
use App\Modules\Production\Application\DairyRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Demandes de produits laitiers : le gérant demande, la direction décide, le producteur laitier produit et livre. */
final class DairyRequestController extends Controller
{
    public function index(Request $request, DairyRequests $requests): Response
    {
        abort_unless(Gate::any([Permissions::DAIRY_REQUEST, Permissions::DAIRY_REQUEST_DECIDE, Permissions::DAIRY_OPERATE]), 403);
        $userId = $this->currentUser($request)->id;
        $produces = $requests->produces($userId);

        return Inertia::render('production/dairy-requests', [
            'requests' => $requests->visible($userId), 'form' => $requests->form($userId), 'toProduce' => $produces ? $requests->toProduce() : [],
            'can' => ['create' => Gate::allows(Permissions::DAIRY_REQUEST), 'decide' => $requests->decides($userId), 'produce' => $produces],
        ]);
    }

    public function store(Request $request, RequestDairy $action): RedirectResponse
    {
        $this->authorize(Permissions::DAIRY_REQUEST);
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'comment' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [], ['site_id' => 'site', 'comment' => 'commentaire', 'lines' => 'produits', 'lines.*.product_id' => 'produit', 'lines.*.quantity' => 'quantité']);
        $quantities = [];
        foreach ((array) $data['lines'] as $line) {
            $quantities[(string) $line['product_id']] = (int) $line['quantity'];
        }
        $created = $action->create($this->currentUser($request)->id, (string) $data['site_id'], $quantities, $data['comment'] ?? null);

        return back()->with('success', "Demande {$created['number']} transmise à la direction.");
    }

    public function cancel(Request $request, string $dairyRequest, RequestDairy $action): RedirectResponse
    {
        $this->authorize(Permissions::DAIRY_REQUEST);
        $action->cancel($this->currentUser($request)->id, $dairyRequest, $this->reason($request));

        return back()->with('success', 'Demande annulée.');
    }

    public function approve(Request $request, string $dairyRequest, RequestDairy $action): RedirectResponse
    {
        $this->authorize(Permissions::DAIRY_REQUEST_DECIDE);
        $action->approve($this->currentUser($request)->id, $dairyRequest);

        return back()->with('success', 'Demande validée : le producteur laitier la voit.');
    }

    public function refuse(Request $request, string $dairyRequest, RequestDairy $action): RedirectResponse
    {
        $this->authorize(Permissions::DAIRY_REQUEST_DECIDE);
        $action->refuse($this->currentUser($request)->id, $dairyRequest, $this->reason($request));

        return back()->with('success', 'Demande refusée : le gérant voit le motif.');
    }

    public function close(Request $request, string $dairyRequest, RequestDairy $action): RedirectResponse
    {
        $this->authorize(Permissions::DAIRY_OPERATE);
        $action->close($this->currentUser($request)->id, $dairyRequest, $this->reason($request));

        return back()->with('success', 'Demande terminée : le reste ne sera pas livré.');
    }

    private function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif'])['reason'];
    }
}
