<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\CreateDelivery;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** Jeu de démonstration : les bons BL-…-0001 (reçu, SITE-03) et BL-…-0002 (en cours, SITE-02) existent déjà. */
function deliveryDemo(): array
{
    test()->seed(DemoSeeder::class);
    $user = fn (string $email) => (string) DB::table('users')->where('email', $email)->value('id');
    $warehouse = fn (string $code) => (string) DB::table('warehouses')->where('code', $code)->value('id');
    $product = fn (string $sku) => (string) DB::table('products')->where('sku', $sku)->value('id');

    return [
        'director' => $user('directeur@paindore.demo'), 'storekeeper' => $user('magasinier.central@paindore.demo'),
        'site_storekeeper' => $user('magasinier.site@paindore.demo'), 'manager' => $user('gerant@paindore.demo'),
        'agent2' => $user('agent.site2@paindore.demo'), 'agent3' => $user('agent.site3@paindore.demo'), 'cashier' => $user('caissiere@paindore.demo'),
        'site2' => (string) DB::table('sites')->where('code', 'SITE-02')->value('id'),
        'from' => $warehouse('SITE-01-E01'), 'to' => $warehouse('SITE-02-E01'),
        'flour' => $product('MP-0001'), 'yeast' => $product('MP-0002'),
        'received' => (string) DB::table('stock_transfers')->where('status', 'received')->value('id'),
        'sent' => (string) DB::table('stock_transfers')->where('status', 'sent')->value('id'),
    ];
}

function deliveryAs(string $userId): void
{
    test()->actingAs(User::query()->findOrFail($userId));
}

/** Bon de 2 sacs de farine (100 kg) et 5 kg de levure vers SITE-02, créé par la direction. */
function newDelivery(array $d): string
{
    deliveryAs($d['director']);
    test()->post('/stocks/deliveries', [
        'to_site_id' => $d['site2'], 'from_warehouse_id' => $d['from'], 'to_warehouse_id' => $d['to'],
        'lines' => [['product_id' => $d['flour'], 'quantity' => '2', 'unit' => 'purchase'], ['product_id' => $d['yeast'], 'quantity' => '5', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors();

    return (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');
}

/** @return list<string> identifiants des lignes, dans l'ordre du bon */
function lineIds(string $delivery): array
{
    return DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->orderBy('position')->pluck('id')->all();
}

function sendDelivery(array $d, string $id, string $flour = '100', string $yeast = '5'): void
{
    [$l1, $l2] = lineIds($id);
    deliveryAs($d['storekeeper']);
    test()->post("/stocks/deliveries/{$id}/send", ['lines' => [
        ['id' => $l1, 'quantity' => $flour, 'unit' => 'stock'], ['id' => $l2, 'quantity' => $yeast, 'unit' => 'stock'],
    ]])->assertSessionHasNoErrors();
}

/** @return array<string, mixed> */
function reception(string $id, array $flour = [], array $yeast = []): array
{
    [$l1, $l2] = lineIds($id);

    return [
        'driver_name' => 'Koffi', 'received_at' => now('Africa/Porto-Novo')->format('Y-m-d\TH:i'),
        'lines' => [
            $flour + ['id' => $l1, 'unit' => 'stock', 'received' => '100'],
            $yeast + ['id' => $l2, 'unit' => 'stock', 'received' => '5', 'lot_number' => 'L1', 'expires_on' => '2027-01-31'],
        ],
    ];
}

function stockAt(string $warehouse, string $product): string
{
    return (string) DB::table('stock_levels')->where('warehouse_id', $warehouse)->where('product_id', $product)->value('quantity');
}

it('déroule un bon conforme : création, envoi, réception, sans alerte', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    expect(DB::table('stock_transfers')->where('id', $id)->value('number'))->toBe('BL-'.now('Africa/Porto-Novo')->format('Y').'-0003')
        ->and(stockAt($d['from'], $d['flour']))->toBe('1350.000');      // créer un bon ne bouge pas le stock

    sendDelivery($d, $id);
    expect(stockAt($d['from'], $d['flour']))->toBe('1250.000')
        ->and(stockAt($d['to'], $d['flour']))->toBe('412.500')
        ->and(DB::table('stock_transfers')->where('id', $id)->value('status'))->toBe('sent');

    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertSessionHasNoErrors()->assertSessionHas('success', 'Réception enregistrée.');

    expect(stockAt($d['to'], $d['flour']))->toBe('512.500')
        ->and(stockAt($d['to'], $d['yeast']))->toBe('17.400')
        ->and(DB::table('stock_transfers')->where('id', $id)->first())->status->toBe('received')->driver_name->toBe('Koffi')
        ->and(DB::table('alerts')->where('transfer_id', $id)->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('entity_id', $id)->pluck('action')->all())
        ->toBe(['inventory.delivery.created', 'inventory.delivery.sent', 'inventory.delivery.received'])
        ->and(DB::table('sync_outbox')->where('type', 'inventory.delivery.received')->count())->toBe(2);
});

it('calcule l’écart, sort les abîmés en perte et ouvre une alerte, sans rien révéler à l’agent', function () {
    Storage::fake();
    $d = deliveryDemo();
    $id = newDelivery($d);
    sendDelivery($d, $id);

    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id,
        ['received' => '90', 'damaged' => '10', 'damage_reason' => 'Sac percé', 'photo' => UploadedFile::fake()->image('sac.jpg')],
    ))->assertSessionHasNoErrors()->assertSessionHas('success', 'Réception enregistrée.');     // même message qu'un bon conforme

    $alert = DB::table('alerts')->where('transfer_id', $id)->first();
    expect(stockAt($d['to'], $d['flour']))->toBe('492.500')            // 412,5 + 80 en bon état
        ->and($alert)->type->toBe('gap')->severity->toBe('high')->status->toBe('new')
        ->and($alert->detail)->toContain('envoyé 100 kg, reçu 90 kg, écart 10 kg')->toContain('abîmés 10 kg (Sac percé)')
        ->and(DB::table('stock_movements')->where('reference_id', $id)->where('type', 'out')->first())
        ->quantity->toBe('-10.000')->reason->toBe('Perte à réception : Sac percé');

    $line = lineIds($id)[0];
    $this->get("/stocks/deliveries/{$id}/lines/{$line}/photo")->assertOk();
    deliveryAs($d['storekeeper']);
    $this->get("/stocks/deliveries/{$id}/lines/{$line}/photo")->assertNotFound();
});

it('ouvre une alerte moyenne pour des abîmés sans écart', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    sendDelivery($d, $id);
    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id, ['damaged' => '1', 'damage_reason' => 'Humide']))->assertSessionHasNoErrors();

    expect(DB::table('alerts')->where('transfer_id', $id)->first())->type->toBe('damage')->severity->toBe('medium');
});

it('refuse une réception incomplète et n’écrit rien', function (array $change, string $message) {
    $d = deliveryDemo();
    $id = newDelivery($d);
    sendDelivery($d, $id);
    deliveryAs($d['agent2']);

    $this->post("/stocks/deliveries/{$id}/receive", array_replace_recursive(reception($id), $change))->assertSessionHasErrors();
    expect(implode(' ', session('errors')->all()))->toContain($message)
        ->and(DB::table('stock_transfers')->where('id', $id)->value('status'))->toBe('sent')
        ->and(stockAt($d['to'], $d['flour']))->toBe('412.500');
})->with([
    'sans livreur' => [['driver_name' => ''], 'nom du livreur'],
    'abîmés sans motif' => [['lines' => [0 => ['damaged' => '1']]], 'motif'],
    'abîmés supérieurs au reçu' => [['lines' => [0 => ['damaged' => '101', 'damage_reason' => 'x']]], 'inclus dans la quantité reçue'],
    'périssable sans lot' => [['lines' => [1 => ['lot_number' => '']]], 'lot et la DLC'],
    'date avant l’envoi' => [['received_at' => '2026-01-01T08:00'], 'date de réception'],
]);

it('n’accepte qu’un envoi et une réception par bon, et bloque un envoi sans stock', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    [$l1, $l2] = lineIds($id);
    $lines = fn (string $q) => ['lines' => [['id' => $l1, 'quantity' => $q, 'unit' => 'stock'], ['id' => $l2, 'quantity' => '0', 'unit' => 'stock']]];

    deliveryAs($d['storekeeper']);
    $this->post("/stocks/deliveries/{$id}/send", $lines('99999'))->assertSessionHasErrors('action');
    $this->post("/stocks/deliveries/{$id}/send", $lines('0'))->assertSessionHasErrors('action');
    expect(DB::table('stock_transfer_lines')->where('id', $l1)->value('sent_quantity'))->toBeNull();
    $this->post("/stocks/deliveries/{$id}/send", $lines('50'))->assertSessionHasNoErrors();
    $this->post("/stocks/deliveries/{$id}/send", $lines('50'))->assertSessionHasErrors('action');
    expect(stockAt($d['from'], $d['flour']))->toBe('1300.000');

    deliveryAs($d['agent2']);
    $data = reception($id, ['received' => '50']);
    unset($data['lines'][1]);      // article non envoyé : absent du bon vu par l'agent
    $this->post("/stocks/deliveries/{$id}/receive", $data)->assertSessionHasNoErrors();
    $this->post("/stocks/deliveries/{$id}/receive", $data)->assertSessionHasErrors('action');
    expect(stockAt($d['to'], $d['flour']))->toBe('462.500');
});

it('refuse un départ hors du magasin central ou une arrivée hors du site destinataire', function () {
    $d = deliveryDemo();
    $create = fn (string $from, string $to) => app(CreateDelivery::class)->handle($d['director'], $d['site2'], $from, $to, [new DeliveryLine($d['flour'], '1')]);

    expect(fn () => $create($d['to'], $d['to']))->toThrow(BusinessRuleViolation::class, 'magasin central')
        ->and(fn () => $create($d['from'], $d['from']))->toThrow(BusinessRuleViolation::class, 'n’appartient pas');
});

it('refuse chaque étape aux autres rôles et aux autres sites', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);

    foreach (['cashier', 'manager', 'site_storekeeper'] as $role) {
        deliveryAs($d[$role]);
        $this->get('/stocks/deliveries')->assertForbidden();
        $this->get("/stocks/deliveries/{$d['sent']}")->assertForbidden();
        $this->post('/stocks/deliveries', [])->assertForbidden();
        $this->post("/stocks/deliveries/{$id}/send", [])->assertForbidden();
        $this->post("/stocks/deliveries/{$id}/receive", [])->assertForbidden();
    }
    deliveryAs($d['storekeeper']);
    $this->post('/stocks/deliveries', [])->assertForbidden();
    $this->post("/stocks/deliveries/{$d['sent']}/receive", [])->assertForbidden();

    deliveryAs($d['agent2']);
    $this->get("/stocks/deliveries/{$id}")->assertNotFound();               // pas encore envoyé
    $this->get("/stocks/deliveries/{$d['received']}")->assertNotFound();    // autre site
    $this->get('/stocks/deliveries')->assertInertia(fn (Assert $page) => $page->has('deliveries', 1)->where('form', null));

    sendDelivery($d, $id);
    deliveryAs($d['agent3']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertForbidden();
    expect(DB::table('stock_transfers')->where('id', $id)->value('status'))->toBe('sent');
});

it('imprime le bon du livreur sans quantités ni prix, même pour la direction', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    $this->get("/stocks/deliveries/{$id}/print")->assertNotFound();         // pas encore envoyé

    $this->get("/stocks/deliveries/{$d['sent']}/print")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('stocks/deliveries/print')->has('delivery.articles', 3)
        ->where('delivery.articles.0', fn ($a) => collect($a)->keys()->sort()->values()->all() === ['name', 'sku'])
        ->where('delivery', fn ($b) => collect($b)->keys()->sort()->values()->all() === ['articles', 'from', 'number', 'sent_at', 'to']));
});

it('traite une alerte : prise en charge puis clôture commentée, direction seulement', function () {
    $d = deliveryDemo();
    $alert = (string) DB::table('alerts')->value('id');

    deliveryAs($d['agent3']);
    $this->get('/alerts')->assertForbidden();
    $this->post("/alerts/{$alert}/close", ['comment' => 'x'])->assertForbidden();

    deliveryAs($d['director']);
    $this->get('/alerts')->assertOk()->assertInertia(fn (Assert $page) => $page->component('alerts/index')->has('alerts', 1)->where('alerts.0.status_label', 'Nouvelle'));
    $this->post("/alerts/{$alert}/take")->assertSessionHas('success');
    $this->post("/alerts/{$alert}/close", ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post("/alerts/{$alert}/close", ['comment' => 'Bac retrouvé.'])->assertSessionHas('success', 'Alerte close.');
    $this->post("/alerts/{$alert}/take")->assertSessionHasErrors('action');

    expect(DB::table('alerts')->first())->status->toBe('closed')->closing_comment->toBe('Bac retrouvé.')->handled_by->toBe($d['director']);
    $this->get('/overview')->assertInertia(fn (Assert $page) => $page->where('alerts.open_count', 0)->has('alerts.latest', 0));
});
