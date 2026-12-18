<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\Actions\CloseCashSession;
use App\Modules\Sales\Application\Actions\ConfirmHandover;
use App\Modules\Sales\Application\Actions\ConfirmRemittance;
use App\Modules\Sales\Application\Actions\DeclareHandover;
use App\Modules\Sales\Application\Actions\RemitToDirection;
use App\Modules\Sales\Application\CashBlocks;
use App\Modules\Sales\Application\CashSessions;
use App\Modules\Sales\Application\Handovers;
use App\Modules\Sales\Domain\CashCount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Sessions de caisse (liste, rapport, caisse oubliée) et remise des recettes. */
final class SessionController extends Controller
{
    public function index(Request $request, CashSessions $sessions, CashBlocks $blocks): Response
    {
        $this->authorizeScreen([Permissions::SALE_CREATE, Permissions::SESSION_CLOSE, Permissions::CASH_GAP_VIEW]);

        return Inertia::render('shop/sessions', [
            'sessions' => $sessions->list($this->currentUser($request)->id, $request->attributes->get('demo_site')),
            'to_explain' => $blocks->toExplain($this->currentUser($request)->id),
            'reasons' => RegisterController::blockReasons(),
            'denominations' => CashCount::DENOMINATIONS,
            'can' => ['view_gaps' => Gate::allows(Permissions::CASH_GAP_VIEW), 'close' => Gate::allows(Permissions::SESSION_CLOSE)],
        ]);
    }

    public function report(Request $request, string $session, CashSessions $sessions): Response
    {
        $this->authorizeScreen([Permissions::SALE_CREATE, Permissions::SESSION_CLOSE, Permissions::CASH_GAP_VIEW]);

        return Inertia::render('shop/report', ['report' => $sessions->report($this->currentUser($request)->id, $session) ?? abort(404)]);
    }

    public function close(Request $request, string $session, CloseCashSession $action): RedirectResponse
    {
        $this->authorize(Permissions::SESSION_CLOSE);
        $data = $request->validate(
            RegisterController::countRules() + ['reason' => ['required', 'string', 'max:500']],
            [], RegisterController::COUNT_NAMES + ['reason' => 'motif'],
        );
        $closed = $action->forSeller($this->currentUser($request)->id, $session, CashCount::of(array_map(intval(...), (array) $data['counts'])), (string) $data['reason']);

        if (! $closed) {
            return back();      // l'écran affiche le blocage et demande l'explication
        }

        return back()->with('success', 'Caisse clôturée : votre comptage est enregistré.');
    }

    public function handovers(Request $request, Handovers $handovers): Response
    {
        $this->authorizeScreen([Permissions::SALE_CREATE, Permissions::HANDOVER_CONFIRM, Permissions::REMITTANCE_CONFIRM]);
        $userId = $this->currentUser($request)->id;

        return Inertia::render('shop/handovers', [
            'sessions' => $handovers->toDeclare($userId), 'to_remit' => $handovers->toRemit($userId),
            'handovers' => $handovers->list($userId, $request->attributes->get('demo_site')), 'remittances' => $handovers->remittances($userId, $request->attributes->get('demo_site')),
            'can' => ['view_gaps' => Gate::allows(Permissions::CASH_GAP_VIEW)],
        ]);
    }

    public function declare(Request $request, string $session, DeclareHandover $action): RedirectResponse
    {
        $this->authorizeScreen([Permissions::SALE_CREATE, Permissions::SESSION_CLOSE]);
        $data = $request->validate(['kept_amount' => ['required', 'integer', 'min:0']], [], ['kept_amount' => 'fond laissé']);
        $number = $action->handle($this->currentUser($request)->id, $session, (int) $data['kept_amount']);

        return back()->with('success', "Remise {$number} enregistrée : la personne qui reçoit l’argent doit la confirmer.");
    }

    public function confirm(Request $request, string $handover, ConfirmHandover $action): RedirectResponse
    {
        // Le gérant du site ou la direction, chacun de son côté : l'Action tranche.
        $this->authorize(Permissions::HANDOVER_CONFIRM);
        $data = $request->validate(['received_amount' => ['required', 'integer', 'min:0', 'max:1000000000']], [], ['received_amount' => 'montant reçu']);
        $action->handle($this->currentUser($request)->id, $handover, (int) $data['received_amount']);

        // Même message quel que soit l'écart : il est réservé à la direction.
        return back()->with('success', 'Montant reçu enregistré.');
    }

    public function remit(Request $request, string $site, RemitToDirection $action): RedirectResponse
    {
        $this->authorize(Permissions::HANDOVER_CONFIRM);
        $number = $action->handle($this->currentUser($request)->id, $site);

        return back()->with('success', "Versement {$number} enregistré : la direction doit le confirmer.");
    }

    public function confirmRemittance(Request $request, string $remittance, ConfirmRemittance $action): RedirectResponse
    {
        $this->authorize(Permissions::REMITTANCE_CONFIRM);
        $data = $request->validate(['received_amount' => ['required', 'integer', 'min:0', 'max:1000000000']], [], ['received_amount' => 'montant reçu']);
        $action->handle($this->currentUser($request)->id, $remittance, (int) $data['received_amount']);

        return back()->with('success', 'Montant reçu enregistré.');
    }

    /** @param list<string> $permissions l'une d'elles suffit */
    private function authorizeScreen(array $permissions): void
    {
        abort_unless(Gate::any($permissions), 403);
    }
}
