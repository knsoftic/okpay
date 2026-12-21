<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Rules\AdminPin;
use App\Services\OkPay\OkPaySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Admin panel page: OKPAY credentials, this app's API token, and the admin PIN. */
class SettingsController extends Controller
{
    public function __construct(private OkPaySettings $settings)
    {
    }

    public function edit(): View
    {
        $secret = (string) $this->settings->get('secret_key');

        return view('okpay.settings', [
            'values' => [
                'base_url' => $this->settings->get('base_url'),
                'mch_id' => $this->settings->get('mch_id'),
                'return_url' => $this->settings->get('return_url'),
            ],
            'sources' => collect(OkPaySettings::KEYS)->mapWithKeys(fn ($key) => [$key => $this->settings->source($key)]),
            'secretHint' => $secret === '' ? null : '••••'.substr($secret, -4),
            'apiToken' => $this->settings->get('api_token'),
            'callbacks' => [
                'PayIn' => config('okpay.payin_notify_url') ?: route('okpay.callback.payin'),
                'PayOut' => config('okpay.payout_notify_url') ?: route('okpay.callback.payout'),
            ],
            'serverIp' => request()->server('SERVER_ADDR'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $hasSecret = $this->settings->get('secret_key') !== null;

        $data = $request->validate([
            'base_url' => ['required', 'url:http,https', 'max:255'],
            'mch_id' => ['required', 'string', 'max:100'],
            'secret_key' => [$hasSecret ? 'nullable' : 'required', 'string', 'max:255'],
            'return_url' => ['nullable', 'url:http,https', 'max:255'],
        ], [], [
            'base_url' => 'gateway URL',
            'mch_id' => 'merchant ID',
            'secret_key' => 'secret key',
            'return_url' => 'return URL',
        ]);

        $data['base_url'] = rtrim($data['base_url'], '/');

        // An empty secret field means "keep the saved one".
        if (blank($data['secret_key'] ?? null)) {
            unset($data['secret_key']);
        }

        $this->settings->save($data);

        return redirect()->route('okpay.web.settings')
            ->with('success', 'OKPAY settings saved. The balance on the dashboard shows whether they work.');
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_pin' => ['required', 'current_password'],
            'pin' => ['required', 'confirmed', new AdminPin],
        ], [
            'current_pin.current_password' => 'The current PIN is wrong.',
        ]);

        $request->user()->update(['password' => $data['pin']]);

        return redirect()->route('okpay.web.settings')->with('success', 'Admin PIN changed.');
    }

    public function regenerateToken(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], [
            'confirm.accepted' => 'Tick the box to confirm: the old token stops working.',
        ]);

        $this->settings->save(['api_token' => Str::random(48)]);

        return redirect()->route('okpay.web.settings')
            ->with('success', 'New API token created. Put it in your system: the old one no longer works.');
    }
}
