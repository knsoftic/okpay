<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · OKPAY</title>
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
        .topbar { background: var(--card); border-bottom: 1px solid var(--line); }
        .topbar .wrap { display: flex; align-items: center; gap: 20px; padding-top: 12px; padding-bottom: 12px; }
        .brand { font-weight: 700; font-size: 16px; color: var(--accent); text-decoration: none; }
        .links { display: flex; gap: 4px; flex: 1; }
        .links a { color: var(--muted); text-decoration: none; padding: 6px 10px; border-radius: 8px; font-weight: 600; }
        .links a.active, .links a:hover { color: var(--accent); background: #eef2ff; }
        .logout { display: flex; align-items: center; gap: 10px; margin: 0; }
        .wrap.narrow { max-width: 452px; padding-top: 8vh; }
        .hint { font-size: 12px; color: var(--muted); margin-top: 4px; }
        .copy-row { display: flex; gap: 8px; }
        .copy-row input { flex: 1; min-width: 0; font-family: ui-monospace, Consolas, monospace; font-size: 13px; }
        code { font-family: ui-monospace, Consolas, monospace; background: #f3f4f6; padding: 2px 5px; border-radius: 4px; font-size: 12px; }
        .check { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text); font-weight: 400; margin: 0; }
        .check input { width: auto; }
        input.pin { font-size: 22px; letter-spacing: .5em; text-align: center; font-variant-numeric: tabular-nums; }
        p { margin: 0 0 14px; line-height: 1.5; }
        @media (max-width: 640px) { .topbar .wrap { flex-wrap: wrap; } .logout .muted { display: none; } }
    </style>
    @stack('styles')
</head>
<body>
@auth
    <nav class="topbar">
        <div class="wrap">
            <a class="brand" href="{{ route('okpay.web.index') }}">OKPAY</a>
            <div class="links">
                <a href="{{ route('okpay.web.index') }}" @class(['active' => request()->routeIs('okpay.web.index')])>Dashboard</a>
                <a href="{{ route('okpay.web.settings') }}" @class(['active' => request()->routeIs('okpay.web.settings')])>Settings</a>
            </div>
            <form class="logout" method="post" action="{{ route('logout') }}">
                @csrf
                <span class="muted">Admin</span>
                <button class="btn-sm btn-ghost">Log out</button>
            </form>
        </div>
    </nav>
@endauth
<div @class(['wrap', 'narrow' => $__env->hasSection('narrow')])>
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

    @yield('content')
</div>
@stack('scripts')
</body>
</html>
