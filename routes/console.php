<?php

use App\Services\Sales;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => Sales::expire())->name('order-expiry')->everyMinute()->withoutOverlapping(5);
