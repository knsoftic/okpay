<?php

namespace App\Services\Payments;

use App\Models\OkpayOrder;
use App\Services\HaoxPay\HaoxPayClient;
use App\Services\HaoxPay\HaoxPayService;
use App\Services\OkPay\OkPayClient;
use App\Services\OkPay\OkPayService;
use InvalidArgumentException;

/** The payment gateways this app can use, by name, with one account's credentials. */
class Gateways
{
    public const OKPAY = 'okpay';

    public const HAOXPAY = 'haoxpay';

    private const LABELS = [
        self::OKPAY => 'OKPAY',
        self::HAOXPAY => 'HaoxPay',
    ];

    /** @return array<string, string> name => label, e.g. ['okpay' => 'OKPAY'] */
    public function labels(): array
    {
        return self::LABELS;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys(self::LABELS);
    }

    /** @param  int|null  $accountId  whose credentials to use; null = the main account */
    public function get(string $name, ?int $accountId = null): PaymentGateway
    {
        $settings = PaymentSettings::forAccount($accountId);

        return match ($name) {
            self::OKPAY => new OkPayService(OkPayClient::fromSettings($settings), $settings),
            self::HAOXPAY => new HaoxPayService(HaoxPayClient::fromSettings($settings), $settings),
            default => throw new InvalidArgumentException("Unknown payment gateway: {$name}"),
        };
    }

    /** The order's gateway, with the credentials of the account that made the order. */
    public function for(OkpayOrder $order): PaymentGateway
    {
        return $this->get($order->gateway ?: self::OKPAY, $order->account_id);
    }

    /**
     * The gateway that must check a callback for this order number: the one of
     * the account that made the order. Nothing in the callback is trusted yet;
     * its signature is then checked with that account's secret key.
     */
    public function forCallback(string $name, string $type, mixed $orderNumber): PaymentGateway
    {
        $order = is_scalar($orderNumber)
            ? OkpayOrder::where(['gateway' => $name, 'type' => $type, 'out_trade_no' => trim((string) $orderNumber)])->first()
            : null;

        return $this->get($name, $order?->account_id);
    }
}
