<?php

namespace App\Services\HaoxPay;

use App\Events\OkPayOrderStatusChanged;
use App\Models\OkpayOrder;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * HaoxPay orders: creates payin/payout orders (saved in okpay_orders with
 * gateway "haoxpay"), and applies callbacks and status queries to them.
 * Our field names (account, bankCode, userName, phone, ...) are mapped to
 * HaoxPay's here, and amounts are converted to the currency's smallest unit.
 */
class HaoxPayService implements PaymentGateway
{
    /**
     * Codes HaoxPay documents as errors: the order was not created. Any other
     * answer (or none) means the result is unknown: the order stays pending
     * until a callback or a status query (okpay:sync) settles it.
     */
    private const FAILURE_CODES = [
        '-1', '-2', '-3', '-4', '-5', '-6', '-7', '-8', '-9', '-10', '-11', '-12', '-13', '-14', '-15', '-16',
        '-23', '-24', '-25', '-26', '-27', '-28', '-29',
    ];

    /** Currencies whose payin accepts payer details and a redirect URL. */
    private const PAYER_DETAILS = ['BDT', 'IDR'];

    /** Currencies that take a UTR / transaction id for a paid but not credited payin. */
    private const UTR_CURRENCIES = ['INR', 'PKR'];

    public function __construct(private HaoxPayClient $client, private PaymentSettings $settings)
    {
    }

    public function client(): HaoxPayClient
    {
        return $this->client;
    }

    public function name(): string
    {
        return 'haoxpay';
    }

    public function label(): string
    {
        return 'HaoxPay';
    }

    public function channels(): array
    {
        return config('haoxpay.channels');
    }

    public function moneyRules(string $type, ?string $currency): array
    {
        return $this->unit((string) $currency) === 1
            ? ['integer', 'min:1']
            : ['numeric', 'min:1', 'decimal:0,2'];
    }

    public function ensureConfigured(): void
    {
        $this->client->ensureConfigured();
    }

    public function createPayin(array $input, ?int $userId = null): OkpayOrder
    {
        $currency = $input['currency'];

        $params = [
            'referenceId' => OkpayOrder::newOrderNumber(),
            'amount' => $this->toMinor($currency, $input['money']),
            'notifyUrl' => config('haoxpay.payin_notify_url') ?: route('haoxpay.callback.payin'),
            'payMethod' => '1', // cashier page
            // India's cashier takes no method code.
            'payMethodCode' => $currency === 'INR' ? null : $input['pay_type'],
        ];

        if (in_array($currency, self::PAYER_DETAILS, true)) {
            $params += [
                'payerName' => $input['realname'] ?? null,
                'payerPhone' => $input['phone'] ?? null,
                'payerEmail' => $input['email'] ?? null,
                'redirectUrl' => ($input['returnUrl'] ?? null) ?: $this->settings->get('haoxpay_return_url'),
            ];
        }

        return $this->submit(OkpayOrder::TYPE_PAYIN, $input, $params, $userId);
    }

    public function createPayout(array $input, ?int $userId = null): OkpayOrder
    {
        $currency = $input['currency'];
        $method = $input['pay_type'];
        $account = $input['account'] ?? null;
        $bankCode = ($input['bankCode'] ?? null) ?: (config('haoxpay.wallet_bank_codes')[$currency][$method] ?? null);

        $params = [
            'referenceId' => OkpayOrder::newOrderNumber(),
            'amount' => $this->toMinor($currency, $input['money']),
            'payMethodCode' => $method,
            'notifyUrl' => config('haoxpay.payout_notify_url') ?: route('haoxpay.callback.payout'),
        ];

        $params += match ($currency) {
            'INR' => $method === 'UPI'
                ? ['accountData' => $account, 'payeeName' => $input['userName'] ?? null]
                : ['bankAccount' => $account, 'bankCode' => $bankCode, 'payeeName' => $input['userName'] ?? null],
            'BDT' => ['bankAccount' => $account, 'payeeName' => $input['userName'] ?? null, 'payeePhone' => $input['phone'] ?? null],
            'IDR' => [
                'bankAccount' => $account, 'bankCode' => $bankCode,
                'payeeName' => $input['userName'] ?? null, 'payeePhone' => $input['phone'] ?? null,
            ],
            default => ['bankAccount' => $account, 'bankCode' => $bankCode],
        };

        return $this->submit(OkpayOrder::TYPE_PAYOUT, $input, $params, $userId);
    }

    /**
     * Handle a callback from HaoxPay. Returns true when it was valid and
     * applied, so the controller answers "SUCCESS"; false makes HaoxPay retry.
     */
    public function handleCallback(string $type, array $params): bool
    {
        if (! $this->client->verify($params)) {
            Log::warning('[haoxpay] callback rejected: bad signature', ['type' => $type, 'params' => $params]);

            return false;
        }

        if (trim((string) ($params['merchantId'] ?? '')) !== $this->client->merchantId()) {
            Log::warning('[haoxpay] callback rejected: wrong merchantId', ['type' => $type, 'params' => $params]);

            return false;
        }

        $referenceId = trim((string) ($params['referenceId'] ?? ''));

        $applied = DB::transaction(function () use ($type, $params, $referenceId) {
            $order = OkpayOrder::ofAccount($this->settings->accountId())
                ->where('gateway', $this->name())
                ->where('type', $type)
                ->where('out_trade_no', $referenceId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return false;
            }

            $order->callback_payload = $params;
            $order->notified_at = now();
            $this->apply($order, $params);

            return true;
        });

        if (! $applied) {
            Log::warning('[haoxpay] callback for unknown order', ['type' => $type, 'referenceId' => $referenceId]);
        }

        return $applied;
    }

    public function refresh(OkpayOrder $order): OkpayOrder
    {
        $response = $order->isPayin()
            ? $this->client->payinStatus($order->currency, $order->out_trade_no)
            : $this->client->payoutStatus($order->currency, $order->out_trade_no);

        if ($response['code'] !== '200' || ! is_array($response['data'] ?? null)) {
            throw new HaoxPayException(sprintf('HaoxPay query failed (code %s): %s', $response['code'], $response['msg'] ?? ''));
        }

        DB::transaction(function () use ($order, $response) {
            $this->apply(OkpayOrder::lockForUpdate()->findOrFail($order->id), $response['data']);
        });

        return $order->refresh();
    }

    public function balance(string $currency): string
    {
        $response = $this->client->balance($currency);

        if ($response['code'] !== '200' || ! isset($response['data']['balance'])) {
            throw new HaoxPayException('HaoxPay balance query failed: '.($response['msg'] ?? 'code '.$response['code']));
        }

        return $this->fromMinor($currency, $response['data']['balance']);
    }

    public function utrCurrencies(): array
    {
        return self::UTR_CURRENCIES;
    }

    public function submitUtr(OkpayOrder $order, string $utr): array
    {
        if (! in_array($order->currency, self::UTR_CURRENCIES, true)) {
            throw new HaoxPayException('HaoxPay takes a UTR / transaction id only for INR and PKR deposits.');
        }

        $response = $this->client->submitTransactionId($order->currency, $order->out_trade_no, $utr);

        return ['ok' => $response['code'] === '200', 'message' => (string) ($response['msg'] ?? '')];
    }

    public function accepted(OkpayOrder $order): bool
    {
        return $order->api_code === 200;
    }

    /** @throws HaoxPayException when HaoxPay is not configured (nothing is saved or sent) */
    private function submit(string $type, array $input, array $params, ?int $userId): OkpayOrder
    {
        $this->client->ensureConfigured();

        $params = array_filter($params, fn ($value) => $value !== null && $value !== '');
        $currency = $input['currency'];

        $order = OkpayOrder::create([
            'user_id' => $userId,
            'account_id' => $this->settings->accountId(),
            'gateway' => $this->name(),
            'type' => $type,
            'out_trade_no' => $params['referenceId'],
            'currency' => $currency,
            'pay_type' => $input['pay_type'],
            'money' => $this->fromMinor($currency, $params['amount']),
            'account' => $input['account'] ?? null,
            'user_name' => $input['userName'] ?? null,
            'attach' => $input['attach'] ?? null,
            'status' => OkpayOrder::STATUS_PENDING,
            'request_payload' => $params,
        ]);

        try {
            $response = $type === OkpayOrder::TYPE_PAYIN
                ? $this->client->createPayin($currency, $params)
                : $this->client->createPayout($currency, $params);
        } catch (HaoxPayException $e) {
            // We don't know whether HaoxPay created the order: keep it pending.
            Log::warning('[haoxpay] create order: result unknown', ['referenceId' => $order->out_trade_no, 'error' => $e->getMessage()]);
            $order->update(['api_msg' => Str::limit('Status unknown: '.$e->getMessage(), 250, '')]);

            return $order;
        }

        $code = $response['code'];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        $order->fill([
            'api_code' => is_numeric($code) ? (int) $code : null,
            'api_msg' => Str::limit((string) ($response['msg'] ?? ''), 250, ''),
            'response_payload' => $response,
            'transaction_id' => $data['orderId'] ?? null,
            'pay_url' => $type === OkpayOrder::TYPE_PAYIN ? ($data['payData'] ?? null) : null,
        ]);

        $rejected = in_array($code, self::FAILURE_CODES, true);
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

    /** Apply HaoxPay order data (from a callback or a status query) to a locked order. */
    private function apply(OkpayOrder $order, array $data): void
    {
        $previous = $order->status;

        if (empty($order->transaction_id) && ! empty($data['payOrderId'])) {
            $order->transaction_id = trim((string) $data['payOrderId']);
        }

        $new = OkpayOrder::statusFromRemote($data['stat'] ?? null);

        $amount = $data['amount'] ?? null;
        if (is_numeric($amount)) {
            $paid = $this->fromMinor($order->currency, $amount);

            if (abs((float) $paid - (float) $order->money) > 0.001) {
                Log::warning('[haoxpay] amount differs from order', [
                    'referenceId' => $order->out_trade_no, 'order_money' => $order->money, 'haoxpay_amount' => $paid,
                ]);
            }
            if ($new === OkpayOrder::STATUS_SUCCESS) {
                $order->pay_money = $paid; // what was actually paid: credit this
            }
        }

        // "success" is final, so money is never credited twice.
        $changed = $new !== null && $new !== $previous && $previous !== OkpayOrder::STATUS_SUCCESS;

        if ($new !== null && $new !== $previous && ! $changed) {
            Log::warning('[haoxpay] ignored status change after success', [
                'referenceId' => $order->out_trade_no, 'new_status' => $new,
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

    private function unit(string $currency): int
    {
        return (int) (config('haoxpay.minor_units')[strtoupper($currency)] ?? 100);
    }

    /** 500.5 PKR => 50050 */
    private function toMinor(string $currency, mixed $money): int
    {
        return (int) round((float) $money * $this->unit($currency));
    }

    /** 50050 PKR => "500.50" */
    private function fromMinor(string $currency, mixed $amount): string
    {
        return number_format((float) $amount / $this->unit($currency), 2, '.', '');
    }
}
