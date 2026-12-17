<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\CancelDelivery;
use App\Modules\Inventory\Application\Actions\CreateDelivery;
use App\Modules\Inventory\Application\Actions\DecideDeliveryChange;
use App\Modules\Inventory\Application\Actions\ReceiveDelivery;
use App\Modules\Inventory\Application\Actions\RequestDeliveryChange;
use App\Modules\Inventory\Application\Actions\SendDelivery;
use App\Modules\Inventory\Application\Actions\UpdateDelivery;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use App\Modules\Inventory\Application\Deliveries;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Domain\ChangeReason;
use App\Modules\Inventory\Http\Requests\ReceiveDeliveryRequest;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stocks › Bons de livraison : création, modification, envoi, annulation, réception à l'aveugle, impression. */
final class DeliveryController extends Controller
{
    private const VIEW = [Permissions::DELIVERY_CREATE, Permissions::DELIVERY_SEND, Permissions::DELIVERY_RECEIVE];

    private const LINE_RULES = [
        'lines' => ['required', 'array', 'min:1', 'max:100'],
        'lines.*.product_id' => ['required', 'uuid'],
        'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
        'lines.*.unit' => ['required', 'in:stock,purchase'],
        'lines.*.location' => ['nullable', 'string', 'max:30'],     // contrôlé par la fiche produit (Locations::arrival)
    ];

    private const LINE_NAMES = [
        'lines' => 'articles', 'lines.*.product_id' => 'article', 'lines.*.quantity' => 'quantité demandée', 'lines.*.unit' => 'unité', 'lines.*.location' => 'emplacement d’arrivée',
    ];

    public function index(Request $request, Deliveries $deliveries, StockAccess $access): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);
        $userId = $this->currentUser($request)->id;
        $counts = $deliveries->counts($userId);
        $status = $request->query('status');
        $status = is_string($status) && isset($counts[$status]) ? $status : (string) array_key_first($counts);

        return Inertia::render('stocks/deliveries/index', [
            'status' => $status,
            'counts' => $counts,
            'deliveries' => $deliveries->list($userId, $status),
            'form' => Gate::allows(Permissions::DELIVERY_CREATE) ? $access->deliveryForm($userId) : null,
        ]);
    }

    public function store(Request $request, CreateDelivery $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $data = $request->validate([
            'to_site_id' => ['required', 'uuid'], 'from_warehouse_id' => ['required', 'uuid'],
        ] + self::LINE_RULES, [], [
            'to_site_id' => 'site destinataire', 'from_warehouse_id' => 'lieu de départ',
        ] + self::LINE_NAMES);
        $created = $action->handle(
            $this->currentUser($request)->id, (string) $data['to_site_id'], (string) $data['from_warehouse_id'], $this->lines($data),
        );

        return to_route('stocks.deliveries.show', $created['id'])->with('success', "Bon {$created['number']} créé, à préparer.");
    }

    public function show(Request $request, string $delivery, Deliveries $deliveries, StockAccess $access): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);
        $userId = $this->currentUser($request)->id;
        $detail = $deliveries->show($userId, $delivery) ?? abort(404);

        return Inertia::render('stocks/deliveries/show', [
            'delivery' => $detail,
            'products' => $detail['can']['update'] ? $access->productOptions($userId) : [],
            'changeReasons' => array_map(fn (ChangeReason $r) => ['value' => $r->value, 'label' => $r->label()], ChangeReason::cases()),
        ]);
    }

    public function print(Request $request, string $delivery, Deliveries $deliveries): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);

        return Inertia::render('stocks/deliveries/print', [
            'delivery' => $deliveries->printable($this->currentUser($request)->id, $delivery) ?? abort(404),
        ]);
    }

    public function photo(Request $request, string $delivery, string $line, Deliveries $deliveries, PhotoStore $photos): StreamedResponse
    {
        return $photos->response($deliveries->photoPath($this->currentUser($request)->id, $delivery, $line));
    }

    public function send(Request $request, string $delivery, SendDelivery $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_SEND);
        $data = $request->validate(['lots' => ['nullable', 'array', 'max:100'], 'lots.*' => ['nullable', 'uuid']], [], ['lots.*' => 'lot']);
        $action->handle($this->currentUser($request)->id, $delivery, $this->version($request), array_filter((array) ($data['lots'] ?? [])));

        return back()->with('success', 'Envoi validé : le bon est en cours de livraison.');
    }

    public function update(Request $request, string $delivery, UpdateDelivery $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']] + self::LINE_RULES, [], ['reason' => 'motif'] + self::LINE_NAMES);
        $action->handle($this->currentUser($request)->id, $delivery, $this->lines($data), (string) $data['reason'], $this->version($request));

        return back()->with('success', 'Bon modifié.');
    }

    public function requestChange(Request $request, string $delivery, RequestDeliveryChange $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_SEND);
        $data = $request->validate([
            'reason' => ['required', Rule::enum(ChangeReason::class)], 'comment' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
        ], [], ['reason' => 'motif', 'comment' => 'commentaire', 'lines.*.quantity' => 'quantité proposée', 'lines.*.unit' => 'unité']);
        $proposed = [];
        foreach ((array) $data['lines'] as $line) {
            $proposed[(string) $line['id']] = ['quantity' => (string) $line['quantity'], 'unit' => (string) $line['unit']];
        }
        $action->handle($this->currentUser($request)->id, $delivery, $proposed, ChangeReason::from((string) $data['reason']), $data['comment'] ?? null, $this->version($request));

        return back()->with('success', 'Demande envoyée à la direction : l’envoi est bloqué jusqu’à sa décision.');
    }

    public function acceptChange(Request $request, string $delivery, DecideDeliveryChange $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $action->accept($this->currentUser($request)->id, $delivery, $this->version($request));

        return back()->with('success', 'Modification acceptée : le bon est de nouveau à préparer.');
    }

    public function refuseChange(Request $request, string $delivery, DecideDeliveryChange $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']], [], ['comment' => 'commentaire']);
        $action->refuse($this->currentUser($request)->id, $delivery, (string) $data['comment'], $this->version($request));

        return back()->with('success', 'Modification refusée : le bon est annulé.');
    }

    public function cancel(Request $request, string $delivery, CancelDelivery $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'motif']);
        $action->handle($this->currentUser($request)->id, $delivery, (string) $data['reason'], $this->version($request));

        return back()->with('success', 'Bon annulé.');
    }

    public function receive(ReceiveDeliveryRequest $request, string $delivery, ReceiveDelivery $action, PhotoStore $photos): RedirectResponse
    {
        $data = $request->validated();
        $entries = array_values((array) $data['lines']);
        $files = array_map(fn (array $l) => $l['photo'] ?? null, $entries);

        $photos->with('deliveries', $files, function (array $paths) use ($request, $delivery, $action, $data, $entries) {
            $lines = [];
            foreach ($entries as $i => $l) {
                $lines[(string) $l['id']] = new ReceptionLine(
                    received: (string) $l['received'], damaged: (string) ($l['damaged'] ?? '0'), damageReason: $l['damage_reason'] ?? null,
                    lotNumber: $l['lot_number'] ?? null, expiresOn: $l['expires_on'] ?? null, photoPath: $paths[$i] ?? null, unit: (string) $l['unit'],
                );
            }
            $tz = (string) config('pain_dore.timezone_display', 'Africa/Porto-Novo');
            $action->handle($this->currentUser($request)->id, $delivery, new ReceptionData(
                driverName: (string) $data['driver_name'], receivedAt: CarbonImmutable::parse((string) $data['received_at'], $tz),
                lines: $lines, vehiclePlate: $data['vehicle_plate'] ?? null, comment: $data['comment'] ?? null,
            ));
        });

        // Même message avec ou sans écart : la réception est aveugle.
        return back()->with('success', 'Réception enregistrée.');
    }

    /** Version du bon affichée à l'utilisateur : on n'agit pas sur un bon modifié entre-temps. */
    private function version(Request $request): int
    {
        return (int) $request->validate(['version' => ['required', 'integer']])['version'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<DeliveryLine>
     */
    private function lines(array $data): array
    {
        return array_map(fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], (string) $l['unit'], location: $l['location'] ?? null), array_values((array) $data['lines']));
    }
}
