<?php

namespace App\Services\OkPay;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;

/**
 * OKPAY settings: a value saved in the admin panel (settings table) wins,
 * otherwise the value from config/okpay.php (.env) is used. So the panel can
 * change credentials without editing .env or clearing the config cache.
 */
class OkPaySettings
{
    /** Settings the admin panel may change. */
    public const KEYS = ['base_url', 'mch_id', 'secret_key', 'return_url', 'api_token'];

    /** @var array<string, string>|null saved values, loaded once per request */
    private ?array $saved = null;

    public function get(string $key): ?string
    {
        $value = $this->saved()[$key] ?? null;

        if ($value === null || $value === '') {
            $value = config("okpay.{$key}");
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    /** "panel" when the value comes from the admin panel, "env" when from .env, null when unset. */
    public function source(string $key): ?string
    {
        if (($this->saved()[$key] ?? '') !== '') {
            return 'panel';
        }

        return filled(config("okpay.{$key}")) ? 'env' : null;
    }

    /** @param  array<string, string|null>  $values */
    public function save(array $values): void
    {
        $this->saved();

        foreach ($values as $key => $value) {
            if (! in_array($key, self::KEYS, true)) {
                throw new \InvalidArgumentException("Unknown OKPAY setting: {$key}");
            }

            $value = $value === null ? '' : trim((string) $value);
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            $this->saved[$key] = $value;
        }
    }

    private function saved(): array
    {
        if ($this->saved !== null) {
            return $this->saved;
        }

        $this->saved = [];

        try {
            foreach (Setting::whereIn('key', self::KEYS)->get() as $row) {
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
