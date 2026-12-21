<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mock OKPAY cashier</title>
    <style>
        :root { --bg: #f4f5f7; --card: #fff; --text: #1d2330; --muted: #6b7280; --line: #e5e7eb; --green: #15803d; --red: #b91c1c; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; display: grid; place-items: center; padding: 16px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 28px; width: 100%; max-width: 380px; }
        .tag { display: inline-block; font-size: 12px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #92400e; background: #fef3c7; padding: 3px 8px; border-radius: 999px; }
        h1 { font-size: 18px; margin: 14px 0 4px; }
        .amount { font-size: 34px; font-weight: 700; margin: 18px 0 4px; font-variant-numeric: tabular-nums; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; font-size: 14px; margin: 18px 0 24px; }
        dt { color: var(--muted); } dd { margin: 0; text-align: right; word-break: break-all; }
        button { width: 100%; border: 0; border-radius: 8px; padding: 12px; font-size: 15px; font-weight: 600; cursor: pointer; color: #fff; }
        .pay { background: var(--green); margin-bottom: 10px; } .fail { background: var(--red); }
        .muted { color: var(--muted); font-size: 13px; }
    </style>
</head>
<body>
<div class="card">
    <span class="tag">Mock gateway · local test</span>
    <h1>Pay with {{ $order['pay_type'] }}</h1>
    <p class="muted">This page stands in for OKPAY's real cashier.</p>

    <div class="amount">{{ $order['currency'] }} {{ number_format((float) $order['money'], 2) }}</div>

    <dl>
        <dt>Order</dt><dd>{{ $order['out_trade_no'] }}</dd>
        <dt>OKPAY ID</dt><dd>{{ $txn }}</dd>
        <dt>Status</dt><dd>{{ [0 => 'pending', 1 => 'paid', 2 => 'failed'][$order['status']] }}</dd>
    </dl>

    @if ($order['status'] === 0)
        <form method="post">
            @csrf
            <button class="pay" name="result" value="success">Pay now (success)</button>
            <button class="fail" name="result" value="failed">Payment fails</button>
        </form>
    @else
        <a href="{{ $order['returnUrl'] ?? route('okpay.web.index') }}">Back to the dashboard</a>
    @endif
</div>
</body>
</html>
