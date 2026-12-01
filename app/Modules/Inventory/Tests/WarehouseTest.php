<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Inventory\Application\Actions\ChangeWarehouseStatus;
use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Actions\SaveWarehouse;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\WarehouseData;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use App\Modules\Shared\Domain\Id;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function warehouseRow(string $id): object
{
    return DB::table('warehouses')->where('id', Id::toBytes($id))->first();
}

it('crée puis modifie un emplacement, avec audit et outbox', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    $id = app(SaveWarehouse::class)->create($f['admin'], new WarehouseData($f['site'], ' cf-09 ', 'Chambre froide 9', 'cold_room'));
    app(SaveWarehouse::class)->update($f['admin'], $id, new WarehouseData($f['site'], 'CF-09', 'Chambre froide (pâtisserie)', 'cold_room'));

    expect(warehouseRow($id)->code)->toBe('CF-09')
        ->and(warehouseRow($id)->name)->toBe('Chambre froide (pâtisserie)')
        ->and(warehouseRow($id)->version)->toBe(2)
        ->and(DB::table('sync_outbox')->pluck('type')->all())->toBe(['inventory.warehouse.created', 'inventory.warehouse.updated'])
        ->and(DB::table('audit_logs')->pluck('action')->all())->toBe(['inventory.warehouse.created', 'inventory.warehouse.updated']);
});

it('refuse un code déjà pris sur le site, un type inconnu, un site désactivé', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $closed = Fixtures::site('SITE9', active: false);
    $save = app(SaveWarehouse::class);

    expect(fn () => $save->create($f['admin'], new WarehouseData($f['site'], 'MAG', 'Doublon', 'cold_room')))->toThrow(BusinessRuleViolation::class, 'existe déjà')
        ->and(fn () => $save->create($f['admin'], new WarehouseData($f['site'], 'X1', 'X', 'garage')))->toThrow(BusinessRuleViolation::class, 'Type')
        ->and(fn () => $save->create($f['admin'], new WarehouseData($closed, 'X1', 'X', 'cold_room')))->toThrow(BusinessRuleViolation::class, 'désactivé');
});

it('déplace un emplacement sans mouvement, refuse si des mouvements existent', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $other = Fixtures::site('SITE2');
    $empty = app(SaveWarehouse::class)->create($f['admin'], new WarehouseData($f['site'], 'TMP', 'Temporaire', 'cold_room'));

    app(SaveWarehouse::class)->update($f['admin'], $empty, new WarehouseData($other, 'TMP', 'Temporaire', 'cold_room'));
    expect(Id::fromBytes(warehouseRow($empty)->site_id))->toBe($other);

    app(RecordStockMovement::class)->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], MovementType::In, '5')]);
    expect(fn () => app(SaveWarehouse::class)->update($f['admin'], $f['warehouse'], new WarehouseData($other, 'MAG', 'Magasin', 'central_store')))
        ->toThrow(BusinessRuleViolation::class, 'ne peut pas changer de site');
    expect(Id::fromBytes(warehouseRow($f['warehouse'])->site_id))->toBe($f['site']);
});

it('désactive puis réactive un emplacement ; un emplacement inactif refuse les mouvements', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    app(ChangeWarehouseStatus::class)->handle($f['admin'], $f['warehouse'], false);
    expect(fn () => app(RecordStockMovement::class)->handle($f['admin'], [new MovementLine($f['warehouse'], $f['product'], MovementType::In, '5')]))
        ->toThrow(BusinessRuleViolation::class, 'inactif');

    app(ChangeWarehouseStatus::class)->handle($f['admin'], $f['warehouse'], true);
    expect((bool) warehouseRow($f['warehouse'])->is_active)->toBeTrue();
});

it('refuse la gestion des emplacements sans identity.site.manage ou hors du central', function () {
    $f = Fixtures::bakery();

    expect(fn () => app(SaveWarehouse::class)->create($f['admin'], new WarehouseData($f['site'], 'X1', 'X', 'cold_room')))
        ->toThrow(BusinessRuleViolation::class, 'central');
    Fixtures::central();
    expect(fn () => app(ChangeWarehouseStatus::class)->handle($f['cashier'], $f['warehouse'], false))
        ->toThrow(AuthorizationException::class);
});

it('expose les routes des emplacements : visiteur, accès refusé, nominal', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $payload = ['site_id' => $f['site'], 'code' => 'CF-09', 'name' => 'Chambre froide', 'type' => 'cold_room'];

    $this->post('/admin/warehouses', $payload)->assertRedirect('/login');

    $this->actingAs(User::query()->findOrFail($f['cashier']));
    $this->post('/admin/warehouses', $payload)->assertForbidden();
    $this->post("/admin/warehouses/{$f['warehouse']}/deactivate")->assertForbidden();

    $this->actingAs(User::query()->findOrFail($f['admin']));
    $this->post('/admin/warehouses', $payload)->assertSessionHasNoErrors()->assertSessionHas('success', 'Emplacement créé.');
    $this->put("/admin/warehouses/{$f['warehouse']}", ['site_id' => $f['site'], 'code' => 'MAG', 'name' => 'Magasin principal', 'type' => 'central_store'])
        ->assertSessionHas('success', 'Emplacement modifié.');
    $this->post("/admin/warehouses/{$f['warehouse']}/deactivate")->assertSessionHas('success', 'Emplacement désactivé.');
    $this->post("/admin/warehouses/{$f['warehouse']}/reactivate")->assertSessionHas('success', 'Emplacement réactivé.');
    $this->post('/admin/warehouses', ['code' => ''] + $payload)->assertSessionHasErrors('code');
    $this->post('/admin/warehouses', $payload)->assertSessionHasErrors(['action' => 'Le code CF-09 existe déjà sur ce site.']);
});
