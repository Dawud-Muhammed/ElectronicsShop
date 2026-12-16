<?php

use App\Http\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

foreach (['devices', 'desk/devices'] as $prefix) {
    Route::middleware($prefix === 'devices' ? ['auth'] : ['auth', 'desk'])->prefix($prefix)->group(function () {
        Route::get('/', [DeviceController::class, 'index']);
        Route::post('{sale}/requests', [DeviceController::class, 'create'])->whereNumber('sale')->middleware('throttle:12,1');
        Route::post('{sale}/repairs/{repair}', [DeviceController::class, 'update'])->whereNumber(['sale', 'repair'])->middleware('throttle:30,1');
    });
}
