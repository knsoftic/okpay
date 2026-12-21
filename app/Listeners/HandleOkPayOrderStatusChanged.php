<?php

namespace App\Listeners;

use App\Events\OkPayOrderStatusChanged;
use App\Models\OkpayOrder;
use Illuminate\Support\Facades\Log;

class HandleOkPayOrderStatusChanged
{
    public function handle(OkPayOrderStatusChanged $event): void
    {
        $order = $event->order;

        Log::info('[okpay] order status changed', [
            'type' => $order->type,
            'out_trade_no' => $order->out_trade_no,
            'from' => $event->previousStatus,
            'to' => $order->status,
            'money' => $order->money,
            'pay_money' => $order->pay_money,
        ]);

        if ($order->isPayin() && $order->status === OkpayOrder::STATUS_SUCCESS) {
            // Deposit received: credit $order->user with $order->pay_money here
            // (OKPAY says to use pay_money, the amount the user really paid).
        }

        if (! $order->isPayin() && $order->status === OkpayOrder::STATUS_FAILED) {
            // Withdrawal failed: give the money back to $order->user here.
        }
    }
}
