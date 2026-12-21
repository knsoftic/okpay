@extends('okpay.layout')

@section('title', 'Log in')
@section('narrow', '1')

@section('content')
    <div class="card">
        <h1 style="margin-bottom: 18px">OKPAY admin</h1>
        <form method="post" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="pin">PIN</label>
                <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4"
                       autocomplete="current-password" class="pin" required autofocus>
            </div>
            <div class="field">
                <label class="check"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>
            </div>
            <button class="full" type="submit">Log in</button>
        </form>
        @if ($noAdminYet)
            <p class="hint" style="margin: 14px 0 0">
                No PIN yet. On the server, run <code>php artisan okpay:admin-link</code> and open the link it prints.
            </p>
        @endif
    </div>
@endsection
