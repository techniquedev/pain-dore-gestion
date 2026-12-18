<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\RequestMaterials;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\MaterialRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Demandes de matières : le responsable de production pour les ateliers de son site, la direction en son absence pour tous. */
final class MaterialRequestController extends Controller
{
    public function index(Request $request, MaterialRequests $requests): Response
    {
        $this->authorize(Permissions::MATERIAL_REQUEST);

        $userId = $this->currentUser($request)->id;

        return Inertia::render('production/requests', ['requests' => $requests->forRequester($userId), 'form' => $requests->form($userId)]);
    }

    public function store(Request $request, RequestMaterials $action): RedirectResponse
    {
        $this->authorize(Permissions::MATERIAL_REQUEST);
        $data = $request->validate([
            'workshop_id' => ['required', 'uuid'], 'needed_on' => ['required', 'date_format:Y-m-d'], 'days' => ['required', 'integer', 'min:1', 'max:31'],
            'comment' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
        ], [], [
            'workshop_id' => 'atelier', 'needed_on' => 'date du besoin', 'days' => 'nombre de jours', 'comment' => 'commentaire', 'lines' => 'matières',
            'lines.*.product_id' => 'matière', 'lines.*.quantity' => 'quantité', 'lines.*.unit' => 'unité',
        ]);
        $created = $action->handle($this->currentUser($request)->id, (string) $data['workshop_id'], (string) $data['needed_on'], (int) $data['days'], array_map(
            fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], (string) $l['unit']), array_values((array) $data['lines']),
        ), $data['comment'] ?? null);

        return back()->with('success', "Demande {$created['number']} transmise au magasinier général.");
    }

    public function cancel(Request $request, string $materialRequest, RequestMaterials $action): RedirectResponse
    {
        $this->authorize(Permissions::MATERIAL_REQUEST);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $action->cancel($this->currentUser($request)->id, $materialRequest, (string) $data['reason']);

        return back()->with('success', 'Demande annulée.');
    }
}
