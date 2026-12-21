<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\AdminPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Sets the admin PIN (first time, or a forgotten PIN) from the signed
 * one-time link that `php artisan okpay:admin-link` prints. The admin types
 * the PIN here; nothing is printed in the terminal.
 */
class AdminSetupController extends Controller
{
    public function create(Request $request): View
    {
        return view('okpay.admin-setup', ['used' => Cache::has($this->usedKey($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'confirmed', new AdminPin]]);

        // The link works once: keep its signature as "used" until it expires.
        $ttl = max(60, (int) $request->query('expires') - time() + 60);
        if (! Cache::add($this->usedKey($request), true, $ttl)) {
            abort(403, 'This setup link was already used. Run "php artisan okpay:admin-link" for a new one.');
        }

        // The panel has one admin: the first user. The PIN is stored hashed as its password.
        $admin = User::query()->orderBy('id')->first()
            ?? new User(['name' => 'Admin', 'email' => 'admin@okpay.local']);
        $admin->password = $data['pin'];
        $admin->save();

        RateLimiter::clear(AuthController::LIMITER_KEY);
        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route('okpay.web.settings')
            ->with('success', 'Admin PIN saved. Now add your OKPAY credentials below.');
    }

    private function usedKey(Request $request): string
    {
        return 'admin-setup-used:'.hash('sha256', (string) $request->query('signature'));
    }
}
