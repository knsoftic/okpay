<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AdminSetupController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\OkPay\DashboardController;
use App\Http\Controllers\OkPay\MockGatewayController;
use App\Http\Controllers\OkPay\PanelOrderController;
use App\Http\Controllers\OkPay\PinController;
use App\Http\Controllers\OkPay\SettingsController;
use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\OpenWorkspace;
use App\Services\Payments\Gateways;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/okpay');

// Login with a 4-digit PIN, for the admin and for every account (locked for a
// few minutes after 5 wrong PINs). The admin PIN is set from the one-time link below.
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

// The pages that work with money: overview with live balance, pay in, pay out, orders.
$workspacePages = function () {
    Route::controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('balance', 'balance')->name('balance');
    });

    Route::controller(PanelOrderController::class)->group(function () {
        Route::get('pay-in', 'payinForm')->name('payin.form');
        Route::post('payin', 'payin')->name('payin');
        Route::get('pay-out', 'payoutForm')->name('payout.form');
        Route::post('payout', 'payout')->name('payout');
        Route::get('orders', 'index')->name('orders');
        Route::get('orders/{outTradeNo}', 'show')->name('order');
        Route::post('orders/{outTradeNo}/refresh', 'refresh')->name('refresh');
        Route::post('orders/{outTradeNo}/utr', 'utr')->name('utr');
        Route::delete('orders', 'destroyAll')->middleware(AdminOnly::class)->name('orders.delete');
        Route::delete('orders/{outTradeNo}', 'destroy')->middleware(AdminOnly::class)->name('order.delete');
    });
};

Route::middleware(['auth', OpenWorkspace::class])->prefix('okpay')->name('okpay.web.')->group(function () use ($workspacePages) {
    // Your own account: the logged-in account's, or the main account for the admin.
    Route::group([], $workspacePages);

    // An account's own PIN (the admin's is in Settings).
    Route::get('pin', [PinController::class, 'edit'])->name('pin');
    Route::put('pin', [PinController::class, 'update'])->name('pin.update');

    Route::middleware(AdminOnly::class)->group(function () use ($workspacePages) {
        // Settings of the main account: gateway credentials, API token, admin PIN.
        Route::controller(SettingsController::class)->group(function () {
            Route::get('settings', 'edit')->name('settings');
            Route::put('settings/{gateway}', 'update')->whereIn('gateway', [Gateways::OKPAY, Gateways::HAOXPAY])->name('settings.update');
            Route::post('settings/api-token', 'regenerateToken')->name('settings.token');
            Route::put('settings/pin', 'updatePin')->name('settings.pin');
        });

        // Accounts: each with its own PIN and its own gateway credentials.
        Route::controller(AccountController::class)->prefix('accounts')->name('accounts.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{account}/edit', 'edit')->whereNumber('account')->name('edit');
            Route::put('{account}', 'update')->whereNumber('account')->name('update');
            Route::put('{account}/gateways/{gateway}', 'updateGateway')->whereNumber('account')
                ->whereIn('gateway', [Gateways::OKPAY, Gateways::HAOXPAY])->name('gateway');
            Route::post('{account}/status', 'updateStatus')->whereNumber('account')->name('status');
        });

        // The same pages as above, opened by the admin for one account.
        Route::prefix('accounts/{workspace}')->whereNumber('workspace')->name('account.')->group($workspacePages);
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
