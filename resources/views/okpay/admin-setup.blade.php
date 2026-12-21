@extends('okpay.layout')

@section('title', 'Admin PIN setup')
@section('narrow', '1')

@section('content')
    <div class="card">
        <h1 style="margin-bottom: 12px">Set your admin PIN</h1>
        @if ($used)
            <p>This link was already used. On the server, run <code>php artisan okpay:admin-link</code> for a new one.</p>
            <a class="btn" href="{{ route('login') }}">Go to log in</a>
        @else
            <p class="muted">
                Choose the 4-digit PIN you will log in with. After 5 wrong PINs, login locks for 5 minutes.
            </p>
            <form method="post" action="{{ request()->getRequestUri() }}">
                @csrf
                <div class="field">
                    <label for="pin">PIN (4 digits)</label>
                    <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4"
                           autocomplete="new-password" class="pin" required autofocus>
                </div>
                <div class="field">
                    <label for="pin_confirmation">PIN again</label>
                    <input id="pin_confirmation" name="pin_confirmation" type="password" inputmode="numeric" pattern="\d{4}"
                           maxlength="4" autocomplete="new-password" class="pin" required>
                </div>
                <button class="full" type="submit">Save and log in</button>
            </form>
        @endif
    </div>
@endsection
