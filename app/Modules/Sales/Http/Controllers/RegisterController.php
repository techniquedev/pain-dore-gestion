<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Sales\Application\Actions\CloseCashSession;
use App\Modules\Sales\Application\Actions\OpenCashSession;
use App\Modules\Sales\Application\Actions\RecordSale;
use App\Modules\Sales\Application\CashBlocks;
use App\Modules\Sales\Application\Payment;
use App\Modules\Sales\Application\Register;
use App\Modules\Sales\Application\SalesAccess;
use App\Modules\Sales\Application\SalesHistory;
use App\Modules\Sales\Domain\BlockReason;
use App\Modules\Sales\Domain\CashCount;
use App\Modules\Sales\Domain\MobileOperator;
use App\Modules\Sales\Domain\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Écran de caisse : ouverture, vente, clôture. */
final class RegisterController extends Controller
{
    public const COUNT_NAMES = ['counts' => 'comptage', 'counts.*' => 'nombre'];

    /** @return array<string, list<string>> comptage par coupure */
    public static function countRules(): array
    {
        return [
            'counts' => ['required', 'array:'.implode(',', CashCount::DENOMINATIONS)],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function blockReasons(): array
    {
        return array_map(fn (BlockReason $r) => ['value' => $r->value, 'label' => $r->label()], BlockReason::cases());
    }

    public function show(Request $request, Register $register, SalesAccess $access, SalesHistory $history, CashBlocks $blocks): Response
    {
        $this->authorize(Permissions::SALE_CREATE);
        $userId = $this->currentUser($request)->id;
        $session = $register->session($userId);
        $blocked = $blocks->forSeller($userId);
        $blockedSites = array_column($blocked, 'site_id');
        $last = $request->session()->get('sale_id');

        return Inertia::render('shop/register', [
            'session' => $session,
            // Caisses bloquées : ni ouverture ni vente avant le passage du contrôleur.
            'sites' => $session === null ? array_values(array_filter($access->registers($userId), fn (array $s) => ! in_array($s['id'], $blockedSites, true))) : [],
            'blocked' => $blocked,
            'reasons' => self::blockReasons(),
            'products' => $session === null ? [] : $register->products($session['site_id']),
            'operators' => array_map(fn (MobileOperator $o) => ['value' => $o->value, 'label' => $o->label()], MobileOperator::cases()),
            'denominations' => CashCount::DENOMINATIONS,
            'lastSale' => is_string($last) ? $history->find($userId, $last) : null,
        ]);
    }

    public function open(Request $request, OpenCashSession $action): RedirectResponse
    {
        $this->authorize(Permissions::SALE_CREATE);
        $data = $request->validate([
            'site_id' => ['required', 'uuid'], 'opening_amount' => ['required', 'integer', 'min:0', 'max:100000000'],
        ], [], ['site_id' => 'point de vente', 'opening_amount' => 'fond de caisse']);
        $session = $action->handle($this->currentUser($request)->id, (string) $data['site_id'], (int) $data['opening_amount']);

        return to_route('shop.register')->with('success', "Caisse ouverte : session {$session['number']}.");
    }

    public function sell(Request $request, RecordSale $action): RedirectResponse
    {
        $this->authorize(Permissions::SALE_CREATE);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'total' => ['required', 'integer', 'min:0'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'received' => ['nullable', 'required_if:method,cash', 'integer', 'min:0', 'max:1000000000'],
            'operator' => ['nullable', 'required_if:method,mobile_money', Rule::enum(MobileOperator::class)],
            'reference' => ['nullable', 'required_if:method,mobile_money', 'string', 'max:50'],
        ], [
            'received.required_if' => 'Saisir le montant reçu.', 'operator.required_if' => 'Choisir l’opérateur.',
            'reference.required_if' => 'Saisir la référence de la transaction.',
        ], ['lines' => 'panier', 'lines.*.quantity' => 'quantité', 'received' => 'montant reçu', 'operator' => 'opérateur', 'reference' => 'référence']);

        $quantities = [];
        foreach ((array) $data['lines'] as $line) {
            $quantities[(string) $line['product_id']] = (int) $line['quantity'];
        }
        $payment = $data['method'] === PaymentMethod::Cash->value
            ? Payment::cash((int) $data['received'])
            : Payment::mobile(MobileOperator::from((string) $data['operator']), (string) $data['reference']);
        $sale = $action->handle($this->currentUser($request)->id, (string) $data['request_id'], $quantities, $payment, (int) $data['total']);

        return to_route('shop.register')->with('sale_id', $sale['id']);
    }

    public function close(Request $request, CloseCashSession $action): RedirectResponse
    {
        $this->authorize(Permissions::SALE_CREATE);
        $data = $request->validate(self::countRules() + [
            'kept_amount' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000000'],
        ], [], self::COUNT_NAMES + ['kept_amount' => 'fond de caisse à conserver']);
        $kept = isset($data['kept_amount']) ? (int) $data['kept_amount'] : null;
        $closed = $action->handle($this->currentUser($request)->id, CashCount::of(array_map(intval(...), (array) $data['counts'])), $kept);
        if (! $closed) {
            return to_route('shop.register');      // l'écran affiche le blocage et demande l'explication
        }
        if ($kept !== null) {
            return to_route('shop.handovers.index')->with('success', 'Caisse clôturée et recette transmise.');
        }

        return to_route('shop.sessions.index')->with('success', 'Caisse clôturée : votre comptage est enregistré.');
    }
}
