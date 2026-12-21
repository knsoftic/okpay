@extends('okpay.layout')

@section('title', 'Admin login setup')
@section('narrow', '1')

@section('content')
    <div class="card">
        <h1 style="margin-bottom: 12px">Set your admin login</h1>
        @if ($used)
            <p>This link was already used. On the server, run <code>php artisan okpay:admin-link</code> for a new one.</p>
            <a class="btn" href="{{ route('login') }}">Go to log in</a>
        @else
            <p class="muted">
                Choose the email and password you will log in with.
                Entering an existing admin's email resets that admin's password.
            </p>
            <form method="post" action="{{ request()->getRequestUri() }}">
                @csrf
                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" name="name" value="{{ old('name', 'Admin') }}" autocomplete="name" required>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Password (at least 10 characters)</label>
                    <input id="password" name="password" type="password" minlength="10" autocomplete="new-password" required>
                </div>
                <div class="field">
                    <label for="password_confirmation">Password again</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="10" autocomplete="new-password" required>
                </div>
                <button class="full" type="submit">Save and log in</button>
            </form>
        @endif
    </div>
@endsection
