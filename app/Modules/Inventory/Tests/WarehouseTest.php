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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function warehouseRow(string $id): object
{
    return DB::table('warehouses')->where('id', $id)->first();
}

it('crée puis modifie un emplacement, avec audit et outbox', function () {
    $f = Fixtures::bakery();
    Fixtures::central();

    $id = app(SaveWarehouse::class)->create($f['admin'], $f['site'], new WarehouseData('Chambre froide 9', 'cold_room'));
    app(SaveWarehouse::class)->update($f['admin'], $id, new WarehouseData('Chambre froide (pâtisserie)', 'cold_room'));

    expect(warehouseRow($id)->code)->toBe('SITE-90-E02')
        ->and(warehouseRow($id)->name)->toBe('Chambre froide (pâtisserie)')
        ->and(warehouseRow($id)->version)->toBe(2)
        ->and(DB::table('sync_outbox')->pluck('type')->all())->toBe(['inventory.warehouse.created', 'inventory.warehouse.updated'])
        ->and(DB::table('audit_logs')->pluck('action')->all())->toBe(['inventory.warehouse.created', 'inventory.warehouse.updated']);
});

it('numérote les emplacements par site et refuse un type inconnu ou un site désactivé', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $other = Fixtures::site('SITE-92');
    $closed = Fixtures::site('SITE-99', active: false);
    $save = app(SaveWarehouse::class);
    $cold = new WarehouseData('Froid', 'cold_room');

    expect(warehouseRow($save->create($f['admin'], $other, $cold))->code)->toBe('SITE-92-E01')
        ->and(warehouseRow($save->create($f['admin'], $other, $cold))->code)->toBe('SITE-92-E02')
        ->and(fn () => $save->create($f['admin'], $other, new WarehouseData('X', 'garage')))->toThrow(BusinessRuleViolation::class, 'Type')
        ->and(fn () => $save->create($f['admin'], $closed, $cold))->toThrow(BusinessRuleViolation::class, 'désactivé');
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

    expect(fn () => app(SaveWarehouse::class)->create($f['admin'], $f['site'], new WarehouseData('X', 'cold_room')))
        ->toThrow(BusinessRuleViolation::class, 'central');
    Fixtures::central();
    expect(fn () => app(ChangeWarehouseStatus::class)->handle($f['cashier'], $f['warehouse'], false))
        ->toThrow(AuthorizationException::class);
});

it('expose les routes des emplacements : visiteur, accès refusé, nominal', function () {
    $f = Fixtures::bakery();
    Fixtures::central();
    $payload = ['site_id' => $f['site'], 'name' => 'Chambre froide', 'type' => 'cold_room'];

    $this->post('/admin/warehouses', $payload)->assertRedirect('/login');

    $this->actingAs(User::query()->findOrFail($f['cashier']));
    $this->post('/admin/warehouses', $payload)->assertForbidden();
    $this->post("/admin/warehouses/{$f['warehouse']}/deactivate")->assertForbidden();

    $this->actingAs(User::query()->findOrFail($f['admin']));
    $this->post('/admin/warehouses', $payload)->assertSessionHasNoErrors()->assertSessionHas('success', 'Emplacement créé.');
    $this->put("/admin/warehouses/{$f['warehouse']}", ['name' => 'Magasin principal', 'type' => 'central_store'])
        ->assertSessionHas('success', 'Emplacement modifié.');
    $this->post("/admin/warehouses/{$f['warehouse']}/deactivate")->assertSessionHas('success', 'Emplacement désactivé.');
    $this->post("/admin/warehouses/{$f['warehouse']}/reactivate")->assertSessionHas('success', 'Emplacement réactivé.');
    $this->post('/admin/warehouses', ['name' => ''] + $payload)->assertSessionHasErrors('name');
    $this->put("/admin/warehouses/{$f['warehouse']}", $payload)->assertSessionHasErrors('site_id');
});
