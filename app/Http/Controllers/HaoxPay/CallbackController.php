<?php

namespace App\Http\Controllers\HaoxPay;

use App\Http\Controllers\Controller;
use App\Models\OkpayOrder;
use App\Services\Payments\Gateways;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * HaoxPay notifyUrl handlers. HaoxPay retries (up to 5 times) until we answer
 * HTTP 200 with the text "SUCCESS", so anything we can't verify or apply
 * gets "FAIL".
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
        $ok = $this->gateways->forCallback(Gateways::HAOXPAY, $type, $params['referenceId'] ?? null)
            ->handleCallback($type, $params);

        return response($ok ? 'SUCCESS' : 'FAIL', $ok ? 200 : 400)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * The signature covers the exact values HaoxPay sent, so read the raw
     * body (Laravel's input trims strings and turns "" into null).
     */
    private function rawParams(Request $request): array
    {
        $body = $request->getContent();
        $json = json_decode($body, true, 512, JSON_BIGINT_AS_STRING);

        if (is_array($json)) {
            return $json;
        }

        parse_str($body, $params);

        return $params ?: $request->request->all();
    }
}
