<?php

use App\Http\Controllers\OkPay\DashboardController;
use App\Http\Controllers\OkPay\MockGatewayController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// OKPAY test dashboard and mock gateway. They have no login, so they only
// exist on a local/testing machine, never in production.
if (app()->environment(['local', 'testing'])) {
    Route::prefix('okpay')->name('okpay.web.')->controller(DashboardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('payin', 'payin')->name('payin');
        Route::post('payout', 'payout')->name('payout');
        Route::post('orders/{outTradeNo}/refresh', 'refresh')->name('refresh');
    });

    Route::prefix('okpay-mock')->name('okpay.mock.')->controller(MockGatewayController::class)->group(function () {
        Route::post('v1/{endpoint}', 'api')->where('endpoint', '.*')->name('api');
        Route::get('Cashier/Index/{txn}', 'cashier')->name('cashier');
        Route::post('Cashier/Index/{txn}', 'pay')->name('cashier.pay');
        Route::post('payout/{txn}/{result}', 'settlePayout')->whereIn('result', ['success', 'failed'])->name('payout.settle');
    });
}
