<?php

namespace App\Services\HaoxPay;

use App\Services\Payments\IpWhitelist;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Low-level HTTP client for the HaoxPay API (JSON). Adds merchantId,
 * timestamp and the signature to every request and returns HaoxPay's
 * decoded answer ({code, msg, data}; code "200" means success).
 */
class HaoxPayClient
{
    private const WRONG_IP = '-6';

    public function __construct(
        private ?string $baseUrl,
        private ?string $merchantId,
        private ?string $secretKey,
        private int $timeout = 30,
    ) {
    }

    /** Build the client from one account's credentials. */
    public static function fromSettings(PaymentSettings $settings): self
    {
        return new self(
            $settings->get('haoxpay_base_url'),
            $settings->get('haoxpay_merchant_id'),
            $settings->get('haoxpay_secret_key'),
            (int) config('haoxpay.timeout', 30),
        );
    }

    public function merchantId(): string
    {
        return (string) $this->merchantId;
    }

    public function verify(array $params): bool
    {
        return HaoxPaySigner::verify($params, (string) $this->secretKey);
    }

    public function createPayin(string $currency, array $params): array
    {
        return $this->post($this->path($currency, 'payin/create'), $params);
    }

    public function createPayout(string $currency, array $params): array
    {
        return $this->post($this->path($currency, 'payout/create'), $params);
    }

    public function payinStatus(string $currency, string $referenceId): array
    {
        return $this->post($this->path($currency, 'payin/status'), ['referenceId' => $referenceId]);
    }

    public function payoutStatus(string $currency, string $referenceId): array
    {
        return $this->post($this->path($currency, 'payout/status'), ['referenceId' => $referenceId]);
    }

    public function balance(string $currency): array
    {
        return $this->post($this->path($currency, 'payout/balance'), []);
    }

    /** INR and PKR: send the payment reference (UTR) of a paid but not credited payin. */
    public function submitTransactionId(string $currency, string $referenceId, string $transactionId): array
    {
        return $this->post($this->path($currency, 'payin/submitTransactionId'), [
            'referenceId' => $referenceId,
            'transactionId' => $transactionId,
        ]);
    }

    /**
     * @throws HaoxPayException when HaoxPay is not configured, can't be
     *                          reached, or doesn't answer with JSON.
     */
    public function post(string $path, array $params): array
    {
        $this->ensureConfigured();

        $merchantId = ctype_digit((string) $this->merchantId) ? (int) $this->merchantId : $this->merchantId;

        $params = array_filter(
            ['merchantId' => $merchantId, 'timestamp' => (int) floor(microtime(true) * 1000)] + $params,
            fn ($value) => $value !== null && $value !== ''
        );
        $params['sign'] = HaoxPaySigner::sign($params, (string) $this->secretKey);

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->connectTimeout(10)
                // HaoxPay checks the caller's IP against your whitelist, which normally
                // holds the server's IPv4. Without this, a server with IPv6 calls from
                // its IPv6 address and gets "wrong ip address".
                ->withOptions(array_filter(['force_ip_resolve' => config('haoxpay.ip_version')]))
                ->timeout($this->timeout)
                ->post($this->url($path), $params);
        } catch (ConnectionException $e) {
            throw new HaoxPayException('Could not reach HaoxPay: '.$e->getMessage(), 0, $e);
        }

        $json = $response->json();

        if (! is_array($json) || ! array_key_exists('code', $json)) {
            throw new HaoxPayException(sprintf(
                'Unexpected HaoxPay response (HTTP %d): %s',
                $response->status(),
                Str::limit($response->body(), 300)
            ));
        }

        $json['code'] = (string) $json['code'];

        if ($json['code'] === self::WRONG_IP) {
            $json['msg'] = IpWhitelist::message('HaoxPay', (string) ($json['msg'] ?? ''), $response->handlerStats());
        }

        return $json;
    }

    public function ensureConfigured(): void
    {
        $labels = ['baseUrl' => 'API domain', 'merchantId' => 'Merchant ID', 'secretKey' => 'Secret key'];

        foreach ($labels as $prop => $label) {
            if ($this->{$prop} === null || $this->{$prop} === '') {
                throw new HaoxPayException("HaoxPay is not configured: add the {$label} in the admin panel's Settings");
            }
        }
    }

    private function path(string $currency, string $action): string
    {
        return '/api/'.strtolower($currency).'/'.$action;
    }

    private function url(string $path): string
    {
        $base = rtrim((string) $this->baseUrl, '/');

        if (! preg_match('#^https?://#i', $base)) {
            $base = 'https://'.$base;
        }

        return $base.$path;
    }
}
