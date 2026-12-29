<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

/*
| Public, read-only catalog for the storefront. Everything here is prefixed
| with /api and shows only what customers may see.
*/
Route::middleware('throttle:240,1')->name('api.')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    // Before /products/{product}, which would match it as well.
    Route::get('/products/filters', [ProductController::class, 'filters'])->name('products.filters');
    Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
});
