<?php

namespace App\Services\OkPay;

use App\Services\Payments\IpWhitelist;
use App\Services\Payments\PaymentSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Low-level HTTP client for the OKPAY API. Adds mchId and the signature to
 * every request and returns OKPAY's decoded JSON ({code, msg, data}).
 */
class OkPayClient
{
    private const WRONG_IP = '16';

    public function __construct(
        private ?string $baseUrl,
        private ?string $mchId,
        private ?string $secretKey,
        private int $timeout = 30,
    ) {
    }

    /** Build the client from one account's credentials. */
    public static function fromSettings(PaymentSettings $settings): self
    {
        return new self(
            $settings->get('base_url'),
            $settings->get('mch_id'),
            $settings->get('secret_key'),
            (int) config('okpay.timeout', 30),
        );
    }

    public function mchId(): string
    {
        return (string) $this->mchId;
    }

    public function sign(array $params): string
    {
        return OkPaySigner::sign($params, (string) $this->secretKey);
    }

    public function verify(array $params): bool
    {
        return $this->secretKey !== null && $this->secretKey !== ''
            && OkPaySigner::verify($params, $this->secretKey);
    }

    /** PayIn (collection): returns data.url (cashier page) and data.transaction_Id. */
    public function collect(array $params): array
    {
        return $this->post('/v1/Collect', $params);
    }

    /** PayOut (disbursement): returns data.transaction_Id. */
    public function payout(array $params): array
    {
        return $this->post('/v1/Payout', $params);
    }

    public function queryCollect(string $outTradeNo): array
    {
        return $this->post('/v1/Query/Collect', ['out_trade_no' => $outTradeNo]);
    }

    public function queryPayout(string $outTradeNo): array
    {
        return $this->post('/v1/Query/Payout', ['out_trade_no' => $outTradeNo]);
    }

    public function balance(string $currency): array
    {
        return $this->post('/v1/balance', ['currency' => $currency]);
    }

    public function bankList(string $currency): array
    {
        return $this->post('/v1/PayOut_BankList', ['currency' => $currency]);
    }

    /** India only: ask OKPAY to match a UTR to a payin order. */
    public function utrRepair(string $outTradeNo, string $utr): array
    {
        return $this->post('/v1/UtrRepair', ['out_trade_no' => $outTradeNo, 'utr' => $utr]);
    }

    /**
     * @throws OkPayException when OKPAY is not configured, can't be reached,
     *                        or doesn't answer with JSON.
     */
    public function post(string $path, array $params): array
    {
        $this->ensureConfigured();

        $params = array_filter(
            ['mchId' => $this->mchId] + $params,
            fn ($value) => $value !== null && $value !== ''
        );
        $params['sign'] = $this->sign($params);

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->connectTimeout(10)
                // Call from the server's IPv4, the address in OKPAY's IP whitelist.
                ->withOptions(array_filter(['force_ip_resolve' => config('okpay.ip_version')]))
                ->timeout($this->timeout)
                ->post($this->url($path), $params);
        } catch (ConnectionException $e) {
            throw new OkPayException('Could not reach OKPAY: '.$e->getMessage(), 0, $e);
        }

        $json = $response->json();

        if (! is_array($json) || ! array_key_exists('code', $json)) {
            throw new OkPayException(sprintf(
                'Unexpected OKPAY response (HTTP %d): %s',
                $response->status(),
                Str::limit(trim($response->body()), 200)
            ));
        }

        if ((string) $json['code'] === self::WRONG_IP) {
            $json['msg'] = IpWhitelist::message('OKPAY', (string) ($json['msg'] ?? ''), $response->handlerStats());
        }

        return $json;
    }

    private function url(string $path): string
    {
        $base = rtrim((string) $this->baseUrl, '/');

        if (! preg_match('#^https?://#i', $base)) {
            $base = 'https://'.$base;
        }

        return $base.$path;
    }

    /** @throws OkPayException when base URL, mchId or secret key is missing */
    public function ensureConfigured(): void
    {
        $labels = ['baseUrl' => 'Gateway URL', 'mchId' => 'Merchant ID', 'secretKey' => 'Secret key'];

        foreach ($labels as $prop => $label) {
            if ($this->{$prop} === null || $this->{$prop} === '') {
                throw new OkPayException("OKPAY is not configured: add the {$label} in the admin panel's Settings");
            }
        }
    }
}
