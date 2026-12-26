<?php

namespace App\Services\OkPay;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentSettings;
use App\Events\OkPayOrderStatusChanged;
use App\Models\OkpayOrder;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Order-level OKPAY logic: creates payin/payout orders, saves them in
 * okpay_orders, and applies callbacks and status queries to them.
 */
class OkPayService implements PaymentGateway
{
    /**
     * Codes OKPAY documents as definite errors. Any other code (or no answer)
     * means the result is unknown: the order stays pending until a callback
     * or a status query (okpay:sync) settles it.
     */
    private const FAILURE_CODES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 15, 16, 17];

    public function __construct(private OkPayClient $client, private PaymentSettings $settings)
    {
    }

    public function client(): OkPayClient
    {
        return $this->client;
    }

    public function name(): string
    {
        return 'okpay';
    }

    public function label(): string
    {
        return 'OKPAY';
    }

    public function channels(): array
    {
        return config('okpay.channels');
    }

    public function moneyRules(string $type, ?string $currency): array
    {
        // OKPAY: payin amounts have no decimals; payouts up to 2.
        return $type === OkpayOrder::TYPE_PAYIN ? ['integer', 'min:1'] : ['numeric', 'min:1', 'decimal:0,2'];
    }

    public function ensureConfigured(): void
    {
        $this->client->ensureConfigured();
    }

    public function balance(string $currency): string
    {
        $response = $this->client->balance($currency);

        if ((string) $response['code'] !== '0') {
            throw new OkPayException('OKPAY balance query failed: '.($response['msg'] ?? 'code '.$response['code']));
        }

        $row = collect($response['data']['Balance'] ?? [])->firstWhere('code', $currency);

        return (string) ($row['balance'] ?? '0');
    }

    public function utrCurrencies(): array
    {
        return ['INR'];
    }

    public function submitUtr(OkpayOrder $order, string $utr): array
    {
        $response = $this->client->utrRepair($order->out_trade_no, $utr);

        return ['ok' => (string) $response['code'] === '0', 'message' => (string) ($response['msg'] ?? '')];
    }

    public function accepted(OkpayOrder $order): bool
    {
        return $order->api_code === 0;
    }

    /** Create a PayIn (deposit). On success the order has a pay_url to send the user to. */
    public function createPayin(array $input, ?int $userId = null): OkpayOrder
    {
        $params = [
            'currency' => $input['currency'],
            'out_trade_no' => OkpayOrder::newOrderNumber(),
            'pay_type' => $input['pay_type'],
            'money' => (string) (int) $input['money'],
            'notify_url' => config('okpay.payin_notify_url') ?: route('okpay.callback.payin'),
            'returnUrl' => ($input['returnUrl'] ?? null) ?: $this->settings->get('return_url'),
        ] + Arr::only($input, ['attach', 'phone', 'reserve1', 'reserve2', 'reserve3', 'realname', 'email']);

        return $this->submit(OkpayOrder::TYPE_PAYIN, $params, $userId, fn (array $p) => $this->client->collect($p));
    }

    /** Create a PayOut (withdrawal) to a bank account or wallet. */
    public function createPayout(array $input, ?int $userId = null): OkpayOrder
    {
        $params = [
            'currency' => $input['currency'],
            'out_trade_no' => OkpayOrder::newOrderNumber(),
            'pay_type' => $input['pay_type'],
            'money' => $this->formatMoney($input['money']),
            'notify_url' => config('okpay.payout_notify_url') ?: route('okpay.callback.payout'),
        ] + Arr::only($input, ['account', 'userName', 'bankCode', 'phone', 'reserve1', 'reserve2', 'attach']);

        return $this->submit(OkpayOrder::TYPE_PAYOUT, $params, $userId, fn (array $p) => $this->client->payout($p));
    }

    /**
     * Handle a callback (notify) from OKPAY. Returns true when it was valid and
     * applied, so the controller answers "success"; false makes OKPAY retry.
     */
    public function handleCallback(string $type, array $params): bool
    {
        if (! $this->client->verify($params)) {
            Log::warning('[okpay] callback rejected: bad signature', ['type' => $type, 'params' => $params]);

            return false;
        }

        if (trim((string) ($params['mchId'] ?? '')) !== $this->client->mchId()) {
            Log::warning('[okpay] callback rejected: wrong mchId', ['type' => $type, 'params' => $params]);

            return false;
        }

        $outTradeNo = trim((string) ($params['out_trade_no'] ?? ''));

        $applied = DB::transaction(function () use ($type, $params, $outTradeNo) {
            $order = OkpayOrder::ofAccount($this->settings->accountId())
                ->where('gateway', $this->name())
                ->where('type', $type)
                ->where('out_trade_no', $outTradeNo)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return false;
            }

            $money = trim((string) ($params['money'] ?? ''));
            if (is_numeric($money) && abs((float) $money - (float) $order->money) > 0.001) {
                Log::warning('[okpay] callback amount differs from order', [
                    'out_trade_no' => $outTradeNo, 'order_money' => $order->money, 'callback_money' => $money,
                ]);
            }

            $order->callback_payload = $params;
            $order->notified_at = now();
            $this->apply($order, $params);

            return true;
        });

        if (! $applied) {
            Log::warning('[okpay] callback for unknown order', ['type' => $type, 'out_trade_no' => $outTradeNo]);
        }

        return $applied;
    }

    /**
     * Ask OKPAY for the order's current status and apply it.
     *
     * @throws OkPayException
     */
    public function refresh(OkpayOrder $order): OkpayOrder
    {
        $response = $order->isPayin()
            ? $this->client->queryCollect($order->out_trade_no)
            : $this->client->queryPayout($order->out_trade_no);

        if ((string) $response['code'] !== '0' || ! is_array($response['data'] ?? null)) {
            throw new OkPayException(sprintf(
                'OKPAY query failed (code %s): %s',
                $response['code'],
                $response['msg'] ?? ''
            ));
        }

        DB::transaction(function () use ($order, $response) {
            $this->apply(OkpayOrder::lockForUpdate()->findOrFail($order->id), $response['data']);
        });

        return $order->refresh();
    }

    /** @throws OkPayException when OKPAY is not configured (nothing is saved or sent) */
    private function submit(string $type, array $params, ?int $userId, Closure $send): OkpayOrder
    {
        $this->client->ensureConfigured();

        $params = array_filter($params, fn ($value) => $value !== null && $value !== '');

        $order = OkpayOrder::create([
            'user_id' => $userId,
            'account_id' => $this->settings->accountId(),
            'gateway' => $this->name(),
            'type' => $type,
            'out_trade_no' => $params['out_trade_no'],
            'currency' => $params['currency'],
            'pay_type' => $params['pay_type'],
            'money' => $params['money'],
            'account' => $params['account'] ?? null,
            'user_name' => $params['userName'] ?? null,
            'attach' => $params['attach'] ?? null,
            'status' => OkpayOrder::STATUS_PENDING,
            'request_payload' => $params,
        ]);

        try {
            $response = $send($params);
        } catch (OkPayException $e) {
            // We don't know whether OKPAY created the order: keep it pending.
            Log::warning('[okpay] create order: result unknown', ['out_trade_no' => $order->out_trade_no, 'error' => $e->getMessage()]);
            $order->update(['api_msg' => Str::limit('Status unknown: '.$e->getMessage(), 250, '')]);

            return $order;
        }

        $code = $response['code'];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        $order->fill([
            'api_code' => is_numeric($code) ? (int) $code : null,
            'api_msg' => Str::limit((string) ($response['msg'] ?? ''), 250, ''),
            'response_payload' => $response,
            'transaction_id' => $data['transaction_Id'] ?? null,
            'pay_url' => $data['url'] ?? null,
        ]);

        $rejected = in_array($order->api_code, self::FAILURE_CODES, true);
        if ($rejected) {
            $order->status = OkpayOrder::STATUS_FAILED;
            $order->completed_at = now();
        }

        $order->save();

        if ($rejected) {
            OkPayOrderStatusChanged::dispatch($order, OkpayOrder::STATUS_PENDING);
        }

        return $order;
    }

    /** Apply OKPAY order data (from a callback or a query) to a locked order. */
    private function apply(OkpayOrder $order, array $data): void
    {
        $previous = $order->status;

        if (empty($order->transaction_id) && ! empty($data['transaction_Id'])) {
            $order->transaction_id = trim((string) $data['transaction_Id']);
        }

        $amounts = [
            'pay_money' => 'pay_money',
            'real_money' => 'real_money',
            'merchant_ratio' => 'ratio',
            'ratio' => 'ratio',
            'singleratio' => 'single_ratio',
        ];
        foreach ($amounts as $from => $to) {
            $value = trim((string) ($data[$from] ?? ''));
            if (is_numeric($value)) {
                $order->{$to} = $value;
            }
        }

        $new = OkpayOrder::statusFromRemote($data['status'] ?? null);

        // "success" is final, so money is never credited twice.
        $changed = $new !== null && $new !== $previous && $previous !== OkpayOrder::STATUS_SUCCESS;

        if ($new !== null && $new !== $previous && ! $changed) {
            Log::warning('[okpay] ignored status change after success', [
                'out_trade_no' => $order->out_trade_no, 'new_status' => $new,
            ]);
        }

        if ($changed) {
            $order->status = $new;
            $order->completed_at = $new === OkpayOrder::STATUS_PENDING ? null : now();
        }

        $order->save();

        if ($changed) {
            OkPayOrderStatusChanged::dispatch($order, $previous);
        }
    }

    private function formatMoney(mixed $money): string
    {
        return rtrim(rtrim(number_format((float) $money, 2, '.', ''), '0'), '.');
    }
}
