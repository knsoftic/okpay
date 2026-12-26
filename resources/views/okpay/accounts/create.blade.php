@extends('okpay.layout')

@section('title', 'New account')

@section('content')
    <a class="back" href="{{ route('okpay.web.accounts.index') }}"><x-icon name="back"/> Accounts</a>
    <div class="page-head"><h1>New account</h1></div>

    <form class="stack" method="post" action="{{ route('okpay.web.accounts.store') }}">
        @csrf
        <section class="card">
            <h2>Who is it for?</h2>
            <div class="row">
                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" name="name" required maxlength="60" autocomplete="off" value="{{ old('name') }}">
                </div>
                <div class="field">
                    <label for="pin">4-digit PIN</label>
                    <input id="pin" name="pin" required inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="off" class="pin">
                    <p class="hint">Give this PIN to the person. It is all they need to log in.</p>
                </div>
            </div>
        </section>

        @foreach (['haoxpay', 'okpay'] as $gateway)
            <details class="card gw-{{ $gateway }} creds" @if ($gateway === 'haoxpay' || old("{$gateway}.merchant_id")) open @endif>
                <summary><h2>{{ $gateways[$gateway] }} credentials</h2> @if ($gateway === 'okpay')<span class="optional">optional</span>@endif</summary>
                @if ($text[$gateway]['note'])<p>{{ $text[$gateway]['note'] }}</p>@endif
                @include('okpay.partials.credentials', [
                    'nested' => true, 'label' => $gateways[$gateway], 'text' => $text[$gateway], 'values' => [], 'default' => $defaults[$gateway],
                ])
            </details>
        @endforeach

        <button class="btn full" type="submit">Create account</button>
    </form>
@endsection
