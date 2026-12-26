<?php

namespace App\Services\Payments;

use App\Models\AccountSetting;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;

/**
 * Gateway credentials, saved from the admin panel.
 *
 * Main account (the admin's own): `settings` table, and a value that was never
 * saved there comes from config (.env). So credentials can change without
 * editing .env or clearing the config cache.
 *
 * An account created by the admin: `account_settings` only. It never falls
 * back to .env or to the main account, so an account without credentials
 * can't move the main account's money.
 */
class PaymentSettings
{
    /** Setting key => config path used as the main account's fallback. */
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
        // This app's own API (main account only)
        'api_token' => 'okpay.api_token',
    ];

    /** Form field => setting key, per gateway. */
    public const FIELDS = [
        Gateways::OKPAY => [
            'base_url' => 'base_url', 'merchant_id' => 'mch_id', 'secret_key' => 'secret_key', 'return_url' => 'return_url',
        ],
        Gateways::HAOXPAY => [
            'base_url' => 'haoxpay_base_url', 'merchant_id' => 'haoxpay_merchant_id',
            'secret_key' => 'haoxpay_secret_key', 'return_url' => 'haoxpay_return_url',
        ],
    ];

    /** @var array<string, string>|null saved values, loaded once */
    private ?array $saved = null;

    /** @param  int|null  $accountId  null = the main account */
    public function __construct(private ?int $accountId = null)
    {
    }

    public static function forAccount(?int $accountId): self
    {
        return $accountId === null ? app(self::class) : new self($accountId);
    }

    public function accountId(): ?int
    {
        return $this->accountId;
    }

    public function get(string $key): ?string
    {
        $value = $this->saved()[$key] ?? null;

        if (($value === null || $value === '') && $this->accountId === null) {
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

        return $this->accountId === null && filled(config($this->configPath($key))) ? 'env' : null;
    }

    /** Are the gateway's URL, merchant ID and secret key all there? */
    public function hasGateway(string $gateway): bool
    {
        $keys = self::FIELDS[$gateway];

        return $this->get($keys['base_url']) !== null
            && $this->get($keys['merchant_id']) !== null
            && $this->get($keys['secret_key']) !== null;
    }

    /** What a credentials form shows; of the secret key only its last characters. */
    public function forForm(string $gateway): array
    {
        $keys = self::FIELDS[$gateway];
        $secret = (string) $this->get($keys['secret_key']);

        return [
            'base_url' => $this->get($keys['base_url']),
            'merchant_id' => $this->get($keys['merchant_id']),
            'return_url' => $this->get($keys['return_url']),
            'secret_hint' => $secret === '' ? null : '••••'.substr($secret, -4),
            'sources' => array_map(fn (string $key) => $this->source($key), $keys),
        ];
    }

    /** Save a credentials form. An empty secret key keeps the saved one. */
    public function saveGateway(string $gateway, array $data): void
    {
        if (blank($data['secret_key'] ?? null)) {
            unset($data['secret_key']);
        }
        $data['base_url'] = rtrim((string) $data['base_url'], '/');

        $values = [];
        foreach (self::FIELDS[$gateway] as $field => $key) {
            if (array_key_exists($field, $data)) {
                $values[$key] = $data[$field];
            }
        }
        $this->save($values);
    }

    /** @param  array<string, string|null>  $values */
    public function save(array $values): void
    {
        $this->saved();

        foreach ($values as $key => $value) {
            $this->configPath($key);

            $value = $value === null ? '' : trim((string) $value);
            $this->accountId === null
                ? Setting::updateOrCreate(['key' => $key], ['value' => $value])
                : AccountSetting::updateOrCreate(['user_id' => $this->accountId, 'key' => $key], ['value' => $value]);
            $this->saved[$key] = $value;
        }
    }

    private function configPath(string $key): string
    {
        return self::KEYS[$key] ?? throw new \InvalidArgumentException("Unknown setting: {$key}");
    }

    private function rows(): Builder
    {
        return $this->accountId === null
            ? Setting::query()
            : AccountSetting::query()->where('user_id', $this->accountId);
    }

    private function saved(): array
    {
        if ($this->saved !== null) {
            return $this->saved;
        }

        $this->saved = [];

        try {
            foreach ($this->rows()->whereIn('key', array_keys(self::KEYS))->get() as $row) {
                try {
                    $this->saved[$row->key] = (string) $row->value;
                } catch (DecryptException) {
                    // APP_KEY changed since this was saved: treat it as not set.
                }
            }
        } catch (QueryException) {
            // No database or no settings table yet (before migrations): use .env only.
        }

        return $this->saved;
    }
}
