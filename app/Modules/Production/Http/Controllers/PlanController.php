<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Production\Application\Actions\SaveOrder;
use App\Modules\Production\Application\Actions\SaveTargets;
use App\Modules\Production\Application\Plans;
use App\Modules\Production\Application\ProductionBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Objectifs du jour (responsable de production), commandes, et « À produire » de l'atelier. */
final class PlanController extends Controller
{
    private const ORDER_RULES = [
        'site_id' => ['required', 'uuid'], 'customer' => ['required', 'string', 'max:150'], 'deliver_on' => ['required', 'date_format:Y-m-d'],
        'comment' => ['nullable', 'string', 'max:500'], 'manager_absent' => ['nullable', 'boolean'],
        'lines' => ['required', 'array', 'min:1', 'max:50'],
        'lines.*.product_id' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
    ];

    private const ORDER_NAMES = [
        'site_id' => 'site de production', 'customer' => 'client', 'deliver_on' => 'date de livraison', 'comment' => 'commentaire',
        'lines' => 'produits', 'lines.*.product_id' => 'produit', 'lines.*.quantity' => 'quantité',
    ];

    public function targets(Request $request, Plans $plans, ProductionBook $book): Response
    {
        $this->authorize(Permissions::TARGET_MANAGE);
        $input = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $today = $book->today();
        $day = (string) ($input['date'] ?? $today);

        return Inertia::render('production/targets', ['day' => $day, 'today' => $today, 'sites' => $plans->targets($this->currentUser($request)->id, $day)]);
    }

    public function storeTargets(Request $request, SaveTargets $action): RedirectResponse
    {
        $this->authorize(Permissions::TARGET_MANAGE);
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'date' => ['required', 'date_format:Y-m-d'],
            'targets' => ['required', 'array', 'min:1', 'max:200'],
            'targets.*.product_id' => ['required', 'uuid', 'distinct'], 'targets.*.quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], [], ['site_id' => 'site', 'targets' => 'objectifs', 'targets.*.quantity' => 'objectif']);
        $action->handle($this->currentUser($request)->id, (string) $data['site_id'], (string) $data['date'], $this->quantities((array) $data['targets']));

        return back()->with('success', 'Objectifs enregistrés.');
    }

    public function orders(Request $request, Plans $plans, ProductionBook $book): Response
    {
        abort_unless(Gate::any([Permissions::ORDER_MANAGE, Permissions::ORDER_CREATE]), 403);

        $userId = $this->currentUser($request)->id;

        return Inertia::render('production/orders', [
            'orders' => $plans->orders($userId), 'form' => $plans->orderForm($userId), 'today' => $book->today(),
            'can' => ['manage' => Gate::allows(Permissions::ORDER_MANAGE)],
        ]);
    }

    public function storeOrder(Request $request, SaveOrder $action): RedirectResponse
    {
        abort_unless(Gate::any([Permissions::ORDER_MANAGE, Permissions::ORDER_CREATE]), 403);
        $data = $request->validate(self::ORDER_RULES, [], self::ORDER_NAMES);
        $order = $action->create($this->currentUser($request)->id, (string) $data['site_id'], (string) $data['customer'], (string) $data['deliver_on'],
            $this->quantities((array) $data['lines']), $data['comment'] ?? null, (bool) ($data['manager_absent'] ?? false));

        return back()->with('success', "Commande {$order['number']} transmise à l’atelier.");
    }

    public function updateOrder(Request $request, string $order, SaveOrder $action): RedirectResponse
    {
        $this->authorize(Permissions::ORDER_MANAGE);
        $data = $request->validate(self::ORDER_RULES, [], self::ORDER_NAMES);
        $action->update($this->currentUser($request)->id, $order, (string) $data['site_id'], (string) $data['customer'], (string) $data['deliver_on'],
            $this->quantities((array) $data['lines']), $data['comment'] ?? null);

        return back()->with('success', 'Commande modifiée.');
    }

    public function cancelOrder(Request $request, string $order, SaveOrder $action): RedirectResponse
    {
        $this->authorize(Permissions::ORDER_MANAGE);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $action->cancel($this->currentUser($request)->id, $order, (string) $data['reason']);

        return back()->with('success', 'Commande annulée.');
    }

    public function todo(Request $request, Plans $plans): Response
    {
        abort_unless(Gate::any([Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE]), 403);

        return Inertia::render('production/todo', $plans->todo($this->currentUser($request)->id));
    }

    public function orderReady(Request $request, string $line, SaveOrder $action): RedirectResponse
    {
        abort_unless(Gate::any([Permissions::BAKERY_OPERATE, Permissions::PASTRY_OPERATE]), 403);
        $action->ready($this->currentUser($request)->id, $line);

        return back()->with('success', 'Ligne de commande prête.');
    }

    /**
     * @param  array<array-key, mixed>  $lines
     * @return array<string, int>
     */
    private function quantities(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $result[(string) $line['product_id']] = (int) ($line['quantity'] ?? 0);
        }

        return $result;
    }
}
