<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\AdminPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** An account changes its own PIN. The admin does it in Settings. */
class PinController extends Controller
{
    /**
     * A refused PIN tells an account that someone else has it (maybe the
     * admin), so it gets only a few tries: enough to pick a PIN, not to search.
     */
    public const MAX_TRIES = 5;

    public const TRIES_MINUTES = 60;

    public function edit(Request $request): View|RedirectResponse
    {
        return $request->user()->is_admin ? redirect()->route('okpay.web.settings') : view('okpay.pin');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->is_admin, 403);

        $pin = $request->validate([
            'current_pin' => ['required', 'string'],
            'pin' => ['required', 'confirmed', new AdminPin],
        ], ['pin.confirmed' => 'The two new PINs are not the same.'])['pin'];

        $key = "pin-change:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages(['pin' => "Too many tries. Try again in {$minutes} minute(s), or ask the admin."]);
        }
        RateLimiter::hit($key, self::TRIES_MINUTES * 60);

        $request->validate(['current_pin' => ['current_password']], ['current_pin.current_password' => 'The current PIN is wrong.']);

        if (User::pinTaken($pin, $user->id)) {
            throw ValidationException::withMessages(['pin' => 'This PIN can\'t be used. Choose another one.']);
        }

        $user->setPin($pin)->save();
        $user->logOutEverywhere(exceptSession: $request->session()->getId());

        return redirect()->route('okpay.web.pin')->with('success', 'PIN changed. Use the new one from now on.');
    }
}
