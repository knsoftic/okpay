<?php

use App\Http\Controllers\OkPay\CallbackController;
use App\Http\Controllers\OkPay\OrderController;
use App\Http\Middleware\VerifyOkPayApiToken;
use Illuminate\Support\Facades\Route;

Route::prefix('okpay')->name('okpay.')->group(function () {

    // Called by OKPAY (notify_url). Checked by OKPAY's signature, not by token.
    Route::post('callback/payin', [CallbackController::class, 'payin'])->name('callback.payin');
    Route::post('callback/payout', [CallbackController::class, 'payout'])->name('callback.payout');

    // Our own endpoints. Send "Authorization: Bearer <OKPAY_API_TOKEN>".
    Route::middleware(VerifyOkPayApiToken::class)->group(function () {
        Route::post('payin', [OrderController::class, 'payin'])->name('payin');
        Route::post('payout', [OrderController::class, 'payout'])->name('payout');
        Route::get('orders/{outTradeNo}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('balance', [OrderController::class, 'balance'])->name('balance');
        Route::get('banks', [OrderController::class, 'banks'])->name('banks');
        Route::post('utr-repair', [OrderController::class, 'utrRepair'])->name('utr-repair');
    });
});
