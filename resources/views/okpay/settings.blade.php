@extends('okpay.layout')

@section('title', 'Settings')

@section('content')
    <header>
        <h1>Settings</h1>
        <form class="balance" method="get">
            <label for="gateway-pick" class="muted" style="margin: 0">Gateway</label>
            <select id="gateway-pick" name="gateway" onchange="this.form.submit()" style="width:auto">
                @foreach ($gatewayLabels as $name => $gatewayLabel)
                    <option value="{{ $name }}" @selected($name === $gateway)>{{ $gatewayLabel }}</option>
                @endforeach
            </select>
            <noscript><button class="btn-sm">Open</button></noscript>
        </form>
    </header>

    <div class="grid">
        <div class="card">
            <h2>{{ $label }} credentials</h2>
            <p class="muted">From your {{ $label }} merchant account. They are saved encrypted in the database.</p>
            @if ($text['note'])
                <p class="hint">{{ $text['note'] }}</p>
            @endif
            <form method="post" action="{{ route('okpay.web.settings.update', $gateway) }}">
                @csrf
                @method('PUT')
                <div class="field">
                    <label for="base_url">{{ $text['base_url'] }}</label>
                    <input id="base_url" name="base_url" type="url" placeholder="https://…" required
                           value="{{ old('base_url', $values['base_url']) }}">
                    @if ($sources['base_url'] === 'env')
                        <div class="hint">Using the .env / default value. Saving here replaces it.</div>
                    @endif
                </div>
                <div class="field">
                    <label for="merchant_id">{{ $text['merchant_id'] }}</label>
                    <input id="merchant_id" name="merchant_id" required autocomplete="off"
                           value="{{ old('merchant_id', $values['merchant_id']) }}">
                    @if ($sources['merchant_id'] === 'env')
                        <div class="hint">Using the .env value. Saving here replaces it.</div>
                    @endif
                </div>
                <div class="field">
                    <label for="secret_key">Secret key</label>
                    <input id="secret_key" name="secret_key" type="password" autocomplete="new-password"
                           @if (! $secretHint) required @endif
                           placeholder="{{ $secretHint ? "Saved ({$secretHint}). Leave empty to keep it." : "Your {$label} secret key" }}">
                    @if ($sources['secret_key'] === 'env')
                        <div class="hint">Using the .env value. Typing a key here replaces it.</div>
                    @endif
                </div>
                <div class="field">
                    <label for="return_url">Return URL (optional)</label>
                    <input id="return_url" name="return_url" type="url" placeholder="https://your-site.com/payment-done"
                           value="{{ old('return_url', $values['return_url']) }}">
                    <div class="hint">{{ $text['return_hint'] }}</div>
                </div>
                <button class="full" type="submit">Save {{ $label }} settings</button>
            </form>
        </div>

        <div class="card">
            <h2>Give these to {{ $label }}</h2>
            <p class="muted">{{ $label }} sends each payment's result to these addresses.</p>
            @foreach ($callbacks as $name => $url)
                <div class="field">
                    <label for="cb-{{ $loop->index }}">{{ $name }} callback URL</label>
                    <div class="copy-row">
                        <input id="cb-{{ $loop->index }}" value="{{ $url }}" readonly>
                        <button type="button" class="btn-sm btn-ghost" data-copy="cb-{{ $loop->index }}">Copy</button>
                    </div>
                </div>
            @endforeach
            @if ($serverIp)
                <div class="field">
                    <label for="server-ip">Server IP (for {{ $label }}'s IP whitelist)</label>
                    <div class="copy-row">
                        <input id="server-ip" value="{{ $serverIp }}" readonly>
                        <button type="button" class="btn-sm btn-ghost" data-copy="server-ip">Copy</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <h2>API token for your website or app</h2>
        <p class="muted">
            Your system creates deposits and payouts through this panel's API and sends this token as
            <code>Authorization: Bearer &lt;token&gt;</code>, for example <code>POST {{ url('/api/okpay/payin') }}</code>.
        </p>
        @if ($apiToken)
            <div class="field">
                <div class="copy-row">
                    <input id="api-token" type="password" value="{{ $apiToken }}" readonly aria-label="API token">
                    <button type="button" class="btn-sm btn-ghost" data-toggle="api-token">Show</button>
                    <button type="button" class="btn-sm btn-ghost" data-copy="api-token">Copy</button>
                </div>
            </div>
        @else
            <p>No token yet. Create one below.</p>
        @endif
        <form method="post" action="{{ route('okpay.web.settings.token') }}" style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px">
            @csrf
            <label class="check">
                <input type="checkbox" name="confirm" value="1" required>
                {{ $apiToken ? 'Replace the token (the old one stops working)' : 'Create a token' }}
            </label>
            <button class="btn-sm" type="submit">{{ $apiToken ? 'Create new token' : 'Create token' }}</button>
        </form>
    </div>

    <div class="card" style="margin-top: 16px">
        <h2>Admin PIN</h2>
        <form method="post" action="{{ route('okpay.web.settings.pin') }}">
            @csrf
            @method('PUT')
            <div class="grid" style="margin-bottom: 0; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr))">
                @foreach (['current_pin' => 'Current PIN', 'pin' => 'New PIN', 'pin_confirmation' => 'New PIN again'] as $name => $label)
                    <div class="field">
                        <label for="{{ $name }}">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" inputmode="numeric" pattern="\d{4}"
                               maxlength="4" class="pin" required
                               autocomplete="{{ $name === 'current_pin' ? 'current-password' : 'new-password' }}">
                    </div>
                @endforeach
            </div>
            <button class="btn-sm" type="submit">Change PIN</button>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const input = document.getElementById(button.dataset.copy);
            try {
                await navigator.clipboard.writeText(input.value);
            } catch (e) {
                const type = input.type;
                input.type = 'text';
                input.select();
                document.execCommand('copy');
                input.type = type;
            }
            const label = button.textContent;
            button.textContent = 'Copied';
            setTimeout(() => { button.textContent = label; }, 1500);
        });
    });

    document.querySelectorAll('[data-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.toggle);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'Hide' : 'Show';
        });
    });
</script>
@endpush
