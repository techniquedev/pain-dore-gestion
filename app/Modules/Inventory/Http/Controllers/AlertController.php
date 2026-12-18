<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\HandleAlert;
use App\Modules\Inventory\Application\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Pilotage › Alertes : la direction les voit et les traite toutes ; le gérant lit les péremptions et les écarts de fond de ses sites, le contrôleur les alertes de caisse du sien, le responsable de production lit et traite les alertes de production de son site. */
final class AlertController extends Controller
{
    public function index(Request $request, Alerts $alerts): Response
    {
        abort_unless(Gate::any([Permissions::ALERT_MANAGE, Permissions::EXPIRY_VIEW, Permissions::PRODUCTION_ALERT_VIEW, Permissions::CASH_ALERT_VIEW]), 403);
        $manage = Gate::allows(Permissions::ALERT_MANAGE);

        return Inertia::render('alerts/index', [
            'alerts' => $manage ? $alerts->list(false, $request->attributes->get('demo_site')) : $alerts->forReader($this->currentUser($request)->id),
            'can' => ['manage' => $manage, 'production' => Gate::allows(Permissions::PRODUCTION_ALERT_VIEW), 'cash' => Gate::allows(Permissions::CASH_ALERT_VIEW)],
        ]);
    }

    public function take(Request $request, string $alert, HandleAlert $action): RedirectResponse
    {
        $this->authorizeHandling();
        $action->take($this->currentUser($request)->id, $alert);

        return back()->with('success', 'Alerte prise en charge.');
    }

    public function close(Request $request, string $alert, HandleAlert $action): RedirectResponse
    {
        $this->authorizeHandling();
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']], [], ['comment' => 'commentaire de clôture']);
        $action->close($this->currentUser($request)->id, $alert, (string) $data['comment']);

        return back()->with('success', 'Alerte close.');
    }

    /** Le type et le site de l'alerte sont contrôlés par l'Action : hors direction, celles de production de ses sites seulement. */
    private function authorizeHandling(): void
    {
        abort_unless(Gate::any([Permissions::ALERT_MANAGE, Permissions::PRODUCTION_ALERT_MANAGE]), 403);
    }
}
