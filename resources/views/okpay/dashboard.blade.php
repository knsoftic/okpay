<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OKPAY dashboard</title>
    <style>
        :root {
            --bg: #f4f5f7; --card: #fff; --text: #1d2330; --muted: #6b7280; --line: #e5e7eb;
            --accent: #4338ca; --accent-text: #fff;
            --green: #15803d; --green-bg: #dcfce7; --red: #b91c1c; --red-bg: #fee2e2; --amber: #92400e; --amber-bg: #fef3c7;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); font-size: 14px; }
        .wrap { max-width: 1180px; margin: 0 auto; padding: 24px 16px 48px; }
        header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
        h1 { font-size: 22px; margin: 0; display: flex; align-items: center; gap: 10px; }
        h2 { font-size: 16px; margin: 0 0 16px; }
        .tag { font-size: 11px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; padding: 3px 8px; border-radius: 999px; }
        .tag.mock { color: var(--amber); background: var(--amber-bg); }
        .tag.live { color: var(--green); background: var(--green-bg); }
        .balance { display: flex; align-items: center; gap: 10px; background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 8px 12px; }
        .balance strong { font-size: 18px; font-variant-numeric: tabular-nums; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-bottom: 16px; }
        label { display: block; font-size: 12px; font-weight: 600; color: var(--muted); margin: 0 0 4px; }
        .field { margin-bottom: 12px; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        input, select { width: 100%; padding: 9px 10px; border: 1px solid var(--line); border-radius: 8px; font: inherit; background: #fff; color: var(--text); }
        input:focus, select:focus { outline: 2px solid var(--accent); outline-offset: -1px; }
        button, .btn { display: inline-block; border: 0; border-radius: 8px; padding: 10px 14px; font: inherit; font-weight: 600; cursor: pointer; background: var(--accent); color: var(--accent-text); text-decoration: none; }
        button.full { width: 100%; margin-top: 4px; }
        .btn-sm { padding: 5px 9px; font-size: 12px; border-radius: 6px; }
        .btn-ghost { background: #eef2ff; color: var(--accent); }
        .btn-green { background: var(--green); } .btn-red { background: var(--red); }
        .flash { border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; }
        .flash.success { background: var(--green-bg); color: var(--green); }
        .flash.error { background: var(--red-bg); color: var(--red); }
        .flash ul { margin: 6px 0 0; padding-left: 18px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; white-space: nowrap; }
        th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        th { font-size: 12px; color: var(--muted); font-weight: 600; }
        td.num { text-align: right; font-variant-numeric: tabular-nums; }
        .status { font-size: 12px; font-weight: 600; padding: 3px 8px; border-radius: 999px; }
        .status.pending { color: var(--amber); background: var(--amber-bg); }
        .status.success { color: var(--green); background: var(--green-bg); }
        .status.failed { color: var(--red); background: var(--red-bg); }
        .actions { display: flex; gap: 6px; }
        .actions form { margin: 0; }
        .muted { color: var(--muted); }
        .type { font-weight: 600; text-transform: uppercase; font-size: 12px; }
        .empty { text-align: center; color: var(--muted); padding: 28px; }
    </style>
</head>
<body>
<div class="wrap">
    <header>
        <h1>
            OKPAY dashboard
            @if ($mock)
                <span class="tag mock">Mock gateway · local test</span>
            @else
                <span class="tag live">Real OKPAY</span>
            @endif
        </h1>
        <form class="balance" method="get">
            <span class="muted">Balance</span>
            <select name="currency" onchange="this.form.submit()" style="width:auto">
                @foreach (array_keys($channels['payin']) as $cur)
                    <option value="{{ $cur }}" @selected($cur === $currency)>{{ $cur }}</option>
                @endforeach
            </select>
            @if ($balanceError)
                <span class="muted">{{ $balanceError }}</span>
            @else
                <strong>{{ number_format((float) $balance, 2) }}</strong>
            @endif
        </form>
    </header>

    @if (session('success'))
        <div class="flash success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="flash error">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash error">
            Please fix these:
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid">
        @foreach (['payin' => 'PayIn (deposit)', 'payout' => 'PayOut (withdrawal)'] as $type => $title)
            <div class="card">
                <h2>{{ $title }}</h2>
                <form method="post" action="{{ route('okpay.web.'.$type) }}" data-type="{{ $type }}">
                    @csrf
                    <input type="hidden" name="form" value="{{ $type }}">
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
                    <th>Type</th><th>Order no.</th><th>Channel</th><th class="num">Amount</th><th class="num">Paid</th>
                    <th class="num">Net</th><th>Status</th><th>OKPAY message</th><th>Created</th><th>Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr>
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
                                @if ($mock && $order->isPending() && ! $order->isPayin() && $order->transaction_id)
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
                    <tr><td colspan="10" class="empty">No orders yet. Create a deposit or a payout above.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    const channels = @json($channels);
    const old = @json(old());

    // Friendlier labels for OKPAY's generic field names, per order type and currency.
    const baseLabels = {
        account: 'Account / wallet number', userName: 'Beneficiary name', bankCode: 'Bank code',
        phone: 'Phone', email: 'Email', realname: 'Username',
        reserve1: 'reserve1', reserve2: 'reserve2', reserve3: 'reserve3',
    };
    const labels = {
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
    };

    document.querySelectorAll('form[data-type]').forEach((form) => {
        const type = form.dataset.type;
        const currency = form.querySelector('[data-role=currency]');
        const payType = form.querySelector('[data-role=pay_type]');
        const extra = form.querySelector('[data-role=extra]');
        const mine = old.form === type ? old : {};

        const fill = (select, values, selected) => {
            select.innerHTML = '';
            values.forEach((v) => select.add(new Option(v, v, false, v === selected)));
        };

        const renderFields = () => {
            const fields = (channels[type][currency.value] || {})[payType.value] || [];
            extra.innerHTML = '';
            fields.forEach((name) => {
                const wrap = document.createElement('div');
                wrap.className = 'field';
                const label = document.createElement('label');
                label.textContent = (labels[type][currency.value] || {})[name] || baseLabels[name] || name;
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
            fill(payType, Object.keys(channels[type][currency.value] || {}), mine.pay_type);
            renderFields();
        };

        fill(currency, Object.keys(channels[type]), mine.currency || 'PKR');
        renderPayTypes();
        currency.addEventListener('change', renderPayTypes);
        payType.addEventListener('change', renderFields);
    });
</script>
</body>
</html>
