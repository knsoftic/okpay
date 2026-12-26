@php
    $asset = fn (string $file) => asset($file).'?v='.@filemtime(public_path($file));
    $user = auth()->user();
    // The panel around the page; login, PIN setup and the mock cashier have none.
    $panel = $user && isset($workspace) && ! $__env->hasSection('narrow');
    $nav = $panel ? [
        ['index', 'home', 'Overview', ['index']],
        ['payin.form', 'in', 'Pay in', ['payin.form']],
        ['payout.form', 'out', 'Pay out', ['payout.form']],
        ['orders', 'orders', 'Orders', ['orders', 'order']],
    ] : [];
    $onAccounts = request()->routeIs('okpay.web.accounts.*');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0d1321">
    <title>@yield('title') · OKPAY</title>
    <script>document.documentElement.classList.add('js')</script>
    <link rel="stylesheet" href="{{ $asset('css/panel.css') }}">
</head>
<body @class(['bare' => ! $panel])>
@if ($panel)
    <div class="app">
        <aside class="side">
            <a class="brand" href="{{ route('okpay.web.index') }}"><span class="brand-mark">O</span> OKPAY</a>

            <div class="who">
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($workspace->name(), 0, 1)) }}</span>
                <span class="who-text">
                    <b>{{ $workspace->name() }}</b>
                    <small>{{ $workspace->visiting ? 'Opened by admin' : ($user->is_admin ? 'Admin' : 'Account') }}</small>
                </span>
            </div>

            <nav class="menu" aria-label="Pages">
                @foreach ($nav as [$page, $icon, $label, $pages])
                    @php($on = collect($pages)->contains(fn ($p) => $workspace->is($p)))
                    <a href="{{ $workspace->url($page) }}" @if ($on) aria-current="page" @endif><x-icon :name="$icon"/> {{ $label }}</a>
                @endforeach
            </nav>

            @if ($user->is_admin)
                <nav class="menu" aria-label="Admin">
                    <span class="menu-title">Admin</span>
                    <a href="{{ route('okpay.web.accounts.index') }}" @if ($onAccounts) aria-current="page" @endif><x-icon name="accounts"/> Accounts</a>
                    <a href="{{ route('okpay.web.settings') }}" @if (request()->routeIs('okpay.web.settings')) aria-current="page" @endif><x-icon name="settings"/> Settings</a>
                </nav>
            @else
                <nav class="menu" aria-label="Login">
                    <a href="{{ route('okpay.web.pin') }}" @if (request()->routeIs('okpay.web.pin')) aria-current="page" @endif><x-icon name="key"/> Change PIN</a>
                </nav>
            @endif

            <form class="side-foot" method="post" action="{{ route('logout') }}">
                @csrf
                <button class="side-out"><x-icon name="logout"/> Log out</button>
            </form>
        </aside>

        <div class="main">
            <header class="top">
                <a class="brand" href="{{ route('okpay.web.index') }}"><span class="brand-mark">O</span> {{ $workspace->account ? $workspace->name() : 'OKPAY' }}</a>
                <span class="top-actions">
                    @if ($user->is_admin)
                        <a class="icon-btn" href="{{ route('okpay.web.settings') }}" aria-label="Settings"><x-icon name="settings"/></a>
                    @else
                        <a class="icon-btn" href="{{ route('okpay.web.pin') }}" aria-label="Change PIN"><x-icon name="key"/></a>
                    @endif
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="icon-btn" aria-label="Log out"><x-icon name="logout"/></button></form>
                </span>
            </header>

            @if ($workspace->visiting)
                <div class="visiting" role="status">
                    <span>You are working in the account <b>{{ $workspace->name() }}</b>. Money moves through its credentials.</span>
                    <span class="visiting-links">
                        <a href="{{ route('okpay.web.accounts.edit', $workspace->account) }}">Edit account</a>
                        <a href="{{ route('okpay.web.accounts.index') }}">All accounts</a>
                    </span>
                </div>
            @endif

            <main class="page">
                @include('okpay.partials.messages')
                @yield('content')
            </main>
        </div>

        <nav @class(['tabbar', 'five' => $user->is_admin]) aria-label="Pages">
            @foreach ($nav as [$page, $icon, $label, $pages])
                @php($on = collect($pages)->contains(fn ($p) => $workspace->is($p)))
                <a href="{{ $workspace->url($page) }}" @if ($on) aria-current="page" @endif><x-icon :name="$icon"/> {{ $label }}</a>
            @endforeach
            @if ($user->is_admin)
                <a href="{{ route('okpay.web.accounts.index') }}" @if ($onAccounts) aria-current="page" @endif><x-icon name="accounts"/> Accounts</a>
            @endif
        </nav>
    </div>
@else
    <main class="narrow">
        @include('okpay.partials.messages')
        @yield('content')
    </main>
@endif
<script src="{{ $asset('js/panel.js') }}" defer></script>
</body>
</html>
