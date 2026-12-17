<?php

declare(strict_types=1);

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @return array<string, string> « site:produit » => stock total */
function threeLocationsTotals(): array
{
    return DB::table('stock_levels')->groupBy('site_id', 'product_id')->orderBy('site_id')->orderBy('product_id')
        ->selectRaw("site_id || ':' || product_id AS key, SUM(quantity) AS total")->pluck('total', 'key')->all();
}

it('reprend une base d’avant les trois emplacements sans perdre de stock, de lot ni de bon en cours', function () {
    $this->seed(DemoSeeder::class);
    $migration = require base_path('app/Modules/Inventory/Database/migrations/2026_12_17_300000_three_locations_per_site.php');
    $totals = threeLocationsTotals();
    $lots = DB::table('stock_lots')->sum('quantity');

    // Retour au schéma d'avant : stocks de vente, magasins matières et chambres froides portent le stock.
    $migration->down();
    expect(DB::table('warehouses')->distinct()->pluck('type')->all())->toContain('sales_stock', 'raw_materials', 'cold_room')->not->toContain('dairy');

    $migration->up();

    $perSite = DB::table('warehouses as w')->join('sites as s', 's.id', '=', 'w.site_id')->where('w.type', '<>', 'retired')->where('w.is_active', true)
        ->orderBy('w.code')->get(['s.code', 'w.name'])->groupBy('code')->map(fn ($rows) => $rows->pluck('name')->sort()->values()->all())->all();
    $three = ['Alimentation générale', 'Boulangerie-Pâtisserie', 'Produits laitiers'];
    expect($perSite)->toBe([
        'SITE-01' => ['Alimentation générale', 'Atelier boulangerie', 'Atelier produits laitiers', 'Atelier pâtisserie', 'Boulangerie-Pâtisserie', 'Magasin général', 'Produits laitiers'],
        'SITE-02' => ['Alimentation générale', 'Atelier boulangerie', 'Atelier pâtisserie', 'Boulangerie-Pâtisserie', 'Produits laitiers'],
        'SITE-03' => $three,
    ])
        ->and(threeLocationsTotals())->toBe($totals)
        ->and(DB::table('stock_lots')->sum('quantity'))->toBe($lots)
        ->and(DB::table('stock_levels as l')->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')->where('w.type', 'retired')->where('l.quantity', '<>', 0)->exists())->toBeFalse()
        // Le bon en cours arrive dans l'emplacement principal de chaque article.
        ->and(DB::table('stock_transfer_lines as l')->join('stock_transfers as t', 't.id', '=', 'l.transfer_id')->join('warehouses as w', 'w.id', '=', 'l.to_warehouse_id')
            ->where('t.status', 'sent')->distinct()->pluck('w.type')->all())->toBe(['bakery_pastry']);
    $this->artisan('inventory:verify')->assertSuccessful();
});
