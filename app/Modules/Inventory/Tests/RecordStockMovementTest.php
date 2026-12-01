<?php

declare(strict_types=1);

use App\Modules\Inventory\Application\Actions\RecordStockMovement;
use App\Modules\Inventory\Application\Data\MovementLine;
use App\Modules\Inventory\Application\Data\MovementResult;
use App\Modules\Inventory\Domain\MovementType;
use App\Modules\Shared\Application\Contracts\Outbox;
use App\Modules\Shared\Domain\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

function inventoryMove(array $f, MovementType $type, string $qty, string $actor = 'admin'): MovementResult
{
    return app(RecordStockMovement::class)->handle($f[$actor], [new MovementLine($f['warehouse'], $f['product'], $type, $qty)]);
}

it('enregistre une entrée puis une sortie, niveau et journal cohérents', function () {
    $f = Fixtures::bakery();

    inventoryMove($f, MovementType::In, '25');
    $result = inventoryMove($f, MovementType::Out, '2.5');

    expect(Fixtures::level($f['warehouse'], $f['product']))->toBe('22.500')
        ->and(DB::table('stock_movements')->count())->toBe(2)
        ->and(DB::table('stock_movements')->sum('quantity'))->toEqual('22.500')
        ->and(DB::table('sync_outbox')->count())->toBe(2)
        ->and($result->balances)->toContain('22.500');

    $this->artisan('inventory:verify')->assertSuccessful();
});

it('refuse un mouvement sans la permission', function () {
    $f = Fixtures::bakery();

    inventoryMove($f, MovementType::In, '10', actor: 'cashier');
})->throws(AuthorizationException::class);

it('refuse une sortie qui rendrait le stock négatif', function () {
    $f = Fixtures::bakery();
    inventoryMove($f, MovementType::In, '1');

    expect(fn () => inventoryMove($f, MovementType::Out, '1.001'))->toThrow(BusinessRuleViolation::class);
    expect(Fixtures::level($f['warehouse'], $f['product']))->toBe('1.000')
        ->and(DB::table('stock_movements')->count())->toBe(1);
});

it('autorise le négatif quand le produit le permet', function () {
    $f = Fixtures::bakery(allowNegative: true);

    inventoryMove($f, MovementType::Out, '3');

    expect(Fixtures::level($f['warehouse'], $f['product']))->toBe('-3.000');
});

it('signale le passage sous le seuil d’alerte', function () {
    $f = Fixtures::bakery(threshold: '5');
    inventoryMove($f, MovementType::In, '6');

    expect(inventoryMove($f, MovementType::Out, '2')->belowThreshold)->toBe([$f['product']]);
});

it('est atomique : une erreur après l’écriture du mouvement ne laisse rien', function () {
    $f = Fixtures::bakery();
    inventoryMove($f, MovementType::In, '10');

    app()->instance(Outbox::class, new class implements Outbox
    {
        public function record(string $type, string $entity, string $entityId, int $version, array $payload, ?string $siteId): string
        {
            throw new RuntimeException('panne simulée');
        }
    });

    expect(fn () => inventoryMove($f, MovementType::Out, '4'))->toThrow(RuntimeException::class, 'panne simulée');

    expect(Fixtures::level($f['warehouse'], $f['product']))->toBe('10.000')
        ->and(DB::table('stock_movements')->count())->toBe(1)
        ->and(DB::table('sync_outbox')->count())->toBe(1);
});

it('refuse une quantité mal formée ou à plus de 3 décimales', function (string $qty) {
    $f = Fixtures::bakery();
    // Erreur métier (affichée sous le formulaire) et rien n'est écrit.
    expect(fn () => inventoryMove($f, MovementType::In, $qty))->toThrow(BusinessRuleViolation::class, '3 décimales au plus');
    expect(DB::table('stock_movements')->count())->toBe(0);
})->with(['1.2345', 'abc']);
