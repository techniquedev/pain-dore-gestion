<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\CreateDelivery;
use App\Modules\Inventory\Application\Actions\ReceiveDelivery;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\DeliveryLine;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\ReceptionData;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Database\Seeders\DemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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
        'manager' => $user('gerant@paindore.demo'),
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
        'to_site_id' => $d['site2'], 'from_warehouse_id' => $d['from'],
        'lines' => [['product_id' => $d['flour'], 'quantity' => '2', 'unit' => 'purchase'], ['product_id' => $d['yeast'], 'quantity' => '5', 'unit' => 'stock']],
    ])->assertSessionHasNoErrors();

    return (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');
}

/** @return list<string> identifiants des lignes, dans l'ordre du bon */
function lineIds(string $delivery): array
{
    return DB::table('stock_transfer_lines')->where('transfer_id', $delivery)->orderBy('position')->pluck('id')->all();
}

function deliveryVersion(string $id): int
{
    return (int) DB::table('stock_transfers')->where('id', $id)->value('version');
}

/** Action sur un bon, avec la version affichée. */
function deliveryPost(string $id, string $step, array $data = []): TestResponse
{
    return test()->post("/stocks/deliveries/{$id}/{$step}", $data + ['version' => deliveryVersion($id)]);
}

function sendDelivery(array $d, string $id): void
{
    deliveryAs($d['storekeeper']);
    deliveryPost($id, 'send')->assertSessionHasNoErrors();
}

/** Demande du magasinier : farine et levure proposées, en unité de stock. */
function requestChange(array $d, string $id, string $flour = '60', string $yeast = '5'): TestResponse
{
    [$l1, $l2] = lineIds($id);
    deliveryAs($d['storekeeper']);

    return deliveryPost($id, 'change-request', ['reason' => 'insufficient_stock', 'comment' => 'Sacs mouillés', 'lines' => [
        ['id' => $l1, 'quantity' => $flour, 'unit' => 'stock'], ['id' => $l2, 'quantity' => $yeast, 'unit' => 'stock'],
    ]]);
}

function deliveryStatus(string $id): string
{
    return (string) DB::table('stock_transfers')->where('id', $id)->value('status');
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
        ->and(DB::table('alerts')->where('subject_id', $id)->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('entity_id', $id)->orderBy('id')->pluck('action')->all())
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

    $alert = DB::table('alerts')->where('subject_id', $id)->first();
    expect(stockAt($d['to'], $d['flour']))->toBe('492.500')            // 412,5 + 80 en bon état
        ->and($alert)->type->toBe('gap')->severity->toBe('high')->status->toBe('new')
        ->and($alert->detail)->toContain('envoyé 100 kg, reçu 90 kg, écart 10 kg (manquant)')->toContain('abîmés 10 kg (Sac percé)')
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

    expect(DB::table('alerts')->where('subject_id', $id)->first())->type->toBe('damage')->severity->toBe('medium');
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
    'date avant l’envoi' => [['received_at' => '2026-01-01T08:00'], 'date de réception'],
]);

it('n’accepte qu’un envoi et une réception par bon, et bloque un envoi sans stock', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    DB::table('stock_levels')->where('warehouse_id', $d['from'])->where('product_id', $d['flour'])->update(['quantity' => '99']);

    deliveryAs($d['storekeeper']);
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    expect(DB::table('stock_transfer_lines')->where('transfer_id', $id)->whereNotNull('sent_quantity')->exists())->toBeFalse();
    DB::table('stock_levels')->where('warehouse_id', $d['from'])->where('product_id', $d['flour'])->update(['quantity' => '1350']);
    // Toute quantité saisie est ignorée : l'envoi est exactement celui du bon.
    deliveryPost($id, 'send', ['lines' => [['id' => lineIds($id)[0], 'quantity' => '1', 'unit' => 'stock']]])->assertSessionHasNoErrors();
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    expect(stockAt($d['from'], $d['flour']))->toBe('1250.000');

    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertSessionHasNoErrors();
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertSessionHasErrors('action');
    expect(stockAt($d['to'], $d['flour']))->toBe('512.500');
});

it('laisse la direction modifier un bon à préparer, avec motif et historique', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    $sugar = (string) DB::table('products')->where('sku', 'MP-0003')->value('id');
    $update = fn (array $data) => $this->put("/stocks/deliveries/{$id}", $data + ['version' => deliveryVersion($id)]);
    // Farine 100 -> 50, levure retirée, MP-0003 ajouté.
    $lines = [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'purchase'], ['product_id' => $sugar, 'quantity' => '3', 'unit' => 'stock']];

    $update(['lines' => $lines, 'reason' => ''])->assertSessionHasErrors('reason');
    $update(['lines' => [], 'reason' => 'x'])->assertSessionHasErrors('lines');
    $update(['lines' => $lines, 'reason' => 'Erreur de saisie'])->assertSessionHasNoErrors();
    $update(['lines' => $lines, 'reason' => 'Encore'])->assertSessionHasErrors('action');      // rien ne change

    expect(deliveryStatus($id))->toBe('to_prepare')
        ->and(DB::table('stock_transfer_lines')->where('transfer_id', $id)->orderBy('position')->pluck('requested_quantity')->all())->toBe(['50.000', '0.000', '3.000'])
        ->and(DB::table('sync_outbox')->where('type', 'inventory.delivery.updated')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('entity_id', $id)->where('action', 'inventory.delivery.updated')->count())->toBe(1);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page->has('delivery.lines', 2)->has('delivery.history', 2)
        ->where('delivery.history.1.reason', 'Erreur de saisie')->where('delivery.history.1.changes.0.before', '100')
        ->where('delivery.history.1.changes.0.after', '50')->where('delivery.history.1.changes.2.before', null));
});

it('bloque l’envoi pendant une demande, puis applique les quantités acceptées', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    requestChange($d, $id, '100')->assertSessionHasErrors('action');                         // rien de proposé
    deliveryPost($id, 'change-request', ['lines' => [['id' => lineIds($id)[0], 'quantity' => '1', 'unit' => 'stock']]])->assertSessionHasErrors('reason');
    deliveryPost($id, 'change-request', ['reason' => 'humeur', 'lines' => [['id' => lineIds($id)[0], 'quantity' => '1', 'unit' => 'stock']]])->assertSessionHasErrors('reason');
    requestChange($d, $id, '60', '0')->assertSessionHasNoErrors();

    expect(deliveryStatus($id))->toBe('change_requested')
        ->and(DB::table('stock_transfer_lines')->where('id', lineIds($id)[0])->value('requested_quantity'))->toBe('100.000');   // le bon ne change pas encore
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    requestChange($d, $id, '50')->assertSessionHasErrors('action');
    deliveryPost($id, 'change-request/accept')->assertForbidden();
    deliveryPost($id, 'change-request/refuse', ['comment' => 'x'])->assertForbidden();

    deliveryAs($d['director']);
    $this->get('/overview')->assertInertia(fn (Assert $page) => $page->where('deliveryChanges', 1));
    $this->get('/stocks/deliveries?status=change_requested')->assertInertia(fn (Assert $page) => $page->has('deliveries', 1)
        ->where('counts', ['to_prepare' => 0, 'change_requested' => 1, 'sent' => 1, 'received' => 1, 'cancelled' => 0]));
    $this->put("/stocks/deliveries/{$id}", ['version' => deliveryVersion($id), 'reason' => 'x', 'lines' => [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'stock']]])
        ->assertSessionHasErrors('action');
    deliveryPost($id, 'cancel', ['reason' => 'x'])->assertSessionHasErrors('action');        // décider d'abord
    deliveryPost($id, 'change-request/accept')->assertSessionHasNoErrors();
    deliveryPost($id, 'change-request/accept')->assertSessionHasErrors('action');
    expect(deliveryStatus($id))->toBe('to_prepare');

    sendDelivery($d, $id);
    expect(stockAt($d['from'], $d['flour']))->toBe('1290.000')
        ->and(DB::table('stock_movements')->where('reference_id', $id)->count())->toBe(1)     // levure retirée
        ->and(DB::table('stock_transfer_events')->where('transfer_id', $id)->orderBy('created_at')->orderBy('id')->pluck('type')->all())
        ->toBe(['created', 'change_requested', 'change_accepted', 'sent'])
        ->and(DB::table('sync_outbox')->whereIn('type', ['inventory.delivery.change_requested', 'inventory.delivery.change_accepted'])->count())->toBe(2);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page
        ->where('delivery.history.1.reason', 'Stock insuffisant')->where('delivery.history.1.comment', 'Sacs mouillés')
        ->where('delivery.history.1.author', 'Magasinier général (démo)')->where('delivery.history.1.changes.0.before', '100')
        ->where('delivery.history.1.changes.0.after', '60'));
});

it('annule le bon quand la direction refuse la demande, avec commentaire', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    deliveryPost($id, 'change-request/refuse', ['comment' => 'x'])->assertSessionHasErrors('action');    // aucune demande
    requestChange($d, $id, '0', '0')->assertSessionHasNoErrors();

    deliveryAs($d['director']);
    deliveryPost($id, 'change-request/accept')->assertSessionHasErrors('action');            // il ne resterait rien
    expect(DB::table('stock_transfer_lines')->where('id', lineIds($id)[0])->value('requested_quantity'))->toBe('100.000');
    deliveryPost($id, 'change-request/refuse', ['comment' => ''])->assertSessionHasErrors('comment');
    deliveryPost($id, 'change-request/refuse', ['comment' => 'Refaire un bon demain.'])->assertSessionHasNoErrors();

    expect(deliveryStatus($id))->toBe('cancelled')
        ->and(DB::table('stock_transfer_events')->where('transfer_id', $id)->where('type', 'change_refused')->value('comment'))->toBe('Refaire un bon demain.')
        ->and(DB::table('audit_logs')->where('entity_id', $id)->where('action', 'inventory.delivery.change_refused')->count())->toBe(1)
        ->and(stockAt($d['from'], $d['flour']))->toBe('1350.000');
    deliveryPost($id, 'cancel', ['reason' => 'x'])->assertSessionHasErrors('action');
    deliveryAs($d['storekeeper']);
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    requestChange($d, $id)->assertSessionHasErrors('action');
});

it('annule un bon à préparer sans mouvement, un bon envoyé avec contre-mouvements', function () {
    $d = deliveryDemo();
    $first = newDelivery($d);
    deliveryPost($first, 'cancel', ['reason' => ''])->assertSessionHasErrors('reason');
    deliveryPost($first, 'cancel', ['reason' => 'Doublon'])->assertSessionHasNoErrors();
    expect(deliveryStatus($first))->toBe('cancelled')
        ->and(DB::table('stock_movements')->where('reference_id', $first)->exists())->toBeFalse();

    $id = newDelivery($d);
    sendDelivery($d, $id);
    deliveryPost($id, 'cancel', ['reason' => 'x'])->assertForbidden();
    deliveryAs($d['director']);
    $this->put("/stocks/deliveries/{$id}", ['version' => deliveryVersion($id), 'reason' => 'x', 'lines' => [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'stock']]])
        ->assertSessionHasErrors('action');
    deliveryPost($id, 'cancel', ['reason' => 'Camion en panne'])->assertSessionHasNoErrors();
    deliveryPost($id, 'cancel', ['reason' => 'x'])->assertSessionHasErrors('action');

    expect(deliveryStatus($id))->toBe('cancelled')
        ->and(stockAt($d['from'], $d['flour']))->toBe('1350.000')
        ->and(stockAt($d['to'], $d['flour']))->toBe('412.500')
        ->and(DB::table('stock_movements')->where('reference_id', $id)->count())->toBe(4)     // rien n'est supprimé
        ->and(DB::table('stock_transfer_events')->where('transfer_id', $id)->where('type', 'cancelled')->value('reason'))->toBe('Camion en panne')
        ->and(DB::table('sync_outbox')->where('type', 'inventory.delivery.cancelled')->count())->toBe(2);
    $this->get("/stocks/deliveries/{$id}/print")->assertNotFound();

    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertSessionHasErrors('action');
    $this->get("/stocks/deliveries/{$id}")->assertNotFound();
});

it('ne change plus un bon réceptionné', function () {
    $d = deliveryDemo();
    $id = $d['received'];
    deliveryAs($d['director']);
    $this->put("/stocks/deliveries/{$id}", ['version' => deliveryVersion($id), 'reason' => 'x', 'lines' => [['product_id' => $d['flour'], 'quantity' => '1', 'unit' => 'stock']]])
        ->assertSessionHasErrors('action');
    deliveryPost($id, 'cancel', ['reason' => 'x'])->assertSessionHasErrors('action');
    deliveryPost($id, 'change-request/accept')->assertSessionHasErrors('action');
    deliveryPost($id, 'change-request/refuse', ['comment' => 'x'])->assertSessionHasErrors('action');
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page->where('delivery.can', [
        'send' => false, 'request_change' => false, 'update' => false, 'decide' => false, 'cancel' => false, 'receive' => false, 'print' => true,
    ]));
    expect(deliveryStatus($id))->toBe('received');
});

it('refuse d’agir sur un bon modifié depuis son affichage', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    $seen = deliveryVersion($id);
    $this->put("/stocks/deliveries/{$id}", ['version' => $seen, 'reason' => 'Plus', 'lines' => [['product_id' => $d['flour'], 'quantity' => '200', 'unit' => 'stock']]])
        ->assertSessionHasNoErrors();

    deliveryAs($d['storekeeper']);
    $this->post("/stocks/deliveries/{$id}/send", ['version' => $seen])->assertSessionHasErrors('action');
    $this->post("/stocks/deliveries/{$id}/send")->assertSessionHasErrors('version');
    expect(deliveryStatus($id))->toBe('to_prepare');
});

it('part du magasin général ou d’un site de production, jamais d’un atelier, d’un site sans production ni du site destinataire', function () {
    $d = deliveryDemo();
    $warehouse = fn (string $code) => (string) DB::table('warehouses')->where('code', $code)->value('id');
    $create = fn (string $from, string $to = 'SITE-03') => app(CreateDelivery::class)->handle(
        $d['director'], (string) DB::table('sites')->where('code', $to)->value('id'), $warehouse($from), [new DeliveryLine($d['flour'], '1')],
    );

    expect(fn () => $create('SITE-03-E01', 'SITE-02'))->toThrow(BusinessRuleViolation::class, 'magasin général')
        ->and(fn () => $create('SITE-02-E04'))->toThrow(BusinessRuleViolation::class, 'magasin général')
        ->and(fn () => $create('SITE-02-E01', 'SITE-02'))->toThrow(BusinessRuleViolation::class, 'mise en rayon')
        ->and($create('SITE-02-E01')['number'])->toStartWith('BL-');
});

it('range chaque article dans son emplacement principal, ou dans un autre emplacement autorisé, et refuse le reste', function () {
    $d = deliveryDemo();
    $product = fn (string $sku) => (string) DB::table('products')->where('sku', $sku)->value('id');
    $post = fn (array $lines) => $this->post('/stocks/deliveries', ['to_site_id' => $d['site2'], 'from_warehouse_id' => $d['from'], 'lines' => array_map(
        fn (array $l) => ['product_id' => $product($l[0]), 'quantity' => '1', 'unit' => 'stock'] + (isset($l[1]) ? ['location' => $l[1]] : []), $lines,
    )]);
    deliveryAs($d['director']);

    $post([['MP-0002', 'dairy']])->assertSessionHasErrors([
        'action' => 'Levure boulangère n’est pas autorisé dans l’emplacement « Produits laitiers ». Autorisé : Boulangerie-Pâtisserie (voir la fiche produit).',
    ]);
    $post([['MP-0002', 'cave']])->assertSessionHasErrors();
    expect(DB::table('stock_transfers')->where('status', 'to_prepare')->exists())->toBeFalse();

    $post([['MP-0002'], ['MP-0009', 'grocery'], ['PF-0011']])->assertSessionHasNoErrors();
    $id = (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');
    expect(DB::table('stock_transfer_lines as l')->join('warehouses as w', 'w.id', '=', 'l.to_warehouse_id')->where('l.transfer_id', $id)->orderBy('l.position')->pluck('w.code')->all())
        ->toBe(['SITE-02-E01', 'SITE-02-E02', 'SITE-02-E03']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page
        ->where('delivery.lines.1.location', 'grocery')->where('delivery.lines.1.location_label', 'Alimentation générale'));
});

it('laisse le gérant réceptionner, refuse une réception si la fiche a changé, et signale un surplus à la direction avec le lien du bon', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    sendDelivery($d, $id);

    DB::table('products')->where('id', $d['flour'])->update(['locations' => '["grocery"]', 'main_location' => 'grocery']);
    deliveryAs($d['manager']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id, ['received' => '103']))->assertSessionHasErrors('action');
    expect(session('errors')->first('action'))->toContain('n’est pas autorisé dans l’emplacement « Boulangerie-Pâtisserie »')
        ->and(deliveryStatus($id))->toBe('sent');

    DB::table('products')->where('id', $d['flour'])->update(['locations' => '["bakery_pastry"]', 'main_location' => 'bakery_pastry']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id, ['received' => '103']))->assertSessionHasNoErrors();
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page->has('alerts', 0));     // le gérant ne voit pas les écarts de livraison
    expect(stockAt($d['to'], $d['flour']))->toBe('515.500');

    deliveryAs($d['director']);
    $alert = DB::table('alerts')->where('subject_id', $id)->first();
    expect($alert->detail)->toContain('Farine', 'envoyé 100 kg, reçu 103 kg, écart 3 kg (surplus)');
    $this->get('/alerts')->assertInertia(fn (Assert $page) => $page
        ->where('alerts', fn ($all) => collect($all)->contains(fn ($a) => $a['id'] === $alert->id && $a['subject_type'] === 'transfer' && $a['subject_id'] === $id)));
});

it('refuse chaque étape aux autres rôles et aux autres sites', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);

    foreach (['cashier'] as $role) {
        deliveryAs($d[$role]);
        $this->get('/stocks/deliveries')->assertForbidden();
        $this->get("/stocks/deliveries/{$d['sent']}")->assertForbidden();
        $this->post('/stocks/deliveries', [])->assertForbidden();
        $this->post("/stocks/deliveries/{$id}/send", [])->assertForbidden();
        $this->post("/stocks/deliveries/{$id}/receive", [])->assertForbidden();
        $this->put("/stocks/deliveries/{$id}", [])->assertForbidden();
        foreach (['change-request', 'change-request/accept', 'change-request/refuse', 'cancel'] as $step) {
            $this->post("/stocks/deliveries/{$id}/{$step}", [])->assertForbidden();
        }
    }
    deliveryAs($d['storekeeper']);
    $this->post('/stocks/deliveries', [])->assertForbidden();
    $this->put("/stocks/deliveries/{$id}", [])->assertForbidden();      // le magasinier ne modifie jamais un bon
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

it('ne laisse jamais la direction ni le magasinier général réceptionner, même avec un rôle sur le site', function () {
    $d = deliveryDemo();
    $id = $d['sent'];      // bon de SITE-02, créé par la direction et envoyé par le magasinier général

    deliveryAs($d['director']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page->where('delivery.can.receive', false)->where('delivery.can.cancel', true));
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertForbidden();

    // Même avec un rôle d'agent commercial sur SITE-02 : appel HTTP et appel direct de l'Action.
    $agentRole = (string) DB::table('roles')->where('code', 'sales_agent')->value('id');
    foreach (['director', 'storekeeper'] as $who) {
        DB::table('user_site_roles')->insert(['id' => Id::generate(), 'user_id' => $d[$who], 'site_id' => $d['site2'], 'role_id' => $agentRole, 'created_at' => now(), 'updated_at' => now()]);
        deliveryAs($d[$who]);
        $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertForbidden();
        expect(fn () => app(ReceiveDelivery::class)->handle($d[$who], $id, new ReceptionData('Koffi', now('UTC'), [])))->toThrow(AuthorizationException::class);
    }
    expect(deliveryStatus($id))->toBe('sent');

    deliveryAs($d['agent2']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $page) => $page->where('delivery.can.receive', true));
});

it('imprime le bon du livreur sans quantités ni prix, même pour la direction', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    $this->get("/stocks/deliveries/{$id}/print")->assertNotFound();         // pas encore envoyé

    $this->get("/stocks/deliveries/{$d['sent']}/print")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('stocks/deliveries/print')->has('delivery.articles', 3)
        ->where('delivery.articles.0', fn ($a) => collect($a)->keys()->sort()->values()->all() === ['location', 'name', 'sku'])
        ->where('delivery', fn ($b) => collect($b)->keys()->sort()->values()->all() === ['articles', 'from', 'number', 'sent_at', 'to']));
});

it('traite une alerte : prise en charge puis clôture commentée, direction seulement', function () {
    $d = deliveryDemo();
    $alert = (string) DB::table('alerts')->where('subject_type', 'transfer')->value('id');

    deliveryAs($d['agent3']);
    $this->get('/alerts')->assertForbidden();
    $this->post("/alerts/{$alert}/close", ['comment' => 'x'])->assertForbidden();

    deliveryAs($d['director']);
    // Les 6 alertes de la démo d’avant la caisse, l'écart de remise (500 F de manquant) et la caisse bloquée de SITE-02.
    $this->get('/alerts')->assertOk()->assertInertia(fn (Assert $page) => $page->component('alerts/index')->has('alerts', 8)->where('alerts.0.status_label', 'Nouvelle'));
    $this->post("/alerts/{$alert}/take")->assertSessionHas('success');
    $this->post("/alerts/{$alert}/close", ['comment' => ''])->assertSessionHasErrors('comment');
    $this->post("/alerts/{$alert}/close", ['comment' => 'Bac retrouvé.'])->assertSessionHas('success', 'Alerte close.');
    $this->post("/alerts/{$alert}/take")->assertSessionHasErrors('action');

    expect(DB::table('alerts')->where('id', $alert)->first())->status->toBe('closed')->closing_comment->toBe('Bac retrouvé.')->handled_by->toBe($d['director']);
    $this->get('/overview')->assertInertia(fn (Assert $page) => $page->where('alerts.open_count', 7)->has('alerts.latest', 5));     // écart de remise et caisse bloquée compris
});

/** Trois lots de levure au magasin général : périmé (6 kg), proche (3 kg), lointain (4 kg). */
function yeastLots(array $d): void
{
    $day = fn (int $days) => now('Africa/Porto-Novo')->addDays($days)->format('Y-m-d');
    app(RecordStockMovement::class)->handle($d['director'], [new MovementLine($d['from'], $d['yeast'], MovementType::In, '13', lots: [
        ['lot_number' => 'LOIN', 'expires_on' => $day(60), 'quantity' => '4'],
        ['lot_number' => 'PERIME', 'expires_on' => $day(-1), 'quantity' => '6'],
        ['lot_number' => 'PROCHE', 'expires_on' => $day(5), 'quantity' => '3'],
    ])]);
}

/** @return array<string, string> lot => reste */
function lotsAt(string $warehouse, string $product): array
{
    return DB::table('stock_lots')->where('warehouse_id', $warehouse)->where('product_id', $product)->orderBy('lot_number')->pluck('quantity', 'lot_number')->all();
}

it('propose et envoie d’abord les lots dont la date limite est la plus proche (US-23), et les rend à l’annulation', function () {
    $d = deliveryDemo();
    yeastLots($d);
    $id = newDelivery($d);

    deliveryAs($d['storekeeper']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->where('delivery.lines.0.lots', [])
        ->where('delivery.lines.1.lots.0.lot_number', 'PERIME')->where('delivery.lines.1.lots.0.expired', true)
        ->where('delivery.lines.1.lots.1.lot_number', 'PROCHE')->where('delivery.lines.1.lots.1.expired', false)->where('delivery.lines.1.lots.2.lot_number', 'LOIN'));
    sendDelivery($d, $id);
    expect(lotsAt($d['from'], $d['yeast']))->toBe(['LOIN' => '2.000', 'PERIME' => '6.000', 'PROCHE' => '0.000']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->has('delivery.lines', 3)->where('delivery.lines.1.lot_number', 'PROCHE')
        ->where('delivery.lines.1.sent', '3')->where('delivery.lines.2.lot_number', 'LOIN')->where('delivery.lines.2.sent', '2')->missing('delivery.lines.1.lots'));

    // L'agent réceptionne à l'aveugle : les lots envoyés, sans leurs quantités.
    deliveryAs($d['agent2']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->where('delivery.lines.1.lot_number', 'PROCHE')
        ->missing('delivery.lines.1.sent')->missing('delivery.lines.1.requested')->missing('delivery.lines.1.lots'));
    $this->get('/stocks/deliveries')->assertInertia(fn (Assert $p) => $p->where('deliveries.0.lines_count', 2));      // deux articles, trois lignes
    $this->get("/stocks/deliveries/{$id}/print")->assertInertia(fn (Assert $p) => $p->has('delivery.articles', 2));

    deliveryAs($d['director']);
    deliveryPost($id, 'cancel', ['reason' => 'Erreur'])->assertSessionHasNoErrors();
    expect(lotsAt($d['from'], $d['yeast']))->toBe(['LOIN' => '4.000', 'PERIME' => '6.000', 'PROCHE' => '3.000']);
});

it('laisse le magasinier choisir un autre lot, et suit le lot reçu sans les abîmés', function () {
    $d = deliveryDemo();
    yeastLots($d);
    $id = newDelivery($d);
    $lot = fn (string $number) => (string) DB::table('stock_lots')->where('lot_number', $number)->value('id');
    [$flour, $yeast] = lineIds($id);

    deliveryAs($d['storekeeper']);
    deliveryPost($id, 'send', ['lots' => [$flour => $lot('LOIN')]])->assertSessionHasErrors('action');   // lot d'un autre produit
    expect(deliveryStatus($id))->toBe('to_prepare');
    deliveryPost($id, 'send', ['lots' => [$yeast => $lot('LOIN')]])->assertSessionHasNoErrors();
    expect(lotsAt($d['from'], $d['yeast']))->toBe(['LOIN' => '0.000', 'PERIME' => '6.000', 'PROCHE' => '2.000']);

    deliveryAs($d['agent2']);
    // Une ligne par lot ; le lot et la DLC saisis (L1) sont ignorés : ceux de l'envoi comptent.
    [$flour, $far, $near] = deliveryLotLines($id);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id, [], []))->assertSessionHasErrors('action');       // il manque un lot
    expect(session('errors')->first('action'))->toContain('Quantité reçue manquante')->and(deliveryStatus($id))->toBe('sent');
    $typed = ['unit' => 'stock', 'lot_number' => 'L1', 'expires_on' => '2030-01-31'];
    $this->post("/stocks/deliveries/{$id}/receive", ['lines' => [
        ['id' => $flour, 'unit' => 'stock', 'received' => '100'],
        ['id' => $near, 'received' => '4', 'damaged' => '1', 'damage_reason' => 'Écrasé'] + $typed,
        ['id' => $far, 'received' => '0'] + $typed,
    ]] + reception($id))->assertSessionHasNoErrors();
    expect(lotsAt($d['to'], $d['yeast']))->toBe(['LOIN' => '3.000'])
        ->and(DB::table('stock_transfer_lines')->where('id', $far)->value('lot_number'))->toBe('PROCHE')     // gardé même si rien n'est reçu
        ->and(DB::table('alerts')->where('subject_id', $id)->value('detail'))->toContain('lot PROCHE : envoyé 1 kg, reçu 0 kg', 'lot LOIN : envoyé 4 kg, reçu 4 kg, dont abîmés 1 kg');
});

/** @return list<string> identifiants des lignes d'un bon envoyé, par article puis date limite */
function deliveryLotLines(string $id): array
{
    return DB::table('stock_transfer_lines')->where('transfer_id', $id)->orderBy('position')->orderBy('expires_on')->pluck('id')->all();
}

it('garde une ligne sans lot pour le stock sans lot, où lot et DLC restent facultatifs', function () {
    $d = deliveryDemo();
    app(RecordStockMovement::class)->handle($d['director'], [new MovementLine($d['from'], $d['yeast'], MovementType::In, '2', lots: [
        ['lot_number' => 'DEUX', 'expires_on' => now()->addDays(30)->format('Y-m-d'), 'quantity' => '2'],
    ])]);
    $id = newDelivery($d);
    $before = stockAt($d['to'], $d['yeast']);
    sendDelivery($d, $id);
    expect(DB::table('stock_transfer_lines')->where('transfer_id', $id)->orderBy('position')->orderBy('expires_on')->get(['lot_number', 'sent_quantity'])
        ->map(fn ($l) => [$l->lot_number, $l->sent_quantity])->all())->toBe([[null, '100.000'], ['DEUX', '2.000'], [null, '3.000']]);

    deliveryAs($d['agent2']);
    [$flour, $lot, $loose] = deliveryLotLines($id);
    $this->post("/stocks/deliveries/{$id}/receive", ['lines' => array_map(
        fn (array $l) => ['id' => $l[0], 'unit' => 'stock', 'received' => $l[1], 'damaged' => $l[2], 'damage_reason' => 'Écrasé'], [[$flour, '100', '0'], [$lot, '2', '0'], [$loose, '3', '1']],
    )] + reception($id))->assertSessionHasNoErrors();
    // L'abîmé était sans lot : le lot daté reste entier.
    expect(lotsAt($d['to'], $d['yeast']))->toBe(['DEUX' => '2.000'])
        ->and(stockAt($d['to'], $d['yeast']))->toBe(bcadd($before, '4', 3))
        ->and(DB::table('alerts')->where('subject_id', $id)->value('type'))->toBe('damage');
});

it('ne montre pas au magasinier un lot saisi à la réception', function () {
    $d = deliveryDemo();
    $id = newDelivery($d);
    sendDelivery($d, $id);
    deliveryAs($d['agent2']);
    $this->post("/stocks/deliveries/{$id}/receive", reception($id))->assertSessionHasNoErrors();
    expect(lotsAt($d['to'], $d['yeast']))->toBe(['L1' => '5.000']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->where('delivery.lines.1.lot_number', 'L1'));
    deliveryAs($d['storekeeper']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->where('delivery.lines.1.lot_number', null));
});

it('découpe par lot les bons en cours de livraison à la migration, et les regroupe au retour arrière', function () {
    $d = deliveryDemo();
    yeastLots($d);
    $id = newDelivery($d);
    sendDelivery($d, $id);
    $lines = fn () => DB::table('stock_transfer_lines')->where('transfer_id', $id)->orderBy('position')->orderBy('expires_on')
        ->get(['lot_number', 'sent_quantity'])->map(fn ($l) => [$l->lot_number, $l->sent_quantity])->all();
    $split = [[null, '100.000'], ['PROCHE', '3.000'], ['LOIN', '2.000']];
    expect($lines())->toBe($split);

    $migration = require base_path('app/Modules/Inventory/Database/migrations/2026_12_18_300000_delivery_lines_per_lot.php');
    $migration->down();
    expect($lines())->toBe([[null, '100.000'], ['PROCHE', '5.000']]);
    $migration->up();
    expect($lines())->toBe($split);
});

it('réceptionne un yaourt parti de SITE-01 avec son lot (étape 3 du déroulé de test)', function () {
    $d = deliveryDemo();
    $yogurt = (string) DB::table('products')->where('sku', 'PF-0011')->value('id');
    deliveryAs($d['director']);
    $this->get('/stocks/deliveries')->assertInertia(fn (Assert $p) => $p->where('form', fn ($form) => str_contains((string) json_encode($form), 'SITE-01-E04')));
    $this->post('/stocks/deliveries', ['to_site_id' => $d['site2'], 'from_warehouse_id' => (string) DB::table('warehouses')->where('code', 'SITE-01-E04')->value('id'),
        'lines' => [['product_id' => $yogurt, 'quantity' => '1', 'unit' => 'stock']]])->assertSessionHasNoErrors();
    $id = (string) DB::table('stock_transfers')->where('status', 'to_prepare')->value('id');
    deliveryPost($id, 'send')->assertSessionHasNoErrors();
    deliveryAs($d['manager']);
    $this->get("/stocks/deliveries/{$id}")->assertInertia(fn (Assert $p) => $p->has('delivery.lines', 1)
        ->where('delivery.lines.0.lot_number', fn ($lot) => str_starts_with((string) $lot, 'LOT-')));
});

it('interdit l’envoi d’un lot périmé, choisi ou nécessaire pour compléter', function () {
    $d = deliveryDemo();
    yeastLots($d);
    $id = newDelivery($d);
    [, $yeast] = lineIds($id);
    deliveryAs($d['storekeeper']);
    deliveryPost($id, 'send', ['lots' => [$yeast => (string) DB::table('stock_lots')->where('lot_number', 'PERIME')->value('id')]])->assertSessionHasErrors('action');
    expect(session('errors')->first('action'))->toContain('PERIME', 'est périmé', 'rebut')->and(deliveryStatus($id))->toBe('to_prepare');

    // Hors lots périmés, il reste 4 kg pour 5 demandés.
    $usable = bcsub(stockAt($d['from'], $d['yeast']), '6', 3);
    $out = fn (MovementType $type, string $quantity) => app(RecordStockMovement::class)->handle($d['director'], [new MovementLine($d['from'], $d['yeast'], $type, $quantity)]);
    $out(MovementType::TransferOut, bcsub($usable, '4', 3));
    deliveryPost($id, 'send')->assertSessionHasErrors('action');
    expect(session('errors')->first('action'))->toContain('hors lots périmés', 'disponible 4 kg')
        ->and(fn () => $out(MovementType::Out, '5'))->toThrow(BusinessRuleViolation::class, 'rebut');   // sortie simple : vente, production
    $out(MovementType::Out, '4');
    expect(lotsAt($d['from'], $d['yeast']))->toBe(['LOIN' => '0.000', 'PERIME' => '6.000', 'PROCHE' => '0.000']);
});

it('met un lot périmé au rebut, avec un motif obligatoire', function () {
    $d = deliveryDemo();
    yeastLots($d);
    $move = fn (string $type, ?string $reason) => $this->post('/stocks/movements', ['warehouse_id' => $d['from'], 'type' => $type, 'reason' => $reason, 'lines' => [
        ['product_id' => $d['yeast'], 'quantity' => '6', 'unit' => 'stock', 'lot_id' => (string) DB::table('stock_lots')->where('lot_number', 'PERIME')->value('id')],
    ]]);
    deliveryAs($d['storekeeper']);
    $move('out', 'Sortie')->assertSessionHasErrors('action');
    $move('scrap', null)->assertSessionHasErrors('reason');
    expect(lotsAt($d['from'], $d['yeast'])['PERIME'])->toBe('6.000');
    $move('scrap', 'Date dépassée')->assertSessionHasNoErrors();
    expect(lotsAt($d['from'], $d['yeast']))->toBe(['LOIN' => '4.000', 'PERIME' => '0.000', 'PROCHE' => '3.000'])
        ->and(DB::table('stock_movements')->where('reason', 'Rebut : Date dépassée')->value('type'))->toBe('out');
});

it('ne suit pas la péremption du pain reçu', function () {
    $d = deliveryDemo();
    $bread = (string) DB::table('products')->where('sku', 'PF-0001')->value('id');
    expect(DB::table('stock_transfer_lines')->where('transfer_id', $d['received'])->where('product_id', $bread)->value('expires_on'))->not->toBeNull()
        ->and(DB::table('stock_lots')->where('product_id', $bread)->exists())->toBeFalse();

    // La reprise par la migration l'ignore aussi.
    DB::table('stock_lots')->delete();
    DB::statement('ALTER TABLE stock_transfers ADD COLUMN to_warehouse_id uuid');      // schéma de l'époque : une seule arrivée par bon
    DB::statement('UPDATE stock_transfers t SET to_warehouse_id = (SELECT l.to_warehouse_id FROM stock_transfer_lines l WHERE l.transfer_id = t.id LIMIT 1)');
    $migration = require base_path('app/Modules/Inventory/Database/migrations/2026_12_08_500000_stock_lots_and_expiry_alerts.php');
    (new ReflectionMethod($migration, 'backfill'))->invoke($migration);
    expect(DB::table('stock_lots')->where('product_id', $bread)->exists())->toBeFalse();
});
