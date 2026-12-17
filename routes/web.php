<?php

use App\Http\Controllers\BrandController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\TestMailController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::post('/desk/settings/test-email', TestMailController::class)
    ->middleware(['auth', 'desk', 'throttle:1,1,test-mail-']);

Route::get('/', [StorefrontController::class, 'store'])->name('home');
foreach (['collection', 'bag', 'compare', 'wishlist', 'stores', 'support', 'policies', 'contact', 'deals', 'new'] as $path) {
    Route::get('/'.$path, [StorefrontController::class, 'store']);
}
Route::get('/product/{slug}', [StorefrontController::class, 'store']);
Route::post('/location', [StorefrontController::class, 'location']);
Route::get('/sitemap.xml', [StorefrontController::class, 'sitemap']);
Route::middleware('auth')->group(function () {
    Route::get('/account', [WorkspaceController::class, 'account']);
    Route::get('/inbox', [WorkspaceController::class, 'inbox']);
    Route::post('/inbox/read', [WorkspaceController::class, 'read']);
    Route::middleware('desk')->prefix('desk')->group(function () {
        Route::get('/', [WorkspaceController::class, 'overview']);
        Route::post('/switch', [WorkspaceController::class, 'selectBranch']);
        Route::get('/settings', [BrandController::class, 'index']);
        Route::post('/settings', [BrandController::class, 'save']);
        Route::post('/settings/{id}/publish', [BrandController::class, 'publish'])->whereNumber('id');
        Route::get('/customers', [WorkspaceController::class, 'customers']);
        Route::post('/customers/{id}/contact', [WorkspaceController::class, 'contact'])->whereNumber('id');
    });
});
require __DIR__.'/identity.php';
require __DIR__.'/stock.php';
require __DIR__.'/commerce.php';
require __DIR__.'/devices.php';
require __DIR__.'/reports.php';
