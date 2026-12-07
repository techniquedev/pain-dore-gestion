<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\HandleAlert;
use App\Modules\Inventory\Application\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pilotage › Alertes : direction seulement. */
final class AlertController extends Controller
{
    public function index(Alerts $alerts): Response
    {
        $this->authorize(Permissions::ALERT_MANAGE);

        return Inertia::render('alerts/index', ['alerts' => $alerts->list()]);
    }

    public function take(Request $request, string $alert, HandleAlert $action): RedirectResponse
    {
        $this->authorize(Permissions::ALERT_MANAGE);
        $action->take($this->currentUser($request)->id, $alert);

        return back()->with('success', 'Alerte prise en charge.');
    }

    public function close(Request $request, string $alert, HandleAlert $action): RedirectResponse
    {
        $this->authorize(Permissions::ALERT_MANAGE);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']], [], ['comment' => 'commentaire de clôture']);
        $action->close($this->currentUser($request)->id, $alert, (string) $data['comment']);

        return back()->with('success', 'Alerte close.');
    }
}
