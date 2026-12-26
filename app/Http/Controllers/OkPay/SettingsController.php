<?php

namespace App\Http\Controllers\OkPay;

use App\Http\Controllers\Controller;
use App\Rules\AdminPin;
use App\Rules\FreePin;
use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin panel Settings: the main account's gateway credentials, this app's
 * API token, and the admin PIN. The credentials form (rules, texts, callback
 * addresses) is shared with the accounts.
 */
class SettingsController extends Controller
{
    /** Labels and hints that differ per gateway. */
    public const TEXT = [
        Gateways::OKPAY => [
            'base_url' => 'Gateway URL', 'merchant_id' => 'Merchant ID (mchId)',
            'return_hint' => 'Where the customer goes after paying a deposit.',
            'note' => null,
        ],
        Gateways::HAOXPAY => [
            'base_url' => 'API domain', 'merchant_id' => 'Merchant ID (merchantId)',
            'return_hint' => 'Where the customer goes after paying (used for BDT and IDR deposits).',
            'note' => 'The merchant ID and secret key are in the HaoxPay merchant backend: https://merchant.skpay.pro',
        ],
    ];

    public function __construct(private PaymentSettings $settings, private Gateways $gateways)
    {
    }

    /** Validation rules of a credentials form. */
    public static function rules(string $prefix = '', bool $secretRequired = false): array
    {
        return [
            $prefix.'base_url' => ['required', 'url:http,https', 'max:255'],
            $prefix.'merchant_id' => ['required', 'string', 'max:100'],
            $prefix.'secret_key' => [$secretRequired ? 'required' : 'nullable', 'string', 'max:255'],
            $prefix.'return_url' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    /** Field names for the error messages of a credentials form. */
    public static function names(string $gateway, string $prefix = ''): array
    {
        $label = app(Gateways::class)->labels()[$gateway];

        return [
            $prefix.'base_url' => $label.' '.self::TEXT[$gateway]['base_url'],
            $prefix.'merchant_id' => $label.' merchant ID',
            $prefix.'secret_key' => $label.' secret key',
            $prefix.'return_url' => $label.' return URL',
        ];
    }

    /** Addresses the gateway sends payment results to (the same for every account). */
    public static function callbacks(string $gateway): array
    {
        return [
            'Pay in' => config("{$gateway}.payin_notify_url") ?: route("{$gateway}.callback.payin"),
            'Pay out' => config("{$gateway}.payout_notify_url") ?: route("{$gateway}.callback.payout"),
        ];
    }

    public function edit(Request $request): View
    {
        $gateway = array_key_exists((string) $request->query('gateway'), self::TEXT) ? $request->query('gateway') : Gateways::OKPAY;

        return view('okpay.settings', [
            'gatewayLabels' => $this->gateways->labels(),
            'gateway' => $gateway,
            'label' => $this->gateways->labels()[$gateway],
            'text' => self::TEXT[$gateway],
            'values' => $this->settings->forForm($gateway),
            'apiToken' => $this->settings->get('api_token'),
            'callbacks' => self::callbacks($gateway),
            'serverIp' => request()->server('SERVER_ADDR'),
        ]);
    }

    public function update(Request $request, string $gateway): RedirectResponse
    {
        $data = $request->validate(
            self::rules(secretRequired: $this->settings->forForm($gateway)['secret_hint'] === null), [], self::names($gateway)
        );
        $this->settings->saveGateway($gateway, $data);

        return redirect()->route('okpay.web.settings', ['gateway' => $gateway])
            ->with('success', "{$this->gateways->labels()[$gateway]} settings saved. The balance on the overview shows whether they work.");
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_pin' => ['required', 'current_password'],
            'pin' => ['required', 'confirmed', new AdminPin, new FreePin($request->user()->id)],
        ], [
            'current_pin.current_password' => 'The current PIN is wrong.',
        ]);

        $request->user()->setPin($data['pin'])->save();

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
