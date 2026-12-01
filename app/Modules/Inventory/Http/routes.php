<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    // Stocks › Magasin & stocks, Mouvements.
    Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
    Route::get('stocks/movements', [StockController::class, 'movements'])->name('stocks.movements');
    Route::post('stocks/movements', [StockController::class, 'store'])->name('stocks.movements.store');
    Route::post('stocks/minimums', [StockController::class, 'minimum'])->name('stocks.minimums.store');

    // Emplacements (écran Administration › Sites & emplacements).
    Route::post('admin/warehouses', [WarehouseController::class, 'store'])->name('admin.warehouses.store');
    Route::put('admin/warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereUuid('warehouse')->name('admin.warehouses.update');
    Route::post('admin/warehouses/{warehouse}/deactivate', [WarehouseController::class, 'deactivate'])->whereUuid('warehouse')->name('admin.warehouses.deactivate');
    Route::post('admin/warehouses/{warehouse}/reactivate', [WarehouseController::class, 'reactivate'])->whereUuid('warehouse')->name('admin.warehouses.reactivate');
});
