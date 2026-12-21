<?php

namespace App\Events;

use App\Models\OkpayOrder;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired once each time an OKPAY order's status changes (from a callback or
 * from a status query). "success" is final, so a payin can only reach it once:
 * that is the safe place to credit a user's balance (use $order->pay_money).
 */
class OkPayOrderStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public OkpayOrder $order,
        public ?string $previousStatus,
    ) {
    }
}
