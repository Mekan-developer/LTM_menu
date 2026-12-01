<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;

/*
| API мобильного приложения клиента: доставка и самовывоз. Описание для разработчика — docs/api-client-app.md.
| Вход: SMS-код → токен в заголовке Authorization: Bearer.
*/
Route::prefix('v1')->name('api.')->group(function () {
    Route::middleware('throttle:app-public')->group(function () {
        Route::get('/config', ConfigController::class)->name('config');
        Route::get('/menu', MenuController::class)->name('menu');
    });

    Route::middleware('throttle:app-auth')->prefix('auth')->name('auth.')->group(function () {
        Route::post('/code', [AuthController::class, 'sendCode'])->name('code');
        Route::post('/verify', [AuthController::class, 'verify'])->name('verify');
    });

    Route::middleware(['auth:app', 'throttle:app-guest'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::prefix('orders')->name('orders.')->group(function () {
            Route::get('/', [OrderController::class, 'index'])->name('index');
            Route::post('/', [OrderController::class, 'store'])->middleware('throttle:app-orders')->name('store');
            Route::get('/{publicToken}', [OrderController::class, 'show'])->name('show');
            Route::post('/{publicToken}/cancel', [OrderController::class, 'cancel'])->name('cancel');
        });
    });
});
