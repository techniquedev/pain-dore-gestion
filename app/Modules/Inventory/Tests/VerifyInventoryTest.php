<?php

declare(strict_types=1);

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/* inventory:verify : la démo complète est cohérente ; un niveau qui contredit le journal ou ses lots est signalé. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('trouve le stock de la démo cohérent, lots compris', function () {
    expect(Artisan::call('inventory:verify'))->toBe(0)
        ->and(Artisan::output())->toContain('les lots à leur emplacement');
});

it('signale un niveau qui ne correspond plus au journal', function () {
    $level = DB::table('stock_levels')->where('quantity', '>', 10)->orderBy('id')->first();
    DB::table('stock_levels')->where('id', $level->id)->update(['quantity' => $level->quantity - 1]);

    expect(Artisan::call('inventory:verify'))->toBe(1)
        ->and(Artisan::output())->toContain('écart(s) entre niveau et journal');
});

it('signale plus de quantité en lots que dans l’emplacement', function () {
    $lot = DB::table('stock_lots')->where('quantity', '>', 0)->orderBy('id')->first();
    DB::table('stock_lots')->where('id', $lot->id)->update(['quantity' => DB::raw('quantity + 100000')]);

    expect(Artisan::call('inventory:verify'))->toBe(1)
        ->and(Artisan::output())->toContain('écart(s) entre lots et niveau')->toContain($lot->warehouse_id);
});

it('est planifiée chaque nuit, avec sales:verify, quel que soit le rôle du serveur', function (string $role) {
    config(['pain_dore.role' => $role]);
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('inventory:verify')->toContain('sales:verify');
})->with(['central', 'site']);
