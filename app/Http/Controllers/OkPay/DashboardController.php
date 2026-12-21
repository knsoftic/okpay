<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\OkPay\OkPayException;
use App\Services\OkPay\OkPayService;
use App\Services\OkPay\OkPaySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin dashboard for the OKPAY integration: balance, latest orders, and
 * forms to create a deposit or payout. Behind the admin login (routes/web.php).
 */
class DashboardController extends Controller
{
    public function __construct(private OkPayService $okpay)
    {
    }

    public function index(Request $request): View
    {
        $currency = strtoupper((string) $request->query('currency', 'PKR'));
        $balance = null;
        $balanceError = null;

        try {
            $response = $this->okpay->client()->balance($currency);
            if ((string) $response['code'] === '0') {
                $row = collect($response['data']['Balance'] ?? [])->firstWhere('code', $currency);
                $balance = $row['balance'] ?? null;
            } else {
                $balanceError = $response['msg'] ?? 'Balance query failed';
            }
        } catch (OkPayException $e) {
            $balanceError = $e->getMessage();
        }

        return view('okpay.dashboard', [
            'orders' => OkpayOrder::latest('id')->limit(50)->get(),
            'channels' => config('okpay.channels'),
            'currency' => $currency,
            'balance' => $balance,
            'balanceError' => $balanceError,
            'mock' => str_contains((string) app(OkPaySettings::class)->get('base_url'), '/okpay-mock'),
        ]);
    }

    public function payin(PayinRequest $request): RedirectResponse
    {
        try {
            $order = $this->okpay->createPayin($request->validated() + ['returnUrl' => route('okpay.web.index')]);
        } catch (OkPayException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($order->api_code === 0 && $order->pay_url) {
            return redirect()->away($order->pay_url);
        }

        return back()->withInput()->with('error', "PayIn {$order->out_trade_no}: ".($order->api_msg ?: 'no answer'));
    }

    public function payout(PayoutRequest $request): RedirectResponse
    {
        try {
            $order = $this->okpay->createPayout($request->validated());
        } catch (OkPayException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $order->api_code === 0
            ? back()->with('success', "PayOut {$order->out_trade_no} submitted. Waiting for OKPAY's callback.")
            : back()->withInput()->with('error', "PayOut {$order->out_trade_no}: ".($order->api_msg ?: 'no answer'));
    }

    public function refresh(string $outTradeNo): RedirectResponse
    {
        $order = OkpayOrder::where('out_trade_no', $outTradeNo)->firstOrFail();

        try {
            $this->okpay->refresh($order);
        } catch (OkPayException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Order {$order->out_trade_no} checked with OKPAY: {$order->status}.");
    }
}
