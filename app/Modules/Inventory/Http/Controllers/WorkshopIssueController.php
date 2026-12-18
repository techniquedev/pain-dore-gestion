<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\DecideIssue;
use App\Modules\Inventory\Application\Actions\IssueMaterials;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\MaterialRequests;
use App\Modules\Inventory\Application\WorkshopIssues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Sorties vers les ateliers (magasinier général, direction) et Réception des matières (ateliers). */
final class WorkshopIssueController extends Controller
{
    private const OPERATORS = [Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE, Permissions::DAIRY_OPERATE];

    public function index(Request $request, WorkshopIssues $issues, MaterialRequests $requests): Response
    {
        $this->authorize(Permissions::ISSUE_CREATE);
        $userId = $this->currentUser($request)->id;

        return Inertia::render('stocks/issues', [
            'issues' => $issues->forStore($userId), 'requests' => $requests->toPrepare($userId), 'form' => $issues->form($userId),
        ]);
    }

    public function store(Request $request, IssueMaterials $action): RedirectResponse
    {
        $this->authorize(Permissions::ISSUE_CREATE);
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'uuid'], 'workshop_id' => ['required', 'uuid'],
            'days' => ['nullable', 'integer', 'min:1', 'max:31'], 'request_id' => ['nullable', 'uuid'],
            'reason' => ['nullable', 'required_without:request_id', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
            'lines.*.lot_id' => ['nullable', 'uuid'],
        ], ['reason.required_without' => 'Le motif d’une sortie sans demande est obligatoire.'], [
            'reason' => 'motif', 'from_warehouse_id' => 'lieu de départ', 'workshop_id' => 'atelier', 'days' => 'nombre de jours', 'request_id' => 'demande', 'lines' => 'matières',
            'lines.*.product_id' => 'matière', 'lines.*.quantity' => 'quantité', 'lines.*.unit' => 'unité', 'lines.*.lot_id' => 'lot',
        ]);
        $created = $action->handle($this->currentUser($request)->id, (string) $data['from_warehouse_id'], (string) $data['workshop_id'], array_map(
            fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], (string) $l['unit'], $l['lot_id'] ?? null), array_values((array) $data['lines']),
        ), (int) ($data['days'] ?? 1), $data['request_id'] ?? null, $data['reason'] ?? null);

        return back()->with('success', "Bon {$created['number']} émis : l’atelier doit le confirmer.");
    }

    public function materials(Request $request, WorkshopIssues $issues): Response
    {
        abort_unless(Gate::any(self::OPERATORS), 403);

        return Inertia::render('production/materials', ['issues' => $issues->forWorkshop($this->currentUser($request)->id)]);
    }

    public function confirm(Request $request, string $issue, DecideIssue $action): RedirectResponse
    {
        abort_unless(Gate::any(self::OPERATORS), 403);
        $action->confirm($this->currentUser($request)->id, $issue);

        return back()->with('success', 'Réception confirmée : les matières sont dans votre atelier.');
    }

    public function refuse(Request $request, string $issue, DecideIssue $action): RedirectResponse
    {
        abort_unless(Gate::any(self::OPERATORS), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $action->refuse($this->currentUser($request)->id, $issue, (string) $data['reason']);

        return back()->with('success', 'Bon refusé : le stock n’a pas changé.');
    }
}
