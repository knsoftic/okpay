<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Http\Requests\OkPay\PayinRequest;
use App\Http\Requests\OkPay\PayoutRequest;
use App\Models\OkpayOrder;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentSettings;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Pay in, pay out and orders of a workspace (the main account or one account). */
class PanelOrderController extends Controller
{
    public function payinForm(Request $request): View
    {
        return $this->form($request, OkpayOrder::TYPE_PAYIN);
    }

    public function payoutForm(Request $request): View
    {
        return $this->form($request, OkpayOrder::TYPE_PAYOUT);
    }

    /** Create a deposit, then show its payment link. */
    public function payin(PayinRequest $request): RedirectResponse
    {
        $workspace = Workspace::of($request);
        $data = $request->validated();

        // Where the payer goes afterwards: the return URL from the settings, or this panel.
        $returnKey = PaymentSettings::FIELDS[$data['gateway']]['return_url'];
        if ($workspace->settings()->get($returnKey) === null) {
            $data += ['returnUrl' => $workspace->url('index')];
        }

        return $this->create($request, OkpayOrder::TYPE_PAYIN, $data);
    }

    public function payout(PayoutRequest $request): RedirectResponse
    {
        return $this->create($request, OkpayOrder::TYPE_PAYOUT, $request->validated());
    }

    /** All orders, with filters; an exact order number opens that order. */
    public function index(Request $request): View|RedirectResponse
    {
        $workspace = Workspace::of($request);
        $filters = [
            'q' => trim(Str::limit((string) $request->string('q'), 64, '')),
            'type' => $this->oneOf($request, 'type', [OkpayOrder::TYPE_PAYIN, OkpayOrder::TYPE_PAYOUT]),
            'status' => $this->oneOf($request, 'status', [OkpayOrder::STATUS_PENDING, OkpayOrder::STATUS_SUCCESS, OkpayOrder::STATUS_FAILED]),
            'gateway' => $this->oneOf($request, 'gateway', $workspace->gateways()->keys()->all()),
        ];

        if ($filters['q'] !== '') {
            $exact = $workspace->orders()
                ->where(fn ($query) => $query->where('out_trade_no', $filters['q'])->orWhere('transaction_id', $filters['q']))
                ->limit(2)->pluck('out_trade_no');

            if ($exact->count() === 1) {
                return redirect()->to($workspace->url('order', ['outTradeNo' => $exact->first()]));
            }
        }

        $orders = $workspace->orders()
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['gateway'], fn ($query, $gateway) => $query->where('gateway', $gateway))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($query) => $query->where('out_trade_no', 'like', $like)
                    ->orWhere('transaction_id', 'like', $like)
                    ->orWhere('account', 'like', $like)
                    ->orWhere('user_name', 'like', $like));
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('okpay.orders', [
            'orders' => $orders, 'filters' => $filters, 'gateways' => $workspace->gateways(),
        ]);
    }

    public function show(Request $request, string $outTradeNo): View
    {
        $workspace = Workspace::of($request);
        $order = $this->order($workspace, $outTradeNo);

        return view('okpay.order', [
            'order' => $order,
            'gateway' => $workspace->gateway($order->gateway),
        ]);
    }

    /** Ask the gateway for the order's status. */
    public function refresh(Request $request, string $outTradeNo): RedirectResponse
    {
        $workspace = Workspace::of($request);
        $order = $this->order($workspace, $outTradeNo);
        $gateway = $workspace->gateway($order->gateway);

        try {
            $gateway->refresh($order);
        } catch (PaymentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$gateway->label()} says order {$order->out_trade_no} is: {$order->status}.");
    }

    /** Send the payer's transaction ID (UTR) for a deposit that was paid but is still pending. */
    public function utr(Request $request, string $outTradeNo): RedirectResponse
    {
        $workspace = Workspace::of($request);
        $order = $this->order($workspace, $outTradeNo);
        abort_unless($order->isPayin(), 404);

        $utr = $request->validate(['utr' => ['required', 'string', 'max:64']], [], ['utr' => 'transaction ID'])['utr'];
        $gateway = $workspace->gateway($order->gateway);

        try {
            $result = $gateway->submitUtr($order, $utr);
        } catch (PaymentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $result['ok']
            ? back()->with('success', "Transaction ID sent to {$gateway->label()}. Check the status in a minute.")
            : back()->withInput()->with('error', "{$gateway->label()}: ".($result['message'] ?: 'transaction ID not accepted'));
    }

    private function form(Request $request, string $type): View
    {
        return view('okpay.pay', [
            'type' => $type,
            // Only gateways that have this kind of order.
            'gateways' => Workspace::of($request)->gateways()->filter(fn (array $gateway) => $gateway['channels'][$type] !== []),
            'once' => (string) Str::uuid(),
        ]);
    }

    private function create(Request $request, string $type, array $data): RedirectResponse
    {
        $workspace = Workspace::of($request);
        $gateway = $workspace->gateway($data['gateway']);
        $payin = $type === OkpayOrder::TYPE_PAYIN;

        // Each opened form can be sent once: a double click or "back" must not pay twice.
        $once = $request->validate(['once' => ['required', 'uuid']], ['once.*' => 'Please open the form again.'])['once'];
        $key = "panel-order:{$once}";
        if (! Cache::add($key, true, now()->addDay())) {
            return redirect()->to($workspace->url('orders'))
                ->with('error', 'This form was already sent. Check the latest order below before you try again.');
        }

        try {
            $order = $payin ? $gateway->createPayin($data) : $gateway->createPayout($data);
        } catch (PaymentException $e) {
            Cache::forget($key); // nothing was saved or sent

            return back()->withInput()->with('error', $e->getMessage());
        }

        $page = redirect()->to($workspace->url('order', ['outTradeNo' => $order->out_trade_no]));

        return match (true) {
            $gateway->accepted($order) => $page->with('success', $payin
                ? 'Deposit created. Open the payment link or send it to the payer.'
                : "{$gateway->label()} accepted the payout. The status changes here when it is paid."),
            $order->status === OkpayOrder::STATUS_FAILED => back()->withInput()
                ->with('error', "{$gateway->label()} refused it: ".($order->api_msg ?: 'no reason given')),
            // Unknown: it may have gone through, so don't send the user back to the form.
            default => $page->with('error', "{$gateway->label()} gave no clear answer. The order stays pending: check its status before you try again."),
        };
    }

    private function order(Workspace $workspace, string $outTradeNo): OkpayOrder
    {
        return $workspace->orders()->where('out_trade_no', $outTradeNo)->firstOrFail();
    }

    private function oneOf(Request $request, string $field, array $allowed): ?string
    {
        $value = $request->query($field);

        return in_array($value, $allowed, true) ? $value : null;
    }
}
