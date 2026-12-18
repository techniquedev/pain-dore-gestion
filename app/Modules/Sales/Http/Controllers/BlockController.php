<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\Actions\ExplainCashBlock;
use App\Modules\Sales\Application\Actions\ReleaseCashBlock;
use App\Modules\Sales\Application\CashBlocks;
use App\Modules\Sales\Domain\BlockReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Caisses bloquées : explication de qui a compté, déblocage par le contrôleur du site, historique. */
final class BlockController extends Controller
{
    public function index(Request $request, CashBlocks $blocks): Response
    {
        $this->authorize(Permissions::CASH_BLOCK_VIEW);

        return Inertia::render('shop/blocks', [
            'blocks' => $blocks->list($this->currentUser($request)->id, $request->attributes->get('demo_site')),
            'can' => ['release' => Gate::allows(Permissions::CASH_BLOCK_RELEASE)],
        ]);
    }

    public function explain(Request $request, string $session, ExplainCashBlock $action): RedirectResponse
    {
        abort_unless(Gate::any([Permissions::SALE_CREATE, Permissions::SESSION_CLOSE]), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::enum(BlockReason::class)], 'explanation' => ['required', 'string', 'max:1000'],
        ], [], ['kind' => 'type d’erreur', 'explanation' => 'explication']);
        $action->handle($this->currentUser($request)->id, $session, BlockReason::from((string) $data['kind']), (string) $data['explanation']);

        return back()->with('success', 'Explication enregistrée : le contrôleur du site doit débloquer la caisse.');
    }

    public function release(Request $request, string $session, ReleaseCashBlock $action): RedirectResponse
    {
        $this->authorize(Permissions::CASH_BLOCK_RELEASE);
        $data = $request->validate([
            'cause' => ['required', 'string', 'max:2000'], 'resolution' => ['required', 'string', 'max:2000'],
            'final_amount' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ], [], ['cause' => 'ce qui s’est passé', 'resolution' => 'comment c’est résolu', 'final_amount' => 'montant final']);
        $number = $action->handle($this->currentUser($request)->id, $session, (string) $data['cause'], (string) $data['resolution'], (int) $data['final_amount']);

        return back()->with('success', "Caisse {$number} débloquée : le site peut en ouvrir une nouvelle.");
    }
}
