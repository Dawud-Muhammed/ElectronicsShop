<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'desk'])->prefix('desk')->group(function () {
    Route::get('products', [CatalogController::class, 'index']);
    Route::post('products/save', [CatalogController::class, 'save']);
    Route::post('products/term', [CatalogController::class, 'term']);
    Route::post('products/{product}/media', [CatalogController::class, 'media'])->whereNumber('product');
    Route::post('products/{product}/state', [CatalogController::class, 'state'])->whereNumber('product');
    Route::get('stock', [StockController::class, 'index']);
    Route::post('stock', [StockController::class, 'mutate']);
});
