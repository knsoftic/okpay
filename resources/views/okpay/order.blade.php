@extends('okpay.layout')

@php
    $payin = $order->isPayin();
    $time = fn ($at) => $at ? '<time datetime="'.e($at->toIso8601String()).'" data-local>'.e($at->format('d M Y, H:i')).' UTC</time>' : null;
    $rows = array_filter([
        'Order number' => $order->out_trade_no,
        $gateway->label().' number' => $order->transaction_id,
        'Method' => \App\Support\PayMethod::label($order->pay_type),
        'Send to' => $order->account,
        'Name' => $order->user_name,
        'Order amount' => $order->pay_money !== null && (float) $order->pay_money !== (float) $order->money
            ? number_format((float) $order->money, 2).' '.$order->currency : null,
        'After fees' => $order->real_money !== null ? number_format((float) $order->real_money, 2).' '.$order->currency : null,
        'Gateway message' => $order->api_msg,
    ], fn ($value) => $value !== null && $value !== '');
@endphp

@section('title', 'Order '.$order->out_trade_no)

@section('content')
    <a class="back" href="{{ $workspace->url('orders') }}"><x-icon name="back"/> Orders</a>

    <div class="two order-page">
        <section class="card">
            <div class="order-hero">
                <span class="way {{ $order->type }}"><x-icon :name="$payin ? 'in' : 'out'"/></span>
                <div>
                    <h1>{{ number_format((float) ($order->pay_money ?? $order->money), 2) }} <small>{{ $order->currency }}</small></h1>
                    <p>{{ $payin ? 'Pay in' : 'Pay out' }} · <span class="gw-{{ $order->gateway }} gw-name">{{ $gateway->label() }}</span></p>
                </div>
                <span class="status {{ $order->status }}">{{ ucfirst($order->status) }}</span>
            </div>

            <dl class="facts">
                @foreach ($rows as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div><dt>Created</dt><dd>{!! $time($order->created_at) !!}</dd></div>
                @if ($order->notified_at)<div><dt>Gateway reported</dt><dd>{!! $time($order->notified_at) !!}</dd></div>@endif
                @if ($order->completed_at)<div><dt>Finished</dt><dd>{!! $time($order->completed_at) !!}</dd></div>@endif
            </dl>

            <form method="post" action="{{ $workspace->url('refresh', ['outTradeNo' => $order->out_trade_no]) }}">
                @csrf
                <button class="btn full" data-busy="Asking {{ $gateway->label() }}…"><x-icon name="refresh"/> Check status with {{ $gateway->label() }}</button>
            </form>

            @if ($workspace->byAdmin() && $order->isDeletable())
                <details class="ask below">
                    <summary class="btn-danger full"><x-icon name="trash"/> Delete this order</summary>
                    <form class="ask-box" method="post" action="{{ $workspace->url('order.delete', ['outTradeNo' => $order->out_trade_no]) }}">
                        @csrf
                        @method('DELETE')
                        <p>It is removed from the history for good. This can't be undone.</p>
                        <button class="btn-danger solid full" data-busy="Deleting…">Delete for good</button>
                    </form>
                </details>
            @endif
        </section>

        <aside>
            @if ($payin && $order->isPending() && $order->pay_url)
                <section class="card">
                    <h2>Payment link</h2>
                    <p>Send this to the customer, or open it to pay here.</p>
                    <input id="pay-link" value="{{ $order->pay_url }}" readonly aria-label="Payment link">
                    <div class="pair">
                        <button type="button" class="btn-line" data-copy="pay-link"><x-icon name="copy"/> <span>Copy link</span></button>
                        <a class="btn" href="{{ $order->pay_url }}" target="_blank" rel="noopener"><x-icon name="open"/> Open</a>
                    </div>
                </section>
            @endif

            @if ($payin && $order->isPending() && in_array($order->currency, $gateway->utrCurrencies(), true))
                <section class="card">
                    <h2>Paid but still pending?</h2>
                    <p>Type the transaction ID from the customer's receipt. {{ $gateway->label() }} then looks for the payment.</p>
                    <form method="post" action="{{ $workspace->url('utr', ['outTradeNo' => $order->out_trade_no]) }}">
                        @csrf
                        <div class="field">
                            <label for="utr">Transaction ID</label>
                            <input id="utr" name="utr" required maxlength="64" autocomplete="off" value="{{ old('utr') }}">
                        </div>
                        <button class="btn-line full">Send transaction ID</button>
                    </form>
                </section>
            @endif

            @if ($order->gateway === 'okpay' && $workspace->mock() && ! $payin && $order->isPending() && $order->transaction_id)
                <section class="card">
                    <h2>Test gateway</h2>
                    <p>Decide how the test gateway settles this payout.</p>
                    <div class="pair">
                        <form method="post" action="{{ route('okpay.mock.payout.settle', [$order->transaction_id, 'success']) }}">@csrf<button class="btn full">Paid</button></form>
                        <form method="post" action="{{ route('okpay.mock.payout.settle', [$order->transaction_id, 'failed']) }}">@csrf<button class="btn-line full">Failed</button></form>
                    </div>
                </section>
            @endif
        </aside>
    </div>
@endsection
