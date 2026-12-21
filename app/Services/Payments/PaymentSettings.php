<?php

namespace App\Services\Payments;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;

/**
 * Settings edited in the admin panel (OKPAY and HaoxPay credentials, the API
 * token). A value saved in the panel (settings table) wins; otherwise the
 * value from config (.env) is used. So credentials can change without
 * editing .env or clearing the config cache.
 */
class PaymentSettings
{
    /** Setting key => config path used as the fallback. */
    public const KEYS = [
        // OKPAY (keys kept short: they were the first ones)
        'base_url' => 'okpay.base_url',
        'mch_id' => 'okpay.mch_id',
        'secret_key' => 'okpay.secret_key',
        'return_url' => 'okpay.return_url',
        // HaoxPay
        'haoxpay_base_url' => 'haoxpay.base_url',
        'haoxpay_merchant_id' => 'haoxpay.merchant_id',
        'haoxpay_secret_key' => 'haoxpay.secret_key',
        'haoxpay_return_url' => 'haoxpay.return_url',
        // This app's own API
        'api_token' => 'okpay.api_token',
    ];

    /** @var array<string, string>|null saved values, loaded once per request */
    private ?array $saved = null;

    public function get(string $key): ?string
    {
        $value = $this->saved()[$key] ?? null;

        if ($value === null || $value === '') {
            $value = config($this->configPath($key));
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    /** "panel" when the value comes from the admin panel, "env" when from .env / config, null when unset. */
    public function source(string $key): ?string
    {
        if (($this->saved()[$key] ?? '') !== '') {
            return 'panel';
        }

        return filled(config($this->configPath($key))) ? 'env' : null;
    }

    /** @param  array<string, string|null>  $values */
    public function save(array $values): void
    {
        $this->saved();

        foreach ($values as $key => $value) {
            $this->configPath($key);

            $value = $value === null ? '' : trim((string) $value);
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            $this->saved[$key] = $value;
        }
    }

    private function configPath(string $key): string
    {
        return self::KEYS[$key] ?? throw new \InvalidArgumentException("Unknown setting: {$key}");
    }

    private function saved(): array
    {
        if ($this->saved !== null) {
            return $this->saved;
        }

        $this->saved = [];

        try {
            foreach (Setting::whereIn('key', array_keys(self::KEYS))->get() as $row) {
                try {
                    $this->saved[$row->key] = (string) $row->value;
                } catch (DecryptException) {
                    // APP_KEY changed since this was saved: ignore it and fall back to .env.
                }
            }
        } catch (QueryException) {
            // No database or no settings table yet (before migrations): use .env only.
        }

        return $this->saved;
    }
}
