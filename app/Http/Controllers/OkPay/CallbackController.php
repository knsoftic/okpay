<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Models\OkpayOrder;
use App\Services\Payments\Gateways;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * OKPAY notify_url handlers. OKPAY keeps retrying until we answer with the
 * plain text "success", so anything we can't verify or apply gets "fail".
 */
class CallbackController extends Controller
{
    public function __construct(private Gateways $gateways)
    {
    }

    public function payin(Request $request): Response
    {
        return $this->handle($request, OkpayOrder::TYPE_PAYIN);
    }

    public function payout(Request $request): Response
    {
        return $this->handle($request, OkpayOrder::TYPE_PAYOUT);
    }

    private function handle(Request $request, string $type): Response
    {
        $params = $this->rawParams($request);
        $ok = $this->gateways->forCallback(Gateways::OKPAY, $type, $params['out_trade_no'] ?? null)
            ->handleCallback($type, $params);

        return response($ok ? 'success' : 'fail', $ok ? 200 : 400)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * The signature covers the exact values OKPAY sent, so read the raw body
     * instead of $request->all() (Laravel trims strings and turns "" into null).
     */
    private function rawParams(Request $request): array
    {
        if ($request->isJson()) {
            return (array) json_decode($request->getContent(), true);
        }

        parse_str($request->getContent(), $params);

        return $params ?: $request->request->all();
    }
}
