@extends('okpay.layout')

@php
    $payin = $type === 'payin';
    $chosen = $gateways->has(old('gateway')) ? old('gateway') : $gateways->keys()->first();
    $methods = $gateways->flatMap(fn ($gw) => collect($gw['channels'][$type])->flatMap(fn ($types) => array_keys($types)))
        ->unique()->mapWithKeys(fn ($code) => [$code => \App\Support\PayMethod::label($code)]);
    $config = [ // read by public/js/panel.js
        'channels' => $gateways->map(fn ($gw) => $gw['channels'][$type]),
        'labels' => $gateways->map(fn ($gw) => $gw['label']),
        'bankCodes' => $gateways->map(fn ($gw) => (object) $gw['bankCodes']),
        'methods' => $methods,
        'old' => (object) old(),
    ];
@endphp

@section('title', $payin ? 'Pay in' : 'Pay out')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $payin ? 'Pay in' : 'Pay out' }}</h1>
            <p>{{ $payin ? 'Make a payment link and collect money from a customer.' : 'Send money to a wallet or a bank account.' }}</p>
        </div>
    </div>

    @if ($gateways->isEmpty())
        <div class="card empty"><p>This account has no gateway credentials yet.</p></div>
    @else
        <div class="two">
            <form class="card pay" method="post" action="{{ $workspace->url($type) }}" data-pay="{{ $type }}">
                @csrf
                <input type="hidden" name="once" value="{{ $once }}">

                @if ($gateways->count() > 1)
                    <fieldset class="seg">
                        <legend>Gateway</legend>
                        @foreach ($gateways as $name => $gw)
                            <label class="gw-{{ $name }}">
                                <input type="radio" name="gateway" value="{{ $name }}" @checked($name === $chosen)>
                                <span>{{ $gw['label'] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @else
                    <input type="hidden" name="gateway" value="{{ $chosen }}">
                @endif

                <div class="field amount">
                    <label for="money">Amount</label>
                    <div class="amount-box">
                        <input id="money" name="money" inputmode="decimal" autocomplete="off" required placeholder="0" value="{{ old('money') }}">
                        <select name="currency" data-role="currency" aria-label="Currency"></select>
                    </div>
                </div>
                <div class="field">
                    <label for="pay-type">{{ $payin ? 'The customer pays with' : 'Send to' }}</label>
                    <select id="pay-type" name="pay_type" data-role="pay_type"></select>
                </div>
                <div data-role="extra"></div>

                <button class="btn full" type="submit"><x-icon :name="$payin ? 'in' : 'out'"/> {{ $payin ? 'Make payment link' : 'Check and send' }}</button>
            </form>

            <aside>
                @include('okpay.partials.balances')
            </aside>
        </div>

        @unless ($payin)
            <dialog class="confirm" data-role="confirm" aria-labelledby="confirm-title">
                <h2 id="confirm-title">Send this payout?</h2>
                <dl data-role="summary"></dl>
                <p>A payout can't be taken back once the gateway has paid it.</p>
                <div class="confirm-actions">
                    <button type="button" class="btn-line" data-role="cancel">Go back</button>
                    <button type="button" class="btn" data-role="send">Send payout</button>
                </div>
            </dialog>
        @endunless

        <script type="application/json" id="pay-config">@json($config)</script>
    @endif
@endsection
