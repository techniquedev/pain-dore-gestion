<?php

declare(strict_types=1);

use App\Modules\Shared\Application\Contracts\StorageLocations;
use App\Modules\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

uses(RefreshDatabase::class);

it('liste les emplacements par site, triés par code, avec le libellé du type', function () {
    $f = Fixtures::bakery();
    $other = Fixtures::site('SITE2');
    $now = now('UTC');
    $cold = Id::generate();
    DB::table('warehouses')->insert([
        'id' => Id::toBytes($cold), 'site_id' => Id::toBytes($f['site']), 'code' => 'CF-01',
        'name' => 'Chambre froide', 'type' => 'cold_room', 'created_at' => $now, 'updated_at' => $now,
    ]);

    $locations = app(StorageLocations::class)->bySite([$f['site'], $other]);

    expect($locations)->toBe([$f['site'] => [
        ['id' => $cold, 'code' => 'CF-01', 'name' => 'Chambre froide', 'type' => 'cold_room', 'type_label' => 'Chambre froide', 'is_active' => true],
        ['id' => $f['warehouse'], 'code' => 'MAG', 'name' => 'Magasin', 'type' => 'central_store', 'type_label' => 'Magasin central', 'is_active' => true],
    ]])->and(app(StorageLocations::class)->bySite([]))->toBe([])
        ->and(app(StorageLocations::class)->types())->toHaveCount(8);
});

it('refuse un type d’emplacement inconnu (contrainte CHECK)', function () {
    $f = Fixtures::bakery();
    $now = now('UTC');

    DB::table('warehouses')->insert([
        'id' => Id::toBytes(Id::generate()), 'site_id' => Id::toBytes($f['site']), 'code' => 'X',
        'name' => 'X', 'type' => 'garage', 'created_at' => $now, 'updated_at' => $now,
    ]);
})->throws(Illuminate\Database\QueryException::class);
