<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\OkPay\OkPayException;
use App\Services\OkPay\OkPayService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private OkPayService $okpay)
    {
    }

    /** POST /api/okpay/payin — create a deposit; send the user to order.pay_url. */
    public function payin(PayinRequest $request): JsonResponse
    {
        return $this->createOrder(fn () => $this->okpay->createPayin($request->validated(), $request->validated('user_id')));
    }

    /** POST /api/okpay/payout — send money to a bank account or wallet. */
    public function payout(PayoutRequest $request): JsonResponse
    {
        return $this->createOrder(fn () => $this->okpay->createPayout($request->validated(), $request->validated('user_id')));
    }

    /** GET /api/okpay/orders/{outTradeNo}?refresh=1 — show an order, optionally re-checking OKPAY. */
    public function show(Request $request, string $outTradeNo): JsonResponse
    {
        $order = OkpayOrder::where('out_trade_no', $outTradeNo)->firstOrFail();

        if ($request->boolean('refresh')) {
            try {
                $this->okpay->refresh($order);
            } catch (OkPayException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage(), 'order' => $order], 502);
            }
        }

        return response()->json(['ok' => true, 'order' => $order]);
    }

    /** GET /api/okpay/balance?currency=INR */
    public function balance(Request $request): JsonResponse
    {
        $currency = $this->currency($request);

        return $this->passThrough(fn () => $this->okpay->client()->balance($currency));
    }

    /** GET /api/okpay/banks?currency=PKR — bank codes for payouts. */
    public function banks(Request $request): JsonResponse
    {
        $currency = $this->currency($request);

        return $this->passThrough(fn () => $this->okpay->client()->bankList($currency));
    }

    /** POST /api/okpay/utr-repair — India only: match a UTR to a payin order. */
    public function utrRepair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'out_trade_no' => ['required', 'string', Rule::exists('okpay_orders', 'out_trade_no')->where('type', OkpayOrder::TYPE_PAYIN)],
            'utr' => ['required', 'string', 'max:64'],
        ]);

        return $this->passThrough(fn () => $this->okpay->client()->utrRepair($data['out_trade_no'], $data['utr']));
    }

    private function createOrder(Closure $create): JsonResponse
    {
        try {
            $order = $create();
        } catch (OkPayException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 503);
        }

        [$status, $ok] = match (true) {
            $order->api_code === 0 => [201, true],                        // accepted by OKPAY
            $order->status === OkpayOrder::STATUS_FAILED => [422, false], // rejected by OKPAY
            default => [202, false],                                      // unknown: stays pending, okpay:sync will settle it
        };

        return response()->json(['ok' => $ok, 'message' => $order->api_msg, 'order' => $order], $status);
    }

    private function currency(Request $request): string
    {
        return strtoupper($request->validate(['currency' => ['required', 'string', 'size:3']])['currency']);
    }

    private function passThrough(Closure $call): JsonResponse
    {
        try {
            $response = $call();
        } catch (OkPayException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }

        return response()->json(['ok' => (string) $response['code'] === '0'] + $response);
    }
}
