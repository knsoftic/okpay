<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Rules\AdminPin;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin panel Settings: each gateway's credentials (picked from a dropdown),
 * this app's API token, and the admin PIN.
 */
class SettingsController extends Controller
{
    /** Form field => setting key, per gateway. */
    private const FIELDS = [
        Gateways::OKPAY => [
            'base_url' => 'base_url', 'merchant_id' => 'mch_id', 'secret_key' => 'secret_key', 'return_url' => 'return_url',
        ],
        Gateways::HAOXPAY => [
            'base_url' => 'haoxpay_base_url', 'merchant_id' => 'haoxpay_merchant_id',
            'secret_key' => 'haoxpay_secret_key', 'return_url' => 'haoxpay_return_url',
        ],
    ];

    /** Labels and hints that differ per gateway. */
    private const TEXT = [
        Gateways::OKPAY => [
            'base_url' => 'Gateway URL', 'merchant_id' => 'Merchant ID (mchId)',
            'return_hint' => 'Where the customer goes after paying a deposit.',
            'note' => null,
        ],
        Gateways::HAOXPAY => [
            'base_url' => 'API domain', 'merchant_id' => 'Merchant ID (merchantId)',
            'return_hint' => 'Where the customer goes after paying (used for BDT and IDR deposits).',
            'note' => 'Your merchant ID and secret key are in the HaoxPay merchant backend: https://merchant.skpay.pro',
        ],
    ];

    public function __construct(private PaymentSettings $settings, private Gateways $gateways)
    {
    }

    public function edit(Request $request): View
    {
        $gateway = array_key_exists((string) $request->query('gateway'), self::FIELDS) ? $request->query('gateway') : Gateways::OKPAY;
        $keys = self::FIELDS[$gateway];
        $secret = (string) $this->settings->get($keys['secret_key']);

        return view('okpay.settings', [
            'gatewayLabels' => $this->gateways->labels(),
            'gateway' => $gateway,
            'label' => $this->gateways->get($gateway)->label(),
            'text' => self::TEXT[$gateway],
            'values' => [
                'base_url' => $this->settings->get($keys['base_url']),
                'merchant_id' => $this->settings->get($keys['merchant_id']),
                'return_url' => $this->settings->get($keys['return_url']),
            ],
            'sources' => collect($keys)->map(fn ($key) => $this->settings->source($key)),
            'secretHint' => $secret === '' ? null : '••••'.substr($secret, -4),
            'apiToken' => $this->settings->get('api_token'),
            'callbacks' => [
                'PayIn' => config("{$gateway}.payin_notify_url") ?: route("{$gateway}.callback.payin"),
                'PayOut' => config("{$gateway}.payout_notify_url") ?: route("{$gateway}.callback.payout"),
            ],
            'serverIp' => request()->server('SERVER_ADDR'),
        ]);
    }

    public function update(Request $request, string $gateway): RedirectResponse
    {
        $keys = self::FIELDS[$gateway];
        $hasSecret = $this->settings->get($keys['secret_key']) !== null;

        $data = $request->validate([
            'base_url' => ['required', 'url:http,https', 'max:255'],
            'merchant_id' => ['required', 'string', 'max:100'],
            'secret_key' => [$hasSecret ? 'nullable' : 'required', 'string', 'max:255'],
            'return_url' => ['nullable', 'url:http,https', 'max:255'],
        ], [], [
            'base_url' => strtolower(self::TEXT[$gateway]['base_url']),
            'merchant_id' => 'merchant ID',
            'secret_key' => 'secret key',
            'return_url' => 'return URL',
        ]);

        $data['base_url'] = rtrim($data['base_url'], '/');

        // An empty secret field means "keep the saved one".
        if (blank($data['secret_key'] ?? null)) {
            unset($data['secret_key']);
        }

        $values = [];
        foreach ($data as $field => $value) {
            $values[$keys[$field]] = $value;
        }
        $this->settings->save($values);

        $label = $this->gateways->get($gateway)->label();

        return redirect()->route('okpay.web.settings', ['gateway' => $gateway])
            ->with('success', "{$label} settings saved. The balance on the dashboard shows whether they work.");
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
