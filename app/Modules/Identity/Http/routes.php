<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\SiteController;
use App\Modules\Identity\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Administration (semaine 2). Les droits sont vérifiés dans chaque contrôleur
// (FormRequest / authorize) puis revérifiés par les Actions.
Route::middleware(['web', 'auth'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->whereUuid('user')->name('users.deactivate');
    Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->whereUuid('user')->name('users.reactivate');
    Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->whereUuid('user')->name('users.unlock');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');

    Route::get('sites', [SiteController::class, 'index'])->name('sites.index');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');
    Route::put('sites/{site}', [SiteController::class, 'update'])->whereUuid('site')->name('sites.update');
    Route::post('sites/{site}/deactivate', [SiteController::class, 'deactivate'])->whereUuid('site')->name('sites.deactivate');
    Route::post('sites/{site}/reactivate', [SiteController::class, 'reactivate'])->whereUuid('site')->name('sites.reactivate');
});
