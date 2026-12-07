<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Permissions;
use App\Modules\Inventory\Application\Actions\CreateDelivery;
use App\Modules\Inventory\Application\Actions\ReceiveDelivery;
use App\Modules\Inventory\Application\Actions\SendDelivery;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Application\Data\ReceptionLine;
use App\Modules\Inventory\Application\Deliveries;
use App\Modules\Inventory\Application\StockAccess;
use App\Modules\Inventory\Http\Requests\ReceiveDeliveryRequest;
use App\Modules\Shared\Infrastructure\PhotoStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stocks › Bons de livraison : création, envoi, réception à l'aveugle, impression. */
final class DeliveryController extends Controller
{
    private const VIEW = [Permissions::DELIVERY_CREATE, Permissions::DELIVERY_SEND, Permissions::DELIVERY_RECEIVE];

    public function index(Request $request, Deliveries $deliveries, StockAccess $access): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);
        $userId = $this->currentUser($request)->id;

        return Inertia::render('stocks/deliveries/index', [
            'deliveries' => $deliveries->list($userId),
            'form' => Gate::allows(Permissions::DELIVERY_CREATE) ? $access->deliveryForm($userId) : null,
        ]);
    }

    public function store(Request $request, CreateDelivery $action): RedirectResponse
    {
        $this->authorize(Permissions::DELIVERY_CREATE);
        $data = $request->validate([
            'to_site_id' => ['required', 'uuid'], 'from_warehouse_id' => ['required', 'uuid'], 'to_warehouse_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
        ], [], [
            'to_site_id' => 'site destinataire', 'from_warehouse_id' => 'emplacement de départ', 'to_warehouse_id' => 'emplacement d’arrivée',
            'lines' => 'articles', 'lines.*.product_id' => 'article', 'lines.*.quantity' => 'quantité demandée', 'lines.*.unit' => 'unité',
        ]);
        $created = $action->handle(
            $this->currentUser($request)->id, (string) $data['to_site_id'], (string) $data['from_warehouse_id'], (string) $data['to_warehouse_id'],
            array_map(fn (array $l) => new DeliveryLine((string) $l['product_id'], (string) $l['quantity'], (string) $l['unit']), array_values((array) $data['lines'])),
        );

        return to_route('stocks.deliveries.show', $created['id'])->with('success', "Bon {$created['number']} créé, à préparer.");
    }

    public function show(Request $request, string $delivery, Deliveries $deliveries): Response
    {
        abort_unless(Gate::any(self::VIEW), 403);

        return Inertia::render('stocks/deliveries/show', [
            'delivery' => $deliveries->show($this->currentUser($request)->id, $delivery) ?? abort(404),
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
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d+([.,]\d{1,3})?$/'],
            'lines.*.unit' => ['required', 'in:stock,purchase'],
        ], [], ['lines.*.quantity' => 'quantité envoyée', 'lines.*.unit' => 'unité']);
        $sent = [];
        foreach ((array) $data['lines'] as $line) {
            $sent[(string) $line['id']] = ['quantity' => (string) $line['quantity'], 'unit' => (string) $line['unit']];
        }
        $action->handle($this->currentUser($request)->id, $delivery, $sent);

        return back()->with('success', 'Envoi validé : le bon est en cours de livraison.');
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
}
