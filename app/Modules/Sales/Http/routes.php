<?php

declare(strict_types=1);

use App\Modules\Sales\Http\Controllers\BlockController;
use App\Modules\Sales\Http\Controllers\RegisterController;
use App\Modules\Sales\Http\Controllers\SaleController;
use App\Modules\Sales\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('shop')->name('shop.')->group(function () {
    // Boutiquier, caissière.
    Route::get('register', [RegisterController::class, 'show'])->name('register');
    Route::post('register/open', [RegisterController::class, 'open'])->name('register.open');
    Route::post('register/close', [RegisterController::class, 'close'])->name('register.close');
    Route::post('sales', [RegisterController::class, 'sell'])->name('sales.store');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->whereUuid('sale')->name('sales.show');
    Route::get('sales/{sale}/print', [SaleController::class, 'print'])->whereUuid('sale')->name('sales.print');
    Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->whereUuid('sale')->name('sales.cancel');

    Route::get('my-sales', [SaleController::class, 'products'])->name('my-sales');

    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::get('sessions/{session}/report', [SessionController::class, 'report'])->whereUuid('session')->name('sessions.report');
    Route::post('sessions/{session}/close', [SessionController::class, 'close'])->whereUuid('session')->name('sessions.close');

    // Caisse bloquée : qui a compté explique, le contrôleur du site débloque.
    Route::get('blocks', [BlockController::class, 'index'])->name('blocks.index');
    Route::post('sessions/{session}/explanation', [BlockController::class, 'explain'])->whereUuid('session')->name('blocks.explain');
    Route::post('sessions/{session}/release', [BlockController::class, 'release'])->whereUuid('session')->name('blocks.release');

    // Remise des recettes : qui a compté remet au gérant du site, qui verse à la direction.
    Route::get('handovers', [SessionController::class, 'handovers'])->name('handovers.index');
    Route::post('sessions/{session}/handover', [SessionController::class, 'declare'])->whereUuid('session')->name('handovers.store');
    Route::post('handovers/{handover}/confirm', [SessionController::class, 'confirm'])->whereUuid('handover')->name('handovers.confirm');
    Route::post('remittances/sites/{site}', [SessionController::class, 'remit'])->whereUuid('site')->name('remittances.store');
    Route::post('remittances/{remittance}/confirm', [SessionController::class, 'confirmRemittance'])->whereUuid('remittance')->name('remittances.confirm');
});
