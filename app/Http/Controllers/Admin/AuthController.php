<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin panel login with a 4-digit PIN. The PIN is set from the one-time link
 * that `php artisan okpay:admin-link` prints, and changed in Settings.
 */
class AuthController extends Controller
{
    /** After this many wrong PINs (from anywhere), login is locked for LOCK_MINUTES. */
    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 5;

    /** One counter for all visitors: a 4-digit PIN can't be guessed by spreading tries over many IPs. */
    public const LIMITER_KEY = 'admin-pin-login';

    public function create(): View
    {
        return view('okpay.login', ['noAdminYet' => ! User::query()->exists()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['pin' => ['required', 'digits:4']], ['pin.digits' => 'The PIN is 4 digits.']);

        if (RateLimiter::tooManyAttempts(self::LIMITER_KEY, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn(self::LIMITER_KEY) / 60);
            throw ValidationException::withMessages(['pin' => "Too many wrong PINs. Login is locked for {$minutes} more minute(s)."]);
        }

        $admin = User::query()->orderBy('id')->first();

        if (! $admin || ! Hash::check((string) $request->input('pin'), $admin->password)) {
            RateLimiter::hit(self::LIMITER_KEY, self::LOCK_MINUTES * 60);
            Log::warning('Wrong admin PIN', ['ip' => $request->ip()]);

            throw ValidationException::withMessages(['pin' => 'Wrong PIN.']);
        }

        RateLimiter::clear(self::LIMITER_KEY);
        Auth::login($admin, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('okpay.web.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
