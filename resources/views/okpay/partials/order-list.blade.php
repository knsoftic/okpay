{{-- Needs $orders, $workspace --}}
<ul class="order-list">
    @foreach ($orders as $order)
        <li class="order-row">
            <span class="way {{ $order->type }}"><x-icon :name="$order->isPayin() ? 'in' : 'out'"/></span>
            <span class="order-main">
                <a class="order-no" href="{{ $workspace->url('order', ['outTradeNo' => $order->out_trade_no]) }}">{{ $order->out_trade_no }}</a>
                <span class="order-sub">
                    {{ $order->isPayin() ? 'Pay in' : 'Pay out' }}
                    · <span class="gw-{{ $order->gateway }} gw-name">{{ $order->gateway === 'haoxpay' ? 'HaoxPay' : 'OKPAY' }}</span>
                    · {{ \App\Support\PayMethod::label($order->pay_type) }}
                </span>
            </span>
            <span class="order-time"><time datetime="{{ $order->created_at->toIso8601String() }}" data-local>{{ $order->created_at->format('d M, H:i') }} UTC</time></span>
            <span @class(['order-money', 'not-moved' => $order->status === 'failed'])>{{ $order->isPayin() ? '+' : '−' }} {{ number_format((float) ($order->pay_money ?? $order->money), 2) }} <small>{{ $order->currency }}</small></span>
            <span class="status {{ $order->status }}">{{ ucfirst($order->status) }}</span>
        </li>
    @endforeach
</ul>
