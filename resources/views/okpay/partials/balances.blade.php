{{-- Live balance card per gateway; public/js/panel.js fills them. Needs $workspace, $gateways. --}}
<div class="balances" data-balances data-login="{{ route('login') }}">
    @foreach ($gateways as $name => $gw)
        <section class="bal gw-{{ $name }} loading" data-balance data-gateway="{{ $name }}" data-url="{{ $workspace->url('balance') }}"
                 data-memory="{{ $workspace->id() ?? 'main' }}:{{ $name }}"
                 @if ($workspace->account === null) data-settings="{{ route('okpay.web.settings', ['gateway' => $name]) }}" @endif
                 aria-label="{{ $gw['label'] }} balance">
            <div class="bal-top">
                <span class="bal-name">{{ $gw['label'] }}</span>
                @if ($name === 'okpay' && $workspace->mock())
                    <span class="bal-tag">Test gateway</span>
                @endif
                <select data-role="currency" aria-label="{{ $gw['label'] }} currency">
                    @foreach ($gw['currencies'] as $cur)
                        <option value="{{ $cur }}" @selected($cur === $gw['currency'])>{{ $cur }}</option>
                    @endforeach
                </select>
            </div>
            <div class="bal-label">Available balance</div>
            <div class="bal-amount" aria-live="polite">
                <span class="cur" data-role="cur">{{ $gw['currency'] }}</span>
                <strong data-role="amount">—</strong>
                <span class="delta" data-role="delta"></span>
            </div>
            <div class="bal-error" data-role="error"></div>
            <div class="bal-foot">
                <span class="live"><span class="dot"></span><span data-role="state">Connecting</span></span>
                <span data-role="updated"></span>
                <button type="button" data-role="refresh" aria-label="Check {{ $gw['label'] }} balance now"><x-icon name="refresh"/> Check now</button>
            </div>
        </section>
    @endforeach
</div>
