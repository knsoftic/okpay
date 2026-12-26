@extends('okpay.layout')

@section('title', 'Log in')
@section('narrow', '1')

@section('content')
    <form class="login" method="post" action="{{ route('login.store') }}" data-pinpad>
        @csrf
        <span class="brand-mark big" aria-hidden="true">O</span>
        <h1>Enter your PIN</h1>

        <div class="pinbox">
            <span class="slots" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4"
                   autocomplete="current-password" class="pin" required autofocus aria-label="4-digit PIN">
        </div>

        <div class="keys">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                <button type="button" data-key="{{ $digit }}">{{ $digit }}</button>
            @endforeach
            <span></span>
            <button type="button" data-key="0">0</button>
            <button type="button" data-key="erase" aria-label="Delete last digit"><x-icon name="erase"/></button>
        </div>

        <label class="check"><input type="checkbox" name="remember" value="1"> Stay logged in on this device</label>
        <button class="btn full" type="submit">Log in</button>

        @if ($noAdminYet)
            <p class="hint">No PIN yet. On the server, run <code>php artisan okpay:admin-link</code> and open the link it prints.</p>
        @endif
    </form>
@endsection
