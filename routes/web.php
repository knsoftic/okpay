<?php

use App\Http\Controllers\Admin\AdminSetupController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\OkPay\DashboardController;
use App\Http\Controllers\OkPay\MockGatewayController;
use App\Http\Controllers\OkPay\SettingsController;
use App\Services\Payments\Gateways;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/okpay');

// Admin login with a 4-digit PIN (locked for a few minutes after 5 wrong PINs).
// The PIN is set from the one-time link below.
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])->name('login.store');
});
Route::post('logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

// One-time link printed by `php artisan okpay:admin-link`: set the admin PIN (first time or forgotten).
Route::middleware('signed:relative')->controller(AdminSetupController::class)->group(function () {
    Route::get('admin/setup', 'create')->name('admin.setup');
    Route::post('admin/setup', 'store')->middleware('throttle:5,1')->name('admin.setup.store');
});

// Admin panel: dashboard (balance, orders, test deposit/payout) and Settings for each gateway.
Route::middleware('auth')->prefix('okpay')->name('okpay.web.')->group(function () {
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('balance', 'balance')->name('balance');
        Route::post('payin', 'payin')->name('payin');
        Route::post('payout', 'payout')->name('payout');
        Route::post('orders/{outTradeNo}/refresh', 'refresh')->name('refresh');
    });

    Route::controller(SettingsController::class)->group(function () {
        Route::get('settings', 'edit')->name('settings');
        Route::put('settings/{gateway}', 'update')->whereIn('gateway', [Gateways::OKPAY, Gateways::HAOXPAY])->name('settings.update');
        Route::post('settings/api-token', 'regenerateToken')->name('settings.token');
        Route::put('settings/pin', 'updatePin')->name('settings.pin');
    });
});

// Mock OKPAY gateway for trying the flow without real credentials. It has no
// login, so it only exists on a local/testing machine, never in production.
if (app()->environment(['local', 'testing'])) {
    Route::prefix('okpay-mock')->name('okpay.mock.')->controller(MockGatewayController::class)->group(function () {
        Route::post('v1/{endpoint}', 'api')->where('endpoint', '.*')->name('api');
        Route::get('Cashier/Index/{txn}', 'cashier')->name('cashier');
        Route::post('Cashier/Index/{txn}', 'pay')->name('cashier.pay');
        Route::post('payout/{txn}/{result}', 'settlePayout')->whereIn('result', ['success', 'failed'])->name('payout.settle');
    });
}
