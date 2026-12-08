<?php

declare(strict_types=1);

use App\Modules\Sales\Http\Controllers\RegisterController;
use App\Modules\Sales\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('shop')->name('shop.')->group(function () {
    // Boutiquier, caissière, agent commercial.
    Route::get('register', [RegisterController::class, 'show'])->name('register');
    Route::post('register/open', [RegisterController::class, 'open'])->name('register.open');
    Route::post('register/close', [RegisterController::class, 'close'])->name('register.close');
    Route::post('sales', [RegisterController::class, 'sell'])->name('sales.store');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->whereUuid('sale')->name('sales.show');
    Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->whereUuid('sale')->name('sales.cancel');
    Route::get('sessions', [SaleController::class, 'sessions'])->name('sessions.index');
});
