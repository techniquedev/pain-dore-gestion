<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\AlertController;
use App\Modules\Inventory\Http\Controllers\DeliveryController;
use App\Modules\Inventory\Http\Controllers\MaterialRequestController;
use App\Modules\Inventory\Http\Controllers\ShelfController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\StockCountController;
use App\Modules\Inventory\Http\Controllers\WorkshopIssueController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    // Stocks › Magasin & stocks, Mouvements.
    Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
    Route::get('stocks/movements', [StockController::class, 'movements'])->name('stocks.movements');
    Route::post('stocks/movements', [StockController::class, 'store'])->name('stocks.movements.store');
    Route::post('stocks/minimums', [StockController::class, 'minimum'])->name('stocks.minimums.store');
    Route::get('stocks/evolution', [StockController::class, 'evolution'])->name('stocks.evolution');

    // Stocks › Bons de livraison.
    Route::get('stocks/deliveries', [DeliveryController::class, 'index'])->name('stocks.deliveries.index');
    Route::post('stocks/deliveries', [DeliveryController::class, 'store'])->name('stocks.deliveries.store');
    Route::get('stocks/deliveries/{delivery}', [DeliveryController::class, 'show'])->whereUuid('delivery')->name('stocks.deliveries.show');
    Route::get('stocks/deliveries/{delivery}/print', [DeliveryController::class, 'print'])->whereUuid('delivery')->name('stocks.deliveries.print');
    Route::post('stocks/deliveries/{delivery}/send', [DeliveryController::class, 'send'])->whereUuid('delivery')->name('stocks.deliveries.send');
    Route::put('stocks/deliveries/{delivery}', [DeliveryController::class, 'update'])->whereUuid('delivery')->name('stocks.deliveries.update');
    Route::post('stocks/deliveries/{delivery}/change-request', [DeliveryController::class, 'requestChange'])->whereUuid('delivery')->name('stocks.deliveries.change.request');
    Route::post('stocks/deliveries/{delivery}/change-request/accept', [DeliveryController::class, 'acceptChange'])->whereUuid('delivery')->name('stocks.deliveries.change.accept');
    Route::post('stocks/deliveries/{delivery}/change-request/refuse', [DeliveryController::class, 'refuseChange'])->whereUuid('delivery')->name('stocks.deliveries.change.refuse');
    Route::post('stocks/deliveries/{delivery}/cancel', [DeliveryController::class, 'cancel'])->whereUuid('delivery')->name('stocks.deliveries.cancel');
    Route::post('stocks/deliveries/{delivery}/receive', [DeliveryController::class, 'receive'])->whereUuid('delivery')->name('stocks.deliveries.receive');
    Route::get('stocks/deliveries/{delivery}/lines/{line}/photo', [DeliveryController::class, 'photo'])->whereUuid(['delivery', 'line'])->name('stocks.deliveries.photo');

    // Production › Demandes de matières : le responsable demande, le magasinier général prépare le bon.
    Route::get('production/requests', [MaterialRequestController::class, 'index'])->name('production.requests');
    Route::post('production/requests', [MaterialRequestController::class, 'store'])->name('production.requests.store');
    Route::post('production/requests/{materialRequest}/cancel', [MaterialRequestController::class, 'cancel'])->whereUuid('materialRequest')->name('production.requests.cancel');

    // Sorties vers les ateliers : émission (magasin), confirmation ou refus (atelier).
    Route::get('stocks/issues', [WorkshopIssueController::class, 'index'])->name('stocks.issues.index');
    Route::post('stocks/issues', [WorkshopIssueController::class, 'store'])->name('stocks.issues.store');
    Route::get('production/materials', [WorkshopIssueController::class, 'materials'])->name('production.materials');
    Route::post('production/materials/{issue}/confirm', [WorkshopIssueController::class, 'confirm'])->whereUuid('issue')->name('production.materials.confirm');
    Route::post('production/materials/{issue}/refuse', [WorkshopIssueController::class, 'refuse'])->whereUuid('issue')->name('production.materials.refuse');

    // Stocks › Mise en rayon.
    Route::get('stocks/shelf', [ShelfController::class, 'index'])->name('stocks.shelf.index');
    Route::post('stocks/shelf', [ShelfController::class, 'store'])->name('stocks.shelf.store');
    Route::post('stocks/shelf/move', [ShelfController::class, 'move'])->name('stocks.shelf.move');

    // Stocks › Inventaire.
    Route::get('stocks/counts', [StockCountController::class, 'index'])->name('stocks.counts.index');
    Route::post('stocks/counts', [StockCountController::class, 'store'])->name('stocks.counts.store');
    Route::post('stocks/counts/{count}/validate', [StockCountController::class, 'validateCount'])->whereUuid('count')->name('stocks.counts.validate');
    Route::post('stocks/counts/{count}/cancel', [StockCountController::class, 'cancel'])->whereUuid('count')->name('stocks.counts.cancel');

    // Pilotage › Alertes.
    Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::post('alerts/{alert}/take', [AlertController::class, 'take'])->whereUuid('alert')->name('alerts.take');
    Route::post('alerts/{alert}/close', [AlertController::class, 'close'])->whereUuid('alert')->name('alerts.close');
});
