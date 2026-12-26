{{--
    Fields of one gateway's credentials. Needs $gateway (okpay|haoxpay), $label, $text, $values (PaymentSettings::forForm);
    $nested: names like haoxpay[merchant_id] (the new account form has both gateways); $default: gateway URL to start with;
    $refill: put back what was typed after an error (off for the other gateway's form on the same page).
--}}
@php
    $nested ??= false;
    $refill ??= true;
    $field = fn (string $name) => $nested ? "{$gateway}[{$name}]" : $name;
    $was = fn (string $name) => $refill ? old($nested ? "{$gateway}.{$name}" : $name, $values[$name] ?? null) : ($values[$name] ?? null);
    $id = fn (string $name) => "{$gateway}-{$name}";
    $hint = $values['secret_hint'] ?? null;
    $env = fn (string $name) => ($values['sources'][$name] ?? null) === 'env';
@endphp
<div class="field">
    <label for="{{ $id('merchant_id') }}">{{ $text['merchant_id'] }}</label>
    <input id="{{ $id('merchant_id') }}" name="{{ $field('merchant_id') }}" autocomplete="off" @required(! $nested) value="{{ $was('merchant_id') }}">
    @if ($env('merchant_id'))<p class="hint">Using the .env value. Saving here replaces it.</p>@endif
</div>
<div class="field">
    <label for="{{ $id('secret_key') }}">Secret key</label>
    <input id="{{ $id('secret_key') }}" name="{{ $field('secret_key') }}" type="password" autocomplete="new-password" @required(! $nested && ! $hint)
           placeholder="{{ $hint ? "Saved ({$hint}). Leave empty to keep it." : '' }}">
    @if ($env('secret_key'))<p class="hint">Using the .env value. Typing a key here replaces it.</p>@endif
</div>
<div class="field">
    <label for="{{ $id('base_url') }}">{{ $text['base_url'] }}</label>
    <input id="{{ $id('base_url') }}" name="{{ $field('base_url') }}" type="url" placeholder="https://…" @required(! $nested) value="{{ $was('base_url') ?? $default ?? '' }}">
    @if ($env('base_url'))<p class="hint">Using the .env or default value. Saving here replaces it.</p>@endif
</div>
<div class="field">
    <label for="{{ $id('return_url') }}">Return URL <span class="optional">optional</span></label>
    <input id="{{ $id('return_url') }}" name="{{ $field('return_url') }}" type="url" placeholder="https://…" value="{{ $was('return_url') }}">
    <p class="hint">{{ $text['return_hint'] }}</p>
</div>
