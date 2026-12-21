<?php

namespace App\Services\Payments;

use App\Models\OkpayOrder;
use App\Services\HaoxPay\HaoxPayService;
use App\Services\OkPay\OkPayService;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** The payment gateways this app can use, by name. */
class Gateways
{
    public const OKPAY = 'okpay';

    public const HAOXPAY = 'haoxpay';

    /** name => service class */
    private const CLASSES = [
        self::OKPAY => OkPayService::class,
        self::HAOXPAY => HaoxPayService::class,
    ];

    public function __construct(private Container $app)
    {
    }

    /** @return array<string, string> name => label, e.g. ['okpay' => 'OKPAY'] */
    public function labels(): array
    {
        return collect(array_keys(self::CLASSES))
            ->mapWithKeys(fn (string $name) => [$name => $this->get($name)->label()])
            ->all();
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys(self::CLASSES);
    }

    public function get(string $name): PaymentGateway
    {
        $class = self::CLASSES[$name] ?? throw new InvalidArgumentException("Unknown payment gateway: {$name}");

        return $this->app->make($class);
    }

    public function for(OkpayOrder $order): PaymentGateway
    {
        return $this->get($order->gateway ?: self::OKPAY);
    }
}
