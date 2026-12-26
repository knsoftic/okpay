@extends('okpay.layout')

@section('title', 'Settings')

@section('content')
    <div class="page-head">
        <div>
            <h1>Settings</h1>
            <p>Credentials of your own main account. Other accounts have theirs under Accounts.</p>
        </div>
    </div>

    <nav class="seg links" aria-label="Gateway">
        @foreach ($gatewayLabels as $name => $gatewayLabel)
            <a class="gw-{{ $name }}" href="{{ route('okpay.web.settings', ['gateway' => $name]) }}" @if ($name === $gateway) aria-current="page" @endif>{{ $gatewayLabel }}</a>
        @endforeach
    </nav>

    <div class="two even">
        <form class="card gw-{{ $gateway }}" method="post" action="{{ route('okpay.web.settings.update', $gateway) }}">
            @csrf
            @method('PUT')
            <h2>{{ $label }} credentials</h2>
            @if ($text['note'])<p>{{ $text['note'] }}</p>@endif
            @include('okpay.partials.credentials')
            <button class="btn full" type="submit">Save {{ $label }}</button>
        </form>

        <section class="card">
            <h2>What {{ $label }} needs from you</h2>
            <p>{{ $label }} sends each payment's result to these addresses.</p>
            @include('okpay.partials.callbacks')
        </section>

        <form class="card" method="post" action="{{ route('okpay.web.settings.pin') }}">
            @csrf
            @method('PUT')
            <h2>Admin PIN</h2>
            @foreach (['current_pin' => 'Current PIN', 'pin' => 'New PIN', 'pin_confirmation' => 'New PIN again'] as $name => $pinLabel)
                <div class="field">
                    <label for="{{ $name }}">{{ $pinLabel }}</label>
                    <input id="{{ $name }}" name="{{ $name }}" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4" class="pin" required
                           autocomplete="{{ $name === 'current_pin' ? 'current-password' : 'new-password' }}">
                </div>
            @endforeach
            <button class="btn full" type="submit">Change PIN</button>
        </form>

        <section class="card">
            <h2>API token</h2>
            <p>Your website or app sends it as <code>Authorization: Bearer &lt;token&gt;</code>, for example to <code>POST {{ url('/api/okpay/payin') }}</code>. It works with the main account.</p>
            @if ($apiToken)
                <div class="field">
                    <div class="copy-row">
                        <input id="api-token" type="password" value="{{ $apiToken }}" readonly aria-label="API token">
                        <button type="button" class="btn-line" data-toggle="api-token">Show</button>
                        <button type="button" class="btn-line" data-copy="api-token"><span>Copy</span></button>
                    </div>
                </div>
            @else
                <p>No token yet. Create one below.</p>
            @endif
            <form method="post" action="{{ route('okpay.web.settings.token') }}">
                @csrf
                <label class="check">
                    <input type="checkbox" name="confirm" value="1" required>
                    {{ $apiToken ? 'Replace the token (the old one stops working)' : 'Create a token' }}
                </label>
                <button class="btn-line" type="submit">{{ $apiToken ? 'Create new token' : 'Create token' }}</button>
            </form>
        </section>
    </div>
@endsection
