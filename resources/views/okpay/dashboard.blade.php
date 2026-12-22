@extends('okpay.layout')

@section('title', 'Dashboard')

@push('styles')
<style>
    .page-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; margin-bottom: 20px; }
    .page-head p { margin: 4px 0 0; color: var(--muted); }
    .gw-okpay { --gw: #4338ca; --gw-soft: #eef2ff; }
    .gw-haoxpay { --gw: #0f766e; --gw-soft: #e6f6f4; }

    /* Live balance cards */
    .balances { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; margin-bottom: 16px; }
    .bal { position: relative; overflow: hidden; display: flex; flex-direction: column; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 18px 20px 16px; }
    .bal::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 4px; background: var(--gw); }
    .bal-top { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
    .mark { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-weight: 800; color: var(--gw); background: var(--gw-soft); flex: none; }
    .bal-name { font-weight: 700; font-size: 15px; }
    .bal-sub { font-size: 12px; color: var(--muted); }
    .bal-top select { width: auto; margin-left: auto; padding: 6px 8px; font-weight: 600; }
    .bal-amount { display: flex; align-items: baseline; gap: 8px; min-height: 44px; margin-bottom: 14px; }
    .bal-amount strong { font-size: 34px; line-height: 1.1; font-weight: 750; font-variant-numeric: tabular-nums; letter-spacing: -.01em; transition: color .4s; }
    .bal-amount .cur { font-weight: 700; color: var(--muted); }
    .bal.loading .bal-amount strong { color: #c3c7cf; }
    .bal.up .bal-amount strong { color: var(--green); }
    .bal.down .bal-amount strong { color: var(--red); }
    .delta { font-size: 12px; font-weight: 700; padding: 2px 7px; border-radius: 999px; opacity: 0; transition: opacity .3s; }
    .delta.show { opacity: 1; }
    .delta.up { color: var(--green); background: var(--green-bg); }
    .delta.down { color: var(--red); background: var(--red-bg); }
    .bal-error { display: none; margin: -6px 0 14px; font-size: 13px; color: var(--red); }
    .bal.error .bal-error { display: block; }
    .bal-error a { color: inherit; font-weight: 600; }
    .bal-foot { display: flex; align-items: center; gap: 8px; margin-top: auto; padding-top: 12px; border-top: 1px solid var(--line); font-size: 12px; color: var(--muted); }
    .bal-foot .btn-sm { margin-left: auto; }
    .live { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; font-size: 11px; letter-spacing: .05em; text-transform: uppercase; }
    .dot { width: 8px; height: 8px; border-radius: 50%; background: #c3c7cf; position: relative; }
    .bal.ok .live { color: var(--green); }
    .bal.ok .dot { background: #22c55e; }
    .bal.ok .dot::after { content: ""; position: absolute; inset: -4px; border-radius: 50%; border: 2px solid #22c55e; animation: ping 1.8s ease-out infinite; }
    .bal.error .live { color: var(--red); }
    .bal.error .dot { background: var(--red); }
    @keyframes ping { from { transform: scale(.6); opacity: .9; } to { transform: scale(1.6); opacity: 0; } }
    @keyframes spin { to { transform: rotate(360deg); } }
    .spinning { display: inline-block; animation: spin .8s linear infinite; }
    @media (prefers-reduced-motion: reduce) { .bal.ok .dot::after, .spinning { animation: none; } }

    /* Order counters */
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .stat { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; }
    .stat .n { font-size: 24px; font-weight: 750; font-variant-numeric: tabular-nums; margin: 2px 0 6px; }
    .stat .lbl { font-size: 12px; font-weight: 600; color: var(--muted); display: flex; align-items: center; gap: 6px; }
    .stat .lbl::before { content: ""; width: 8px; height: 8px; border-radius: 3px; background: var(--tone); }
    .stat.amber { --tone: #f59e0b; } .stat.green { --tone: #22c55e; } .stat.indigo { --tone: #6366f1; } .stat.red { --tone: #ef4444; }
    .split { display: flex; gap: 10px; flex-wrap: wrap; font-size: 12px; color: var(--muted); }
    .split b { color: var(--text); font-variant-numeric: tabular-nums; }

    /* Gateway toggle in the forms */
    .seg { display: flex; gap: 4px; padding: 4px; background: #f1f2f5; border-radius: 10px; margin-bottom: 14px; }
    .seg label { flex: 1; margin: 0; position: relative; }
    .seg input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .seg span { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px; border-radius: 7px; font-size: 13px; font-weight: 700; color: var(--muted); cursor: pointer; transition: background .15s, color .15s; }
    .seg input:checked + span { background: #fff; color: var(--gw); box-shadow: 0 1px 3px rgba(16, 24, 40, .12); }
    .seg input:focus-visible + span { outline: 2px solid var(--gw); }
    .card[data-type] { border-top: 4px solid var(--gw); }
    .card[data-type] button.full { background: var(--gw); }
    .card h2 { display: flex; align-items: center; gap: 8px; }
    .card h2 small { font-weight: 500; color: var(--muted); font-size: 12px; }

    /* Orders */
    .orders-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
    .orders-head h2 { margin: 0; }
    .tabs { display: flex; gap: 4px; }
    .tabs button { background: transparent; color: var(--muted); padding: 6px 10px; font-size: 13px; border-radius: 8px; }
    .tabs button[aria-pressed="true"] { background: #eef2ff; color: var(--accent); }
    .tabs .count { font-variant-numeric: tabular-nums; opacity: .7; margin-left: 2px; }
    .gw-badge { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: var(--gw); }
    .gw-badge::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: var(--gw); }
    td.mono { font-family: ui-monospace, Consolas, monospace; font-size: 12.5px; }
    tbody tr:hover { background: #fafbfc; }
    .type.payin { color: var(--green); } .type.payout { color: var(--accent); }
</style>
@endpush

@section('content')
    <div class="page-head">
        <div>
            <h1>
                Dashboard
                @if ($mock)
                    <span class="tag mock">OKPAY mock · local test</span>
                @endif
            </h1>
            <p>Balances update by themselves every 15 seconds while this page is open.</p>
        </div>
    </div>

    <div class="balances">
        @foreach ($gateways as $name => $gw)
            <section class="bal gw-{{ $name }} loading" data-balance data-gateway="{{ $name }}" aria-label="{{ $gw['label'] }} balance">
                <div class="bal-top">
                    <div class="mark" aria-hidden="true">{{ mb_substr($gw['label'], 0, 1) }}</div>
                    <div>
                        <div class="bal-name">{{ $gw['label'] }}</div>
                        <div class="bal-sub">Merchant balance</div>
                    </div>
                    <select data-role="currency" aria-label="{{ $gw['label'] }} balance currency">
                        @foreach ($gw['currencies'] as $cur)
                            <option value="{{ $cur }}" @selected($cur === $gw['currency'])>{{ $cur }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="bal-amount" aria-live="polite">
                    <strong data-role="amount">—</strong>
                    <span class="cur" data-role="cur">{{ $gw['currency'] }}</span>
                    <span class="delta" data-role="delta"></span>
                </div>
                <div class="bal-error" data-role="error"></div>
                <div class="bal-foot">
                    <span class="live"><span class="dot"></span><span data-role="state">Connecting</span></span>
                    <span data-role="updated"></span>
                    <button type="button" class="btn-sm btn-ghost" data-role="refresh" title="Ask {{ $gw['label'] }} now">↻ Refresh</button>
                </div>
            </section>
        @endforeach
    </div>

    <div class="stats">
        @foreach ($stats as $stat)
            <div class="stat {{ $stat['tone'] }}">
                <div class="lbl">{{ $stat['label'] }}</div>
                <div class="n">{{ array_sum($stat['counts']) }}</div>
                <div class="split">
                    @foreach ($stat['counts'] as $name => $count)
                        <span>{{ $gateways[$name]['label'] }} <b>{{ $count }}</b></span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid">
        @foreach (['payin' => ['PayIn', 'deposit', 'Create deposit'], 'payout' => ['PayOut', 'withdrawal', 'Send payout']] as $type => [$title, $sub, $submit])
            @php($chosen = old('form') === $type && isset($gateways[old('gateway')]) ? old('gateway') : $gateways->keys()->first())
            <div class="card gw-{{ $chosen }}" data-type="{{ $type }}">
                <h2>{{ $title }} <small>{{ $sub }}</small></h2>
                <form method="post" action="{{ route('okpay.web.'.$type) }}" data-type="{{ $type }}">
                    @csrf
                    <input type="hidden" name="form" value="{{ $type }}">
                    <div class="seg" role="radiogroup" aria-label="Gateway">
                        @foreach ($gateways as $name => $gw)
                            <label class="gw-{{ $name }}">
                                <input type="radio" name="gateway" value="{{ $name }}" @checked($name === $chosen)>
                                <span>{{ $gw['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="row">
                        <div class="field">
                            <label for="{{ $type }}-currency">Currency</label>
                            <select id="{{ $type }}-currency" name="currency" data-role="currency"></select>
                        </div>
                        <div class="field">
                            <label for="{{ $type }}-pay-type">Pay type</label>
                            <select id="{{ $type }}-pay-type" name="pay_type" data-role="pay_type"></select>
                        </div>
                    </div>
                    <div class="field">
                        <label for="{{ $type }}-money">Amount</label>
                        <input id="{{ $type }}-money" name="money" inputmode="decimal" required
                               value="{{ old('form') === $type ? old('money') : ($type === 'payin' ? 500 : 200) }}">
                    </div>
                    <div data-role="extra"></div>
                    <button class="full" type="submit">{{ $submit }}</button>
                </form>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="orders-head">
            <h2>Latest orders</h2>
            <div class="tabs" role="group" aria-label="Show orders of">
                <button type="button" data-filter="all" data-label="" aria-pressed="true">All <span class="count">{{ $orders->count() }}</span></button>
                @foreach ($gateways as $name => $gw)
                    <button type="button" data-filter="{{ $name }}" data-label="{{ $gw['label'] }}" aria-pressed="false">
                        {{ $gw['label'] }} <span class="count">{{ $orders->where('gateway', $name)->count() }}</span>
                    </button>
                @endforeach
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Gateway</th><th>Type</th><th>Order no.</th><th>Channel</th><th class="num">Amount</th><th class="num">Paid</th>
                    <th class="num">Net</th><th>Status</th><th>Gateway message</th><th>Created</th><th>Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr data-gateway="{{ $order->gateway }}">
                        <td><span class="gw-badge gw-{{ $order->gateway }}">{{ $gateways[$order->gateway]['label'] ?? $order->gateway }}</span></td>
                        <td class="type {{ $order->type }}">{{ $order->type }}</td>
                        <td class="mono">{{ $order->out_trade_no }}</td>
                        <td>{{ $order->currency }} · {{ $order->pay_type }}</td>
                        <td class="num">{{ number_format((float) $order->money, 2) }}</td>
                        <td class="num">{{ $order->pay_money !== null ? number_format((float) $order->pay_money, 2) : '—' }}</td>
                        <td class="num">{{ $order->real_money !== null ? number_format((float) $order->real_money, 2) : '—' }}</td>
                        <td><span class="status {{ $order->status }}">{{ $order->status }}</span></td>
                        <td class="muted" title="{{ $order->api_msg }}">{{ \Illuminate\Support\Str::limit($order->api_msg, 40) }}</td>
                        <td class="muted">{{ $order->created_at->format('d M H:i:s') }}</td>
                        <td>
                            <div class="actions">
                                @if ($order->isPending() && $order->isPayin() && $order->pay_url)
                                    <a class="btn btn-sm btn-ghost" href="{{ $order->pay_url }}" target="_blank" rel="noopener">Open cashier</a>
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
                @endforeach
                <tr data-role="no-orders" @if ($orders->isNotEmpty()) hidden @endif>
                    <td colspan="11" class="empty" data-role="no-orders-text">No orders yet. Create a deposit or a payout above.</td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    // ---- Live balances -------------------------------------------------
    const BALANCE_URL = @json(route('okpay.web.balance'));
    const LOGIN_URL = @json(route('login'));
    const SETTINGS_URL = @json(route('okpay.web.settings'));
    const POLL_MS = 15000;
    const money = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ago = (date) => {
        const s = Math.max(0, Math.round((Date.now() - date) / 1000));
        return s < 5 ? 'Updated just now' : s < 60 ? `Updated ${s}s ago` : `Updated ${Math.floor(s / 60)}m ago`;
    };

    let timer = null;
    const cards = [...document.querySelectorAll('[data-balance]')].map((el) => {
        const gateway = el.dataset.gateway;
        const role = (r) => el.querySelector(`[data-role=${r}]`);
        const card = {
            el, gateway, select: role('currency'), amount: role('amount'), cur: role('cur'), delta: role('delta'),
            error: role('error'), state: role('state'), updated: role('updated'), button: role('refresh'),
            last: {}, checkedAt: null, busy: false,
        };

        const saved = localStorage.getItem(`balance-currency:${gateway}`);
        if (saved && [...card.select.options].some((o) => o.value === saved)) card.select.value = saved;

        card.select.addEventListener('change', () => {
            localStorage.setItem(`balance-currency:${gateway}`, card.select.value);
            load(card);
        });
        card.button.addEventListener('click', () => load(card, true));
        return card;
    });

    const setState = (card, state, label) => {
        card.el.classList.remove('ok', 'error', 'loading');
        card.el.classList.add(state);
        card.state.textContent = label;
    };

    async function load(card, fresh = false) {
        if (card.busy) return;
        card.busy = true;
        const currency = card.select.value;
        card.cur.textContent = currency;
        card.button.innerHTML = '<span class="spinning">↻</span> Refresh';
        if (card.last[currency] === undefined) {
            card.amount.textContent = '—';
            setState(card, 'loading', 'Loading');
        } else {
            card.amount.textContent = money.format(card.last[currency]);
        }

        try {
            const params = new URLSearchParams({ gateway: card.gateway, currency });
            if (fresh) params.set('fresh', '1');
            const res = await fetch(`${BALANCE_URL}?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

            if (res.status === 401 || res.status === 419) {
                card.error.innerHTML = `Your login has expired. <a href="${LOGIN_URL}">Log in again</a>.`;
                setState(card, 'error', 'Logged out');
                stop();
                return;
            }
            const data = await res.json();
            if (card.select.value !== currency) return; // the currency was changed meanwhile

            if (data.ok) {
                const value = Number(data.balance);
                const before = card.last[currency];
                card.amount.textContent = money.format(value);
                card.error.textContent = '';
                setState(card, 'ok', 'Live');
                if (before !== undefined && Math.abs(value - before) >= 0.005) flash(card, value - before);
                card.last[currency] = value;
            } else {
                card.error.textContent = data.message || 'Could not read the balance.';
                if (/not configured/i.test(data.message || '')) {
                    const link = document.createElement('a');
                    link.href = `${SETTINGS_URL}?gateway=${encodeURIComponent(card.gateway)}`;
                    link.textContent = 'Open Settings';
                    card.error.append(' ', link);
                }
                setState(card, 'error', 'Error');
            }
            card.checkedAt = data.checked_at ? new Date(data.checked_at) : new Date();
        } catch (e) {
            card.error.textContent = 'No connection to the server. Trying again…';
            setState(card, 'error', 'Offline');
        } finally {
            card.busy = false;
            card.button.textContent = '↻ Refresh';
            tickClock();
            // The currency was switched while this answer was on its way: load the new one.
            if (card.select.value !== currency) load(card);
        }
    }

    function flash(card, change) {
        const dir = change > 0 ? 'up' : 'down';
        card.delta.textContent = (change > 0 ? '+' : '−') + money.format(Math.abs(change));
        card.delta.className = `delta show ${dir}`;
        card.el.classList.add(dir);
        setTimeout(() => { card.el.classList.remove(dir); card.delta.classList.remove('show'); }, 6000);
    }

    function tickClock() {
        cards.forEach((card) => { card.updated.textContent = card.checkedAt ? ago(card.checkedAt) : ''; });
    }

    const pollAll = () => cards.forEach((card) => load(card));
    const start = () => { if (!timer) { pollAll(); timer = setInterval(pollAll, POLL_MS); } };
    const stop = () => { clearInterval(timer); timer = null; };

    // Don't ask the gateways while the tab is in the background; catch up when it's back.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
            cards.forEach((card) => { if (card.el.classList.contains('ok')) card.state.textContent = 'Paused'; });
        } else {
            start();
        }
    });
    setInterval(tickClock, 1000);
    start();

    // ---- Order forms -----------------------------------------------------
    // gateway => payin|payout => currency => pay type => required fields
    const channels = @json($gateways->map(fn ($gw) => $gw['channels']));
    // gateway => currency => bank code => bank name (payout bank dropdown)
    const bankCodes = @json($gateways->map(fn ($gw) => (object) $gw['bankCodes']));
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
                PKR: { account: 'Wallet phone / bank account', bankCode: 'Bank' },
                PHP: { account: 'Wallet phone (09…) / bank account', bankCode: 'Bank code (e.g. BNORP, GRABPAY)' },
                IDR: { account: 'Bank account / wallet phone', bankCode: 'Bank or wallet code (e.g. BCA, OVO)' },
                VND: { account: 'Bank account', bankCode: 'Bank code (e.g. VIETCOMBANK)' },
            },
        },
    };

    document.querySelectorAll('form[data-type]').forEach((form) => {
        const type = form.dataset.type;
        const card = form.closest('.card');
        const radios = [...form.querySelectorAll('input[name=gateway]')];
        const currency = form.querySelector('[data-role=currency]');
        const payType = form.querySelector('[data-role=pay_type]');
        const extra = form.querySelector('[data-role=extra]');
        const mine = old.form === type ? old : {};
        const gateway = () => (radios.find((r) => r.checked) || radios[0]).value;

        const fill = (select, values, selected) => {
            select.innerHTML = '';
            values.forEach((v) => select.add(new Option(v, v, false, v === selected)));
        };
        const list = () => channels[gateway()][type];

        const renderFields = () => {
            const fields = (list()[currency.value] || {})[payType.value] || [];
            const named = ((labels[gateway()] || {})[type] || {})[currency.value] || {};
            extra.innerHTML = '';
            fields.forEach((name) => {
                const id = `${type}-${name}`;
                const wrap = document.createElement('div');
                wrap.className = 'field';
                const label = document.createElement('label');
                label.htmlFor = id;
                label.textContent = named[name] || baseLabels[name] || name;
                // A known bank list turns the bank code box into a dropdown.
                const banks = name === 'bankCode' && type === 'payout' ? (bankCodes[gateway()] || {})[currency.value] : null;
                const input = document.createElement(banks ? 'select' : 'input');
                if (banks) {
                    input.add(new Option('Choose bank', ''));
                    Object.entries(banks).forEach(([code, bank]) => input.add(new Option(`${bank} (${code})`, code)));
                }
                input.id = id;
                input.name = name;
                input.required = true;
                input.value = mine[name] || '';
                if (banks && input.selectedIndex < 0) input.value = ''; // old value not in the list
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
            Object.keys(channels).forEach((name) => card.classList.toggle(`gw-${name}`, name === gateway()));
            const currencies = Object.keys(list());
            const wanted = mine.currency || 'PKR';
            fill(currency, currencies, currencies.includes(wanted) ? wanted : currencies[0]);
            renderPayTypes();
        };

        renderCurrencies();
        radios.forEach((r) => r.addEventListener('change', renderCurrencies));
        currency.addEventListener('change', renderPayTypes);
        payType.addEventListener('change', renderFields);
    });

    // ---- Orders filter ---------------------------------------------------
    const tabs = [...document.querySelectorAll('[data-filter]')];
    const rows = [...document.querySelectorAll('tr[data-gateway]')];
    const noOrders = document.querySelector('[data-role=no-orders]');
    const noOrdersText = document.querySelector('[data-role=no-orders-text]');
    const allEmptyText = noOrdersText.textContent;
    tabs.forEach((tab) => tab.addEventListener('click', () => {
        const want = tab.dataset.filter;
        tabs.forEach((t) => t.setAttribute('aria-pressed', String(t === tab)));
        let shown = 0;
        rows.forEach((row) => {
            const show = want === 'all' || row.dataset.gateway === want;
            row.hidden = !show;
            shown += show;
        });
        noOrders.hidden = shown > 0;
        noOrdersText.textContent = want === 'all' ? allEmptyText : `No ${tab.dataset.label} orders among the latest 50.`;
    }));
})();
</script>
@endpush
