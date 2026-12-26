<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login with a 4-digit PIN, which also says who it is: the admin or one of the
 * accounts. The admin PIN is set from the one-time link that
 * `php artisan okpay:admin-link` prints; the admin sets the PINs of accounts,
 * and an account can change its own.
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
        return view('okpay.login', ['noAdminYet' => User::admin() === null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['pin' => ['required', 'digits:4']], ['pin.digits' => 'The PIN is 4 digits.']);

        if (RateLimiter::tooManyAttempts(self::LIMITER_KEY, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn(self::LIMITER_KEY) / 60);
            throw ValidationException::withMessages(['pin' => "Too many wrong PINs. Login is locked for {$minutes} more minute(s)."]);
        }

        $user = User::findByPin((string) $request->input('pin'));

        if (! $user) {
            RateLimiter::hit(self::LIMITER_KEY, self::LOCK_MINUTES * 60);
            Log::warning('Wrong PIN', ['ip' => $request->ip()]);

            throw ValidationException::withMessages(['pin' => 'Wrong PIN.']);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['pin' => 'This account is switched off. Ask the admin.']);
        }

        // Only the admin clears the count: otherwise an account could log in with
        // its own PIN after every fourth guess and keep guessing the admin's.
        if ($user->is_admin) {
            RateLimiter::clear(self::LIMITER_KEY);
        }
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        // An account can't open the admin page someone wanted before logging in.
        return $user->is_admin
            ? redirect()->intended(route('okpay.web.index'))
            : redirect()->route('okpay.web.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
