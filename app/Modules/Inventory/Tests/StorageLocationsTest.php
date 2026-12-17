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
    $other = Fixtures::site('SITE-92');
    $now = now('UTC');
    $dairy = Id::generate();
    $row = ['site_id' => $f['site'], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now];
    DB::table('warehouses')->insert($row + ['id' => $dairy, 'code' => 'SITE-90-E00', 'name' => 'Produits laitiers', 'type' => 'dairy']);
    DB::table('warehouses')->insert(['is_active' => false] + $row + ['id' => Id::generate(), 'code' => 'SITE-90-E09', 'name' => 'Chambre froide', 'type' => 'retired']);   // fermé : masqué

    $locations = app(StorageLocations::class)->bySite([$f['site'], $other]);

    expect($locations)->toBe([$f['site'] => [
        ['id' => $dairy, 'code' => 'SITE-90-E00', 'name' => 'Produits laitiers', 'type' => 'dairy', 'type_label' => 'Produits laitiers', 'is_active' => true],
        ['id' => $f['warehouse'], 'code' => 'SITE-90-E01', 'name' => 'Magasin', 'type' => 'central_store', 'type_label' => 'Magasin général', 'is_active' => true],
    ]])->and(app(StorageLocations::class)->bySite([]))->toBe([]);
});

it('refuse un type d’emplacement inconnu (contrainte CHECK)', function () {
    $f = Fixtures::bakery();
    $now = now('UTC');

    DB::table('warehouses')->insert([
        'id' => Id::generate(), 'site_id' => $f['site'], 'code' => 'X',
        'name' => 'X', 'type' => 'garage', 'created_at' => $now, 'updated_at' => $now,
    ]);
})->throws(Illuminate\Database\QueryException::class);
