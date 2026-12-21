<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentSettings;
use App\Services\OkPay\OkPaySigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * LOCAL TESTING ONLY: a fake OKPAY gateway, so the whole flow can be tried
 * without real credentials. It speaks the same API (signed form posts,
 * {code,msg,data} answers), shows a fake cashier page, and sends signed
 * callbacks to the notify_url. Routes exist only when APP_ENV is local.
 */
class MockGatewayController extends Controller
{
    private const START_BALANCE = 100000;
    private const PAYIN_FEE_PERCENT = 5;
    private const PAYOUT_FEE_PERCENT = 3;
    private const TTL_SECONDS = 86400;

    /** POST /okpay-mock/v1/{endpoint} */
    public function api(Request $request, string $endpoint): JsonResponse
    {
        parse_str($request->getContent(), $params);

        if (! OkPaySigner::verify($params, (string) app(PaymentSettings::class)->get('secret_key'))) {
            return $this->reply(5, 'sign error');
        }

        if (($params['mchId'] ?? null) !== (string) app(PaymentSettings::class)->get('mch_id')) {
            return $this->reply(2, 'mchId error');
        }

        return match ($endpoint) {
            'Collect' => $this->createOrder('payin', $params),
            'Payout' => $this->createOrder('payout', $params),
            'Query/Collect' => $this->query('payin', $params),
            'Query/Payout' => $this->query('payout', $params),
            'balance' => $this->reply(0, 'success', [
                'mchId' => (int) $params['mchId'],
                'Balance' => [['code' => $params['currency'], 'balance' => $this->balance($params['currency'])]],
            ]),
            'PayOut_BankList' => $this->reply(0, 'success', [
                ['bankCode' => '001', 'bankName' => 'Demo Bank'],
                ['bankCode' => '002', 'bankName' => 'Test Bank'],
            ]),
            'UtrRepair' => $this->reply(0, 'pls wait'),
            default => $this->reply(1, 'unknown endpoint'),
        };
    }

    /** GET /okpay-mock/Cashier/Index/{txn} — the page a payer would see. */
    public function cashier(string $txn): View
    {
        $order = $this->order($txn);
        abort_unless($order && $order['type'] === 'payin', 404);

        return view('okpay.mock-cashier', ['order' => $order, 'txn' => $txn]);
    }

    /** POST /okpay-mock/Cashier/Index/{txn} — payer pays (or the payment fails). */
    public function pay(Request $request, string $txn): RedirectResponse
    {
        $order = $this->order($txn);
        abort_unless($order && $order['type'] === 'payin', 404);

        $result = $this->settle($txn, $request->input('result') === 'success');

        return redirect()->away($order['returnUrl'] ?? route('okpay.web.index'))
            ->with($result['delivered'] ? 'success' : 'error', $result['message']);
    }

    /** POST /okpay-mock/payout/{txn}/{result} — pretend the bank transfer finished. */
    public function settlePayout(string $txn, string $result): RedirectResponse
    {
        $order = $this->order($txn);
        abort_unless($order && $order['type'] === 'payout', 404);

        $outcome = $this->settle($txn, $result === 'success');

        return redirect()->route('okpay.web.index')
            ->with($outcome['delivered'] ? 'success' : 'error', $outcome['message']);
    }

    private function createOrder(string $type, array $params): JsonResponse
    {
        $outTradeNo = (string) ($params['out_trade_no'] ?? '');

        if ($outTradeNo === '' || Cache::has($this->key('otn', $outTradeNo))) {
            return $this->reply(6, 'order already exists');
        }

        $money = (float) $params['money'];
        if ($type === 'payout' && $this->payoutCost($money) > $this->balance($params['currency'])) {
            return $this->reply(9, 'Insufficient balance');
        }

        $txn = str_replace('-', '', (string) Str::uuid());

        Cache::put($this->key('order', $txn), $params + ['type' => $type, 'status' => 0], self::TTL_SECONDS);
        Cache::put($this->key('otn', $outTradeNo), $txn, self::TTL_SECONDS);

        $data = ['transaction_Id' => $txn];
        if ($type === 'payin') {
            $data = ['url' => route('okpay.mock.cashier', $txn)] + $data;
        }

        return $this->reply(0, 'success', $data);
    }

    private function query(string $type, array $params): JsonResponse
    {
        $txn = Cache::get($this->key('otn', (string) ($params['out_trade_no'] ?? '')));
        $order = $txn ? $this->order($txn) : null;

        if (! $order || $order['type'] !== $type) {
            return $this->reply(7, 'order does not exists');
        }

        return $this->reply(0, 'success', ['transaction_Id' => $txn, 'mchId' => (int) $order['mchId']] + $this->amounts($order));
    }

    /** Mark the order paid/failed, move the balance, and send the signed callback. */
    private function settle(string $txn, bool $success): array
    {
        $order = $this->order($txn);

        if ($order['status'] === 0) {
            $order['status'] = $success ? 1 : 2;
            Cache::put($this->key('order', $txn), $order, self::TTL_SECONDS);

            if ($success) {
                $amounts = $this->amounts($order);
                $change = $order['type'] === 'payin' ? $amounts['real_money'] : -$amounts['real_money'];
                Cache::put($this->key('balance', $order['currency']), $this->balance($order['currency']) + $change);
            }
        }

        $amounts = $this->amounts($order);
        $callback = [
            'mchId' => $order['mchId'],
            'out_trade_no' => $order['out_trade_no'],
            'currency' => $order['currency'],
            'money' => $order['money'],
            'attach' => $order['attach'] ?? '',
        ];
        if ($order['type'] === 'payin') {
            $callback['pay_money'] = $amounts['pay_money'];
        }
        $callback += [
            'merchant_ratio' => $order['type'] === 'payin' ? self::PAYIN_FEE_PERCENT : self::PAYOUT_FEE_PERCENT,
            'real_money' => $amounts['real_money'],
            'status' => $order['status'],
        ];
        $callback['sign'] = OkPaySigner::sign($callback, (string) app(PaymentSettings::class)->get('secret_key'));

        try {
            $response = Http::asForm()->timeout(15)->post($order['notify_url'], $callback);
            $answer = trim($response->body());
        } catch (\Throwable $e) {
            $answer = 'no answer ('.$e->getMessage().')';
        }

        $delivered = $answer === 'success';
        $label = $order['status'] === 1 ? 'success' : 'failed';

        return [
            'delivered' => $delivered,
            'message' => "Mock OKPAY: {$order['type']} {$order['out_trade_no']} {$label}. Callback answered: \"{$answer}\".",
        ];
    }

    private function amounts(array $order): array
    {
        $money = (float) $order['money'];
        $paid = $order['status'] === 1;

        if ($order['type'] === 'payin') {
            return [
                'out_trade_no' => $order['out_trade_no'],
                'status' => $order['status'],
                'money' => $money,
                'pay_money' => $paid ? $money : 0,
                'ratio' => self::PAYIN_FEE_PERCENT,
                'real_money' => $paid ? round($money * (100 - self::PAYIN_FEE_PERCENT) / 100, 2) : 0,
                'currency' => $order['currency'],
            ];
        }

        return [
            'out_trade_no' => $order['out_trade_no'],
            'status' => $order['status'],
            'money' => $money,
            'ratio' => self::PAYOUT_FEE_PERCENT,
            'singleratio' => 0,
            'real_money' => $this->payoutCost($money),
            'currency' => $order['currency'],
        ];
    }

    private function payoutCost(float $money): float
    {
        return round($money * (100 + self::PAYOUT_FEE_PERCENT) / 100, 2);
    }

    private function balance(string $currency): float
    {
        return (float) Cache::get($this->key('balance', $currency), self::START_BALANCE);
    }

    private function order(string $txn): ?array
    {
        return Cache::get($this->key('order', $txn));
    }

    private function key(string ...$parts): string
    {
        return 'okpay-mock:'.implode(':', $parts);
    }

    private function reply(int $code, string $msg, mixed $data = null): JsonResponse
    {
        return response()->json(['code' => $code, 'msg' => $msg, 'data' => $data]);
    }
}
