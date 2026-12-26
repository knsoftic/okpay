@extends('okpay.layout')

@section('title', 'Admin PIN setup')
@section('narrow', '1')

@section('content')
    <div class="card">
        <h1>Set your admin PIN</h1>
        @if ($used)
            <p>This link was already used. On the server, run <code>php artisan okpay:admin-link</code> for a new one.</p>
            <a class="btn full" href="{{ route('login') }}">Go to log in</a>
        @else
            <p>Choose the 4-digit PIN you will log in with. After 5 wrong PINs, login locks for 5 minutes.</p>
            <form method="post" action="{{ request()->getRequestUri() }}">
                @csrf
                @foreach (['pin' => 'PIN (4 digits)', 'pin_confirmation' => 'PIN again'] as $name => $label)
                    <div class="field">
                        <label for="{{ $name }}">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4"
                               autocomplete="new-password" class="pin" required @if ($loop->first) autofocus @endif>
                    </div>
                @endforeach
                <button class="btn full" type="submit">Save and log in</button>
            </form>
        @endif
    </div>
@endsection
