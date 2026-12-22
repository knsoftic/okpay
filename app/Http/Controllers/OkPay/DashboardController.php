<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin dashboard: a live balance card per gateway, order counts, the latest
 * orders, and forms to create a deposit or payout through OKPAY or HaoxPay.
 * Behind the admin login.
 */
class DashboardController extends Controller
{
    /**
     * A balance answer is reused for this long, so several open tabs don't
     * ask the gateway more often than this. The page polls every 15 seconds.
     */
    private const BALANCE_CACHE_SECONDS = 10;

    public function __construct(private Gateways $gateways)
    {
    }

    public function index(): View
    {
        $gateways = collect($this->gateways->names())->mapWithKeys(function (string $name) {
            $gateway = $this->gateways->get($name);
            $currencies = $this->currencies($gateway);

            return [$name => [
                'label' => $gateway->label(),
                'currencies' => $currencies,
                'currency' => in_array('PKR', $currencies, true) ? 'PKR' : $currencies[0],
                'channels' => $gateway->channels(),
                // Payout bank codes (currency => code => name) for the bank dropdown;
                // each gateway's config file is named after it (config/haoxpay.php).
                'bankCodes' => config("{$name}.bank_codes", []),
            ]];
        });

        $since = now()->subDay();

        return view('okpay.dashboard', [
            'gateways' => $gateways,
            'stats' => [
                ['label' => 'Pending orders', 'tone' => 'amber',
                    'counts' => $this->countByGateway(OkpayOrder::where('status', OkpayOrder::STATUS_PENDING))],
                ['label' => 'Deposits paid · 24h', 'tone' => 'green',
                    'counts' => $this->countByGateway($this->settledSince(OkpayOrder::TYPE_PAYIN, OkpayOrder::STATUS_SUCCESS, $since))],
                ['label' => 'Payouts sent · 24h', 'tone' => 'indigo',
                    'counts' => $this->countByGateway($this->settledSince(OkpayOrder::TYPE_PAYOUT, OkpayOrder::STATUS_SUCCESS, $since))],
                ['label' => 'Failed · 24h', 'tone' => 'red',
                    'counts' => $this->countByGateway($this->settledSince(null, OkpayOrder::STATUS_FAILED, $since))],
            ],
            'orders' => OkpayOrder::latest('id')->limit(50)->get(),
            'mock' => str_contains((string) app(PaymentSettings::class)->get('base_url'), '/okpay-mock'),
        ]);
    }

    /** GET /okpay/balance?gateway=haoxpay&currency=PKR — polled by the dashboard's live balance cards. */
    public function balance(Request $request): JsonResponse
    {
        $name = $request->validate(['gateway' => ['required', Rule::in($this->gateways->names())]])['gateway'];
        $gateway = $this->gateways->get($name);
        $currency = $request->validate([
            'currency' => ['required', Rule::in($this->currencies($gateway))],
        ])['currency'];

        $key = "dashboard-balance:{$name}:{$currency}";
        if ($request->boolean('fresh')) {
            Cache::forget($key);
        }

        $result = Cache::remember($key, self::BALANCE_CACHE_SECONDS, function () use ($gateway, $currency) {
            try {
                $balance = $gateway->balance($currency);
                $message = null;
            } catch (PaymentException $e) {
                $balance = null;
                $message = $e->getMessage();
            }

            return ['ok' => $balance !== null, 'balance' => $balance, 'message' => $message, 'checked_at' => now()->toIso8601String()];
        });

        return response()->json(['gateway' => $name, 'currency' => $currency] + $result);
    }

    public function payin(PayinRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $gateway = $this->gateways->get($data['gateway']);

        try {
            $order = $gateway->createPayin($data + ['returnUrl' => route('okpay.web.index')]);
        } catch (PaymentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($gateway->accepted($order) && $order->pay_url) {
            return redirect()->away($order->pay_url);
        }

        return back()->withInput()->with('error', "{$gateway->label()} PayIn {$order->out_trade_no}: ".($order->api_msg ?: 'no answer'));
    }

    public function payout(PayoutRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $gateway = $this->gateways->get($data['gateway']);

        try {
            $order = $gateway->createPayout($data);
        } catch (PaymentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $gateway->accepted($order)
            ? back()->with('success', "{$gateway->label()} PayOut {$order->out_trade_no} submitted. Waiting for the callback.")
            : back()->withInput()->with('error', "{$gateway->label()} PayOut {$order->out_trade_no}: ".($order->api_msg ?: 'no answer'));
    }

    public function refresh(string $outTradeNo): RedirectResponse
    {
        $order = OkpayOrder::where('out_trade_no', $outTradeNo)->firstOrFail();
        $gateway = $this->gateways->for($order);

        try {
            $gateway->refresh($order);
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Order {$order->out_trade_no} checked with {$gateway->label()}: {$order->status}.");
    }

    /** @return list<string> currency codes the gateway handles (payin or payout) */
    private function currencies(PaymentGateway $gateway): array
    {
        $channels = $gateway->channels();

        return array_keys($channels['payin'] + $channels['payout']);
    }

    private function settledSince(?string $type, string $status, $since): Builder
    {
        return OkpayOrder::query()
            ->when($type, fn (Builder $query) => $query->where('type', $type))
            ->where('status', $status)
            ->where('completed_at', '>=', $since);
    }

    /** @return array<string, int> gateway => count, for every gateway */
    private function countByGateway(Builder $query): array
    {
        $counts = $query->selectRaw('gateway, count(*) as total')->groupBy('gateway')->pluck('total', 'gateway');

        return collect($this->gateways->names())->mapWithKeys(fn ($name) => [$name => (int) ($counts[$name] ?? 0)])->all();
    }
}
