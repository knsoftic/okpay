{{-- Change your own PIN: the current one, then the new one twice --}}
@foreach (['current_pin' => 'Current PIN', 'pin' => 'New PIN', 'pin_confirmation' => 'New PIN again'] as $name => $pinLabel)
    <div class="field">
        <label for="{{ $name }}">{{ $pinLabel }}</label>
        <input id="{{ $name }}" name="{{ $name }}" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4" class="pin" required
               autocomplete="{{ $name === 'current_pin' ? 'current-password' : 'new-password' }}">
    </div>
@endforeach
<button class="btn full" type="submit">Change PIN</button>
