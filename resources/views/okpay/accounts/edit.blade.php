@extends('okpay.layout')

@section('title', 'Edit '.$account->name)

@section('content')
    <a class="back" href="{{ route('okpay.web.accounts.index') }}"><x-icon name="back"/> Accounts</a>
    <div class="page-head">
        <h1>{{ $account->name }}</h1>
        <a class="btn btn-line" href="{{ route('okpay.web.account.index', $account) }}">Open account</a>
    </div>

    <div class="stack">
        <form class="card" method="post" action="{{ route('okpay.web.accounts.update', $account) }}">
            @csrf
            @method('PUT')
            <h2>Name and PIN</h2>
            <div class="row">
                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" name="name" required maxlength="60" autocomplete="off" value="{{ old('name', $account->name) }}">
                </div>
                <div class="field">
                    <label for="pin">New PIN <span class="optional">optional</span></label>
                    <input id="pin" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off" class="pin">
                    <p class="hint">Leave empty to keep the PIN. A new one logs the account out everywhere.</p>
                </div>
            </div>
            <button class="btn">Save</button>
        </form>

        @foreach (['haoxpay', 'okpay'] as $gateway)
            <details class="card gw-{{ $gateway }} creds" @if ($connected[$gateway] || $gateway === 'haoxpay' || $errors->getBag($gateway)->any()) open @endif>
                <summary><h2>{{ $gateways[$gateway] }} credentials</h2>
                    @if ($connected[$gateway])<span class="status success">Added</span>@else<span class="optional">not added</span>@endif
                </summary>
                @if ($text[$gateway]['note'])<p>{{ $text[$gateway]['note'] }}</p>@endif
                @if ($pending[$gateway] ?? 0)
                    <p class="warn"><x-icon name="alert"/> {{ $pending[$gateway] }} pending {{ Str::plural('order', $pending[$gateway]) }} used the saved credentials. With another merchant ID or key their result can't be read any more.</p>
                @endif
                <form method="post" action="{{ route('okpay.web.accounts.gateway', [$account, $gateway]) }}">
                    @csrf
                    @method('PUT')
                    @include('okpay.partials.credentials', [
                        'label' => $gateways[$gateway], 'text' => $text[$gateway], 'values' => $values[$gateway], 'default' => $defaults[$gateway],
                        'refill' => $errors->getBag($gateway)->any(),
                    ])
                    <button class="btn">Save {{ $gateways[$gateway] }}</button>
                </form>
                <details class="sub">
                    <summary>What {{ $gateways[$gateway] }} needs from you</summary>
                    @include('okpay.partials.callbacks', ['label' => $gateways[$gateway], 'callbacks' => $callbacks($gateway)])
                </details>
            </details>
        @endforeach

        <form class="card switch-card" method="post" action="{{ route('okpay.web.accounts.status', $account) }}">
            @csrf
            <input type="hidden" name="active" value="{{ $account->is_active ? 0 : 1 }}">
            <div>
                <h2>{{ $account->is_active ? 'Switch the account off' : 'The account is off' }}</h2>
                <p>{{ $account->is_active ? 'The PIN stops working at once. Orders and credentials stay saved.' : 'Its PIN does not work. Orders and credentials are still saved.' }}</p>
            </div>
            <button class="{{ $account->is_active ? 'btn-danger' : 'btn' }}">{{ $account->is_active ? 'Switch off' : 'Switch on' }}</button>
        </form>
    </div>
@endsection
