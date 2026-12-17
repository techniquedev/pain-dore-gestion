<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\DispatchBatch;
use App\Modules\Production\Application\Actions\ReceiveDispatch;
use App\Modules\Production\Application\Batches;
use App\Modules\Production\Application\DairyRequests;
use App\Modules\Production\Application\Dispatches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Répartition de la production par site (enfourneur, pâtissier, producteur laitier) et réception par le site destinataire (gérant, agent). */
final class DispatchController extends Controller
{
    private const SENDERS = [Permissions::OVEN_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE];

    public function index(Request $request, Batches $batches, Dispatches $dispatches, DairyRequests $dairy): Response
    {
        abort_unless(Gate::any(self::SENDERS), 403);

        return Inertia::render('production/dispatch', [
            'batches' => $batches->toDispatch($this->currentUser($request)->id), 'sites' => $dispatches->destinations(),
            // Demandes laitières validées, pas encore livrées : site => produit => pièces.
            'requested' => Gate::allows(Permissions::DAIRY_OPERATE) ? $dairy->outstanding() : [],
        ]);
    }

    public function store(Request $request, string $batch, DispatchBatch $action): RedirectResponse
    {
        abort_unless(Gate::any(self::SENDERS), 403);
        $data = $request->validate([
            'sites' => ['required', 'array', 'min:1', 'max:100'],
            'sites.*.site_id' => ['required', 'uuid', 'distinct'],
            'sites.*.lines' => ['required', 'array', 'min:1', 'max:50'],
            'sites.*.lines.*.id' => ['required', 'uuid'],
            'sites.*.lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], [], ['sites' => 'sites', 'sites.*.site_id' => 'site', 'sites.*.lines.*.quantity' => 'quantité']);
        $quantities = [];
        foreach ((array) $data['sites'] as $site) {
            foreach ((array) $site['lines'] as $line) {
                $quantities[(string) $site['site_id']][(string) $line['id']] = (int) ($line['quantity'] ?? 0);
            }
        }
        $numbers = $action->handle($this->currentUser($request)->id, $batch, $quantities);

        return back()->with('success', (count($numbers) > 1 ? 'Envois créés : ' : 'Envoi créé : ').implode(', ', $numbers).'. Chaque site confirme ce qu’il reçoit.');
    }

    public function arrivals(Request $request, Dispatches $dispatches): Response
    {
        $this->authorize(Permissions::DELIVERY_RECEIVE);

        return Inertia::render('production/arrivals', ['arrivals' => $dispatches->arrivals($this->currentUser($request)->id)]);
    }

    public function receive(Request $request, string $dispatch, ReceiveDispatch $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_RECEIVE);
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.id' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [], ['lines.*.quantity' => 'quantité reçue', 'comment' => 'note']);
        $action->handle($this->currentUser($request)->id, $dispatch, array_column(array_map(
            fn (array $l) => ['id' => (string) $l['id'], 'quantity' => (int) $l['quantity']], array_values((array) $data['lines']),
        ), 'quantity', 'id'), $data['comment'] ?? null);

        // Même message avec ou sans écart : la réception est à l'aveugle.
        return back()->with('success', 'Réception enregistrée : les produits sont en stock.');
    }
}
