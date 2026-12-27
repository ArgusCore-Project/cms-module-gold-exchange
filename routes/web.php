<?php

use Illuminate\Support\Facades\Route;
use Modules\GoldExchange\ExchangeController;

Route::middleware('auth')->group(function () {
    Route::get('/gold-exchange', [ExchangeController::class, 'index'])->name('gold.index');
    Route::post('/gold-exchange', [ExchangeController::class, 'exchange'])->middleware('throttle:writing')->name('gold.exchange');
});
