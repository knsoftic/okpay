<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin dashboard: balance per gateway, latest orders, and forms to create
 * a deposit or payout through OKPAY or HaoxPay. Behind the admin login.
 */
class DashboardController extends Controller
{
    public function __construct(private Gateways $gateways)
    {
    }

    public function index(Request $request): View
    {
        $names = $this->gateways->names();
        $gatewayName = in_array($request->query('gateway'), $names, true) ? $request->query('gateway') : Gateways::OKPAY;
        $gateway = $this->gateways->get($gatewayName);

        $channels = collect($names)->mapWithKeys(fn ($name) => [$name => $this->gateways->get($name)->channels()])->all();
        $currencies = array_keys($channels[$gatewayName]['payin'] + $channels[$gatewayName]['payout']);

        $currency = strtoupper((string) $request->query('currency'));
        if (! in_array($currency, $currencies, true)) {
            $currency = in_array('PKR', $currencies, true) ? 'PKR' : $currencies[0];
        }

        $balance = null;
        $balanceError = null;

        try {
            $balance = $gateway->balance($currency);
        } catch (PaymentException $e) {
            $balanceError = $e->getMessage();
        }

        return view('okpay.dashboard', [
            'orders' => OkpayOrder::latest('id')->limit(50)->get(),
            'gatewayLabels' => $this->gateways->labels(),
            'gateway' => $gatewayName,
            'channels' => $channels,
            'currencies' => $currencies,
            'currency' => $currency,
            'balance' => $balance,
            'balanceError' => $balanceError,
            'mock' => str_contains((string) app(PaymentSettings::class)->get('base_url'), '/okpay-mock'),
        ]);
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
}
