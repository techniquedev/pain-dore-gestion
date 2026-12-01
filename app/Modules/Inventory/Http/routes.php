<?php

declare(strict_types=1);

use App\Modules\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    // Emplacements (écran Administration › Sites & emplacements).
    Route::post('admin/warehouses', [WarehouseController::class, 'store'])->name('admin.warehouses.store');
    Route::put('admin/warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereUuid('warehouse')->name('admin.warehouses.update');
    Route::post('admin/warehouses/{warehouse}/deactivate', [WarehouseController::class, 'deactivate'])->whereUuid('warehouse')->name('admin.warehouses.deactivate');
    Route::post('admin/warehouses/{warehouse}/reactivate', [WarehouseController::class, 'reactivate'])->whereUuid('warehouse')->name('admin.warehouses.reactivate');
});
