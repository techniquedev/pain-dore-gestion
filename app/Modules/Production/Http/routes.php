<?php

declare(strict_types=1);

use App\Modules\Production\Http\Controllers\DairyRequestController;
use App\Modules\Production\Http\Controllers\DispatchController;
use App\Modules\Production\Http\Controllers\PlanController;
use App\Modules\Production\Http\Controllers\ProductionController;
use App\Modules\Production\Http\Controllers\WorkshopController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('production')->name('production.')->group(function () {
    // Direction, gérant, responsable de production.
    Route::get('/', [ProductionController::class, 'index'])->name('index');
    Route::post('thresholds', [ProductionController::class, 'thresholds'])->name('thresholds');
    Route::get('batches/{batch}', [ProductionController::class, 'show'])->whereUuid('batch')->name('batches.show');
    Route::get('batches/{batch}/scraps/{scrap}/photo', [ProductionController::class, 'photo'])->whereUuid(['batch', 'scrap'])->name('batches.photo');

    // Objectifs et commandes. « Demandes de matières » est servie par Inventory.
    Route::get('targets', [PlanController::class, 'targets'])->name('targets');
    Route::post('targets', [PlanController::class, 'storeTargets'])->name('targets.store');
    Route::get('orders', [PlanController::class, 'orders'])->name('orders');
    Route::post('orders', [PlanController::class, 'storeOrder'])->name('orders.store');
    Route::put('orders/{order}', [PlanController::class, 'updateOrder'])->whereUuid('order')->name('orders.update');
    Route::post('orders/{order}/cancel', [PlanController::class, 'cancelOrder'])->whereUuid('order')->name('orders.cancel');
    Route::get('todo', [PlanController::class, 'todo'])->name('todo');
    Route::post('orders/lines/{line}/ready', [PlanController::class, 'orderReady'])->whereUuid('line')->name('orders.ready');

    // Produits laitiers : demande du gérant, décision de la direction, suivi du producteur.
    Route::get('dairy-requests', [DairyRequestController::class, 'index'])->name('dairy');
    Route::post('dairy-requests', [DairyRequestController::class, 'store'])->name('dairy.store');
    foreach (['cancel', 'approve', 'refuse', 'close'] as $step) {
        Route::post("dairy-requests/{dairyRequest}/{$step}", [DairyRequestController::class, $step])->whereUuid('dairyRequest')->name("dairy.{$step}");
    }

    // Boulanger. « Réception des matières » est servie par Inventory.
    Route::get('kneading', [WorkshopController::class, 'kneading'])->name('kneading');
    Route::post('kneading', [WorkshopController::class, 'storeKneading'])->name('kneading.store');
    Route::post('batches/{batch}/hand', [WorkshopController::class, 'hand'])->whereUuid('batch')->name('batches.hand');
    Route::get('yields', [WorkshopController::class, 'yields'])->name('yields');

    // Enfourneur.
    Route::get('oven', [WorkshopController::class, 'oven'])->name('oven');
    Route::post('batches/{batch}/receive', [WorkshopController::class, 'receiveDough'])->whereUuid('batch')->name('batches.receive');
    Route::get('batches/{batch}/bake', [WorkshopController::class, 'bake'])->whereUuid('batch')->name('batches.bake');
    Route::post('batches/{batch}/bake', [WorkshopController::class, 'storeBaking'])->whereUuid('batch')->name('batches.bake.store');

    // Répartition par site et réception.
    Route::get('dispatch', [DispatchController::class, 'index'])->name('dispatch');
    Route::post('batches/{batch}/dispatch', [DispatchController::class, 'store'])->whereUuid('batch')->name('batches.dispatch');
    Route::get('arrivals', [DispatchController::class, 'arrivals'])->name('arrivals');
    Route::post('dispatches/{dispatch}/receive', [DispatchController::class, 'receive'])->whereUuid('dispatch')->name('dispatches.receive');

    // Suivi des opérateurs.
    Route::get('my-batches', [WorkshopController::class, 'mine'])->name('mine');
    Route::get('scraps', [WorkshopController::class, 'scraps'])->name('scraps');

    // Pâtissier et producteur laitier : même écran, chacun sous son droit.
    Route::get('run', [WorkshopController::class, 'run'])->name('run');
    Route::post('run', [WorkshopController::class, 'storeRun'])->name('run.store');
    Route::get('expiries', [WorkshopController::class, 'expiries'])->name('expiries');
    Route::get('stock', [WorkshopController::class, 'stock'])->name('stock');
});
