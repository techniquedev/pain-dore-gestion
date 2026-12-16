<?php

declare(strict_types=1);

use App\Modules\Production\Http\Controllers\ProductionController;
use App\Modules\Production\Http\Controllers\WorkshopController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('production')->name('production.')->group(function () {
    // Direction, gérant.
    Route::get('/', [ProductionController::class, 'index'])->name('index');
    Route::post('thresholds', [ProductionController::class, 'thresholds'])->name('thresholds');
    Route::get('batches/{batch}', [ProductionController::class, 'show'])->whereUuid('batch')->name('batches.show');
    Route::get('batches/{batch}/scraps/{scrap}/photo', [ProductionController::class, 'photo'])->whereUuid(['batch', 'scrap'])->name('batches.photo');

    // Boulanger. « Réception des matières » est servie par Inventory.
    Route::get('kneading', [WorkshopController::class, 'kneading'])->name('kneading');
    Route::post('kneading', [WorkshopController::class, 'storeKneading'])->name('kneading.store');
    Route::post('kneading/from-issue', [WorkshopController::class, 'startIssue'])->name('kneading.from-issue');
    Route::get('oven', [WorkshopController::class, 'oven'])->name('oven');
    Route::post('batches/{batch}/oven', [WorkshopController::class, 'sendToOven'])->whereUuid('batch')->name('batches.oven');
    Route::get('batches/{batch}/bake', [WorkshopController::class, 'bake'])->whereUuid('batch')->name('batches.bake');
    Route::post('batches/{batch}/bake', [WorkshopController::class, 'storeBaking'])->whereUuid('batch')->name('batches.bake.store');
    Route::get('my-batches', [WorkshopController::class, 'mine'])->name('mine');
    Route::get('scraps', [WorkshopController::class, 'scraps'])->name('scraps');
    Route::get('yields', [WorkshopController::class, 'yields'])->name('yields');

    // Pâtissier, yaourts et glaces.
    Route::get('run', [WorkshopController::class, 'run'])->name('run');
    Route::post('run', [WorkshopController::class, 'storeRun'])->name('run.store');
    Route::get('expiries', [WorkshopController::class, 'expiries'])->name('expiries');
    Route::get('stock', [WorkshopController::class, 'stock'])->name('stock');
});
