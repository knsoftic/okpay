<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\OkPay\OkPayClient;
use App\Services\OkPay\OkPayException;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentGateway;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * This app's API (/api/okpay/...) for your website or app. Works with every
 * gateway: send "gateway" = okpay (default) or haoxpay. It uses the main
 * account's credentials and sees only the main account's orders.
 */
class OrderController extends Controller
{
    public function __construct(private Gateways $gateways)
    {
    }

    /** POST /api/okpay/payin — create a deposit; send the user to order.pay_url. */
    public function payin(PayinRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->createOrder(fn () => $this->gateways->get($data['gateway'])->createPayin($data, $data['user_id'] ?? null));
    }

    /** POST /api/okpay/payout — send money to a bank account or wallet. */
    public function payout(PayoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->createOrder(fn () => $this->gateways->get($data['gateway'])->createPayout($data, $data['user_id'] ?? null));
    }

    /** GET /api/okpay/orders/{outTradeNo}?refresh=1 — show an order, optionally re-checking its gateway. */
    public function show(Request $request, string $outTradeNo): JsonResponse
    {
        $order = OkpayOrder::ofAccount(null)->where('out_trade_no', $outTradeNo)->firstOrFail();

        if ($request->boolean('refresh')) {
            try {
                $this->gateways->for($order)->refresh($order);
            } catch (PaymentException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage(), 'order' => $order], 502);
            }
        }

        return response()->json(['ok' => true, 'order' => $order]);
    }

    /** GET /api/okpay/balance?currency=INR&gateway=haoxpay */
    public function balance(Request $request): JsonResponse
    {
        $currency = $this->currency($request);
        $gateway = $this->gatewayFrom($request);

        try {
            $balance = $gateway->balance($currency);
        } catch (PaymentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }

        return response()->json(['ok' => true, 'gateway' => $gateway->name(), 'currency' => $currency, 'balance' => $balance]);
    }

    /** GET /api/okpay/banks?currency=PKR — OKPAY's bank codes for payouts. */
    public function banks(Request $request): JsonResponse
    {
        $currency = $this->currency($request);

        if ($this->gatewayFrom($request)->name() !== Gateways::OKPAY) {
            return response()->json(['ok' => false, 'message' => 'Only OKPAY has a bank list API. HaoxPay bank codes are in its docs.'], 422);
        }

        try {
            $response = app(OkPayClient::class)->bankList($currency);
        } catch (OkPayException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }

        return response()->json(['ok' => (string) $response['code'] === '0'] + $response);
    }

    /** POST /api/okpay/utr-repair — send the UTR of a deposit that was paid but not credited. */
    public function utrRepair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'out_trade_no' => ['required', 'string', Rule::exists('okpay_orders', 'out_trade_no')->where('type', OkpayOrder::TYPE_PAYIN)->whereNull('account_id')],
            'utr' => ['required', 'string', 'max:64'],
        ]);

        $order = OkpayOrder::ofAccount(null)->where('out_trade_no', $data['out_trade_no'])->firstOrFail();

        try {
            $result = $this->gateways->for($order)->submitUtr($order, $data['utr']);
        } catch (PaymentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 502);
        }

        return response()->json($result);
    }

    private function createOrder(Closure $create): JsonResponse
    {
        try {
            $order = $create();
        } catch (PaymentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 503);
        }

        [$status, $ok] = match (true) {
            $this->gateways->for($order)->accepted($order) => [201, true], // accepted by the gateway
            $order->status === OkpayOrder::STATUS_FAILED => [422, false],  // rejected by the gateway
            default => [202, false],                                       // unknown: stays pending, okpay:sync will settle it
        };

        return response()->json(['ok' => $ok, 'message' => $order->api_msg, 'order' => $order], $status);
    }

    private function currency(Request $request): string
    {
        return strtoupper($request->validate(['currency' => ['required', 'string', 'size:3']])['currency']);
    }

    private function gatewayFrom(Request $request): PaymentGateway
    {
        $name = $request->validate(['gateway' => ['nullable', Rule::in($this->gateways->names())]])['gateway'] ?? null;

        return $this->gateways->get($name ?: Gateways::OKPAY);
    }
}
