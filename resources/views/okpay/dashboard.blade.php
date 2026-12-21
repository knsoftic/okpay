@extends('okpay.layout')

@section('title', 'Dashboard')

@section('content')
    <header>
        <h1>
            Payments dashboard
            @if ($mock)
                <span class="tag mock">OKPAY mock · local test</span>
            @endif
        </h1>
        <form class="balance" method="get">
            <span class="muted">Balance</span>
            <select name="gateway" aria-label="Gateway" style="width:auto"
                    onchange="this.form.currency.disabled = true; this.form.submit()">
                @foreach ($gatewayLabels as $name => $label)
                    <option value="{{ $name }}" @selected($name === $gateway)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="currency" aria-label="Currency" onchange="this.form.submit()" style="width:auto">
                @foreach ($currencies as $cur)
                    <option value="{{ $cur }}" @selected($cur === $currency)>{{ $cur }}</option>
                @endforeach
            </select>
            @if ($balanceError)
                <span class="muted">{{ \Illuminate\Support\Str::limit($balanceError, 80) }}</span>
            @else
                <strong>{{ number_format((float) $balance, 2) }}</strong>
            @endif
        </form>
    </header>

    <div class="grid">
        @foreach (['payin' => 'PayIn (deposit)', 'payout' => 'PayOut (withdrawal)'] as $type => $title)
            <div class="card">
                <h2>{{ $title }}</h2>
                <form method="post" action="{{ route('okpay.web.'.$type) }}" data-type="{{ $type }}">
                    @csrf
                    <input type="hidden" name="form" value="{{ $type }}">
                    <div class="field">
                        <label>Gateway</label>
                        <select name="gateway" data-role="gateway">
                            @foreach ($gatewayLabels as $name => $label)
                                <option value="{{ $name }}" @selected($name === $gateway)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="field">
                            <label>Currency</label>
                            <select name="currency" data-role="currency"></select>
                        </div>
                        <div class="field">
                            <label>Pay type</label>
                            <select name="pay_type" data-role="pay_type"></select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Amount</label>
                        <input name="money" inputmode="decimal" required
                               value="{{ old('form') === $type ? old('money') : ($type === 'payin' ? 500 : 200) }}">
                    </div>
                    <div data-role="extra"></div>
                    <button class="full" type="submit">{{ $type === 'payin' ? 'Create deposit' : 'Send payout' }}</button>
                </form>
            </div>
        @endforeach
    </div>

    <div class="card">
        <h2>Orders</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Gateway</th><th>Type</th><th>Order no.</th><th>Channel</th><th class="num">Amount</th><th class="num">Paid</th>
                    <th class="num">Net</th><th>Status</th><th>Gateway message</th><th>Created</th><th>Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td>{{ $gatewayLabels[$order->gateway] ?? $order->gateway }}</td>
                        <td class="type">{{ $order->type }}</td>
                        <td>{{ $order->out_trade_no }}</td>
                        <td>{{ $order->currency }} · {{ $order->pay_type }}</td>
                        <td class="num">{{ number_format((float) $order->money, 2) }}</td>
                        <td class="num">{{ $order->pay_money !== null ? number_format((float) $order->pay_money, 2) : '—' }}</td>
                        <td class="num">{{ $order->real_money !== null ? number_format((float) $order->real_money, 2) : '—' }}</td>
                        <td><span class="status {{ $order->status }}">{{ $order->status }}</span></td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit($order->api_msg, 40) }}</td>
                        <td class="muted">{{ $order->created_at->format('d M H:i:s') }}</td>
                        <td>
                            <div class="actions">
                                @if ($order->isPending() && $order->isPayin() && $order->pay_url)
                                    <a class="btn btn-sm btn-ghost" href="{{ $order->pay_url }}">Open cashier</a>
                                @endif
                                @if ($mock && $order->gateway === 'okpay' && $order->isPending() && ! $order->isPayin() && $order->transaction_id)
                                    <form method="post" action="{{ route('okpay.mock.payout.settle', [$order->transaction_id, 'success']) }}">
                                        @csrf<button class="btn-sm btn-green">Mock: paid</button>
                                    </form>
                                    <form method="post" action="{{ route('okpay.mock.payout.settle', [$order->transaction_id, 'failed']) }}">
                                        @csrf<button class="btn-sm btn-red">Mock: fail</button>
                                    </form>
                                @endif
                                <form method="post" action="{{ route('okpay.web.refresh', $order->out_trade_no) }}">
                                    @csrf<button class="btn-sm btn-ghost">Check status</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty">No orders yet. Create a deposit or a payout above.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // gateway => payin|payout => currency => pay type => required fields
    const channels = @json($channels);
    const old = @json(old());

    // Friendlier labels for the generic field names, per gateway, order type and currency.
    const baseLabels = {
        account: 'Account / wallet number', userName: 'Beneficiary name', bankCode: 'Bank code',
        phone: 'Phone', email: 'Email', realname: 'Username',
        reserve1: 'reserve1', reserve2: 'reserve2', reserve3: 'reserve3',
    };
    const labels = {
        okpay: {
            payin: {
                TRY: { reserve1: 'Bank code', reserve2: 'First name', reserve3: 'Last name' },
                KRW: { reserve1: 'First name', reserve2: 'Last name' },
            },
            payout: {
                INR: { reserve1: 'IFSC code' },
                PHP: { reserve1: 'Bank code' },
                TRY: { account: 'IBAN', reserve1: 'First name', reserve2: 'Last name' },
                KRW: { reserve1: 'First name', reserve2: 'Last name' },
            },
        },
        haoxpay: {
            payin: {},
            payout: {
                INR: { account: 'UPI ID (UPI) or bank account (IMPS)', bankCode: 'IFSC code', userName: 'Beneficiary name (English letters)' },
                BDT: { account: 'Wallet phone number' },
                PKR: { account: 'Wallet phone / bank account', bankCode: 'Bank code (e.g. MEEZAN_BANK)' },
                PHP: { account: 'Wallet phone (09…) / bank account', bankCode: 'Bank code (e.g. BNORP, GRABPAY)' },
                IDR: { account: 'Bank account / wallet phone', bankCode: 'Bank or wallet code (e.g. BCA, OVO)' },
                VND: { account: 'Bank account', bankCode: 'Bank code (e.g. VIETCOMBANK)' },
            },
        },
    };

    document.querySelectorAll('form[data-type]').forEach((form) => {
        const type = form.dataset.type;
        const gateway = form.querySelector('[data-role=gateway]');
        const currency = form.querySelector('[data-role=currency]');
        const payType = form.querySelector('[data-role=pay_type]');
        const extra = form.querySelector('[data-role=extra]');
        const mine = old.form === type ? old : {};

        const fill = (select, values, selected) => {
            select.innerHTML = '';
            values.forEach((v) => select.add(new Option(v, v, false, v === selected)));
        };
        const list = () => channels[gateway.value][type];

        const renderFields = () => {
            const fields = (list()[currency.value] || {})[payType.value] || [];
            const named = ((labels[gateway.value] || {})[type] || {})[currency.value] || {};
            extra.innerHTML = '';
            fields.forEach((name) => {
                const wrap = document.createElement('div');
                wrap.className = 'field';
                const label = document.createElement('label');
                label.textContent = named[name] || baseLabels[name] || name;
                const input = document.createElement('input');
                input.name = name;
                input.required = true;
                input.value = mine[name] || '';
                if (name === 'email') input.type = 'email';
                wrap.append(label, input);
                extra.append(wrap);
            });
        };

        const renderPayTypes = () => {
            fill(payType, Object.keys(list()[currency.value] || {}), mine.pay_type);
            renderFields();
        };

        const renderCurrencies = () => {
            const currencies = Object.keys(list());
            const wanted = mine.currency || 'PKR';
            fill(currency, currencies, currencies.includes(wanted) ? wanted : currencies[0]);
            renderPayTypes();
        };

        if (mine.gateway && channels[mine.gateway]) gateway.value = mine.gateway;
        renderCurrencies();
        gateway.addEventListener('change', renderCurrencies);
        currency.addEventListener('change', renderPayTypes);
        payType.addEventListener('change', renderFields);
    });
</script>
@endpush
