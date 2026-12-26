{{-- What the gateway needs from us. Needs $label, $gateway, $callbacks (name => url), $serverIp --}}
@foreach ($callbacks as $name => $url)
    <div class="field">
        <label for="cb-{{ $gateway }}-{{ $loop->index }}">{{ $name }} callback URL</label>
        <div class="copy-row">
            <input id="cb-{{ $gateway }}-{{ $loop->index }}" value="{{ $url }}" readonly>
            <button type="button" class="btn-line" data-copy="cb-{{ $gateway }}-{{ $loop->index }}"><span>Copy</span></button>
        </div>
    </div>
@endforeach
@if ($serverIp)
    <div class="field">
        <label for="ip-{{ $gateway }}">Server IP for the whitelist</label>
        <div class="copy-row">
            <input id="ip-{{ $gateway }}" value="{{ $serverIp }}" readonly>
            <button type="button" class="btn-line" data-copy="ip-{{ $gateway }}"><span>Copy</span></button>
        </div>
    </div>
@endif
