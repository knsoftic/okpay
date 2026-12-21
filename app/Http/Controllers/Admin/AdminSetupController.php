<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Creates an admin login, or resets an admin's password, from the signed
 * one-time link that `php artisan okpay:admin-link` prints. The admin types
 * their own email and password here; nothing is printed in the terminal.
 */
class AdminSetupController extends Controller
{
    public function create(Request $request): View
    {
        return view('okpay.admin-setup', ['used' => Cache::has($this->usedKey($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);

        // The link works once: keep its signature as "used" until it expires.
        $ttl = max(60, (int) $request->query('expires') - time() + 60);
        if (! Cache::add($this->usedKey($request), true, $ttl)) {
            abort(403, 'This setup link was already used. Run "php artisan okpay:admin-link" for a new one.');
        }

        $user = User::updateOrCreate(
            ['email' => strtolower($data['email'])],
            ['name' => $data['name'], 'password' => $data['password']],
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('okpay.web.settings')
            ->with('success', 'Admin login saved. Now add your OKPAY credentials below.');
    }

    private function usedKey(Request $request): string
    {
        return 'admin-setup-used:'.hash('sha256', (string) $request->query('signature'));
    }
}
