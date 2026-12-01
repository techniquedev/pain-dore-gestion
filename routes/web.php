<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('root');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [HomeController::class, 'dashboard'])->name('dashboard');
    Route::get('home', [HomeController::class, 'home'])->name('home');
    Route::get('overview', [HomeController::class, 'overview'])->name('overview');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
