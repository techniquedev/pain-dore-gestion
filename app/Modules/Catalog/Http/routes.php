<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Catalog\Http\Controllers\RecipeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::get('products/{product}/photo', [ProductController::class, 'photo'])->whereUuid('product')->name('products.photo');
    Route::get('products/{product}', [ProductController::class, 'show'])->whereUuid('product')->name('products.show');
    Route::put('products/{product}', [ProductController::class, 'update'])->whereUuid('product')->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->whereUuid('product')->name('products.destroy');
    Route::post('products/{product}/archive', [ProductController::class, 'archive'])->whereUuid('product')->name('products.archive');
    Route::post('products/{product}/restore', [ProductController::class, 'restore'])->whereUuid('product')->name('products.restore');
    Route::post('products/{product}/prices', [ProductController::class, 'price'])->whereUuid('product')->name('products.price');
    Route::post('products/{product}/reference-cost', [ProductController::class, 'referenceCost'])->whereUuid('product')->name('products.reference-cost');
    Route::post('categories', [ProductController::class, 'storeCategory'])->name('categories.store');

    Route::get('recipes/create', [RecipeController::class, 'form'])->name('recipes.create');
    Route::post('recipes', [RecipeController::class, 'store'])->name('recipes.store');
    Route::get('recipes/{code}', [RecipeController::class, 'show'])->where('code', '[A-Za-z0-9-]+')->name('recipes.show');
    Route::get('recipes/{code}/new-version', [RecipeController::class, 'form'])->where('code', '[A-Za-z0-9-]+')->name('recipes.edit');
});
