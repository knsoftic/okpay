<?php

namespace App\Services\Payments;

use App\Models\OkpayOrder;

/**
 * One payment gateway (OKPAY, HaoxPay). Orders of every gateway are saved in
 * okpay_orders with their `gateway` name; amounts there are in normal units
 * (e.g. 500.00 PKR), whatever the gateway uses on the wire.
 */
interface PaymentGateway
{
    /** Machine name stored on orders: "okpay", "haoxpay". */
    public function name(): string;

    public function label(): string;

    /** [payin|payout][CURRENCY][PAY_TYPE] => our field names that become required */
    public function channels(): array;

    /** Validation rules for `money` of a payin/payout in this currency. */
    public function moneyRules(string $type, ?string $currency): array;

    /** @throws PaymentException when the gateway's credentials are missing */
    public function ensureConfigured(): void;

    /** @throws PaymentException when not configured (nothing is saved or sent) */
    public function createPayin(array $input, ?int $userId = null): OkpayOrder;

    /** @throws PaymentException when not configured (nothing is saved or sent) */
    public function createPayout(array $input, ?int $userId = null): OkpayOrder;

    /** Ask the gateway for the order's status and apply it. @throws PaymentException */
    public function refresh(OkpayOrder $order): OkpayOrder;

    /** Available balance in normal units, e.g. "1234.50". @throws PaymentException */
    public function balance(string $currency): string;

    /** @return list<string> currencies in which submitUtr() works */
    public function utrCurrencies(): array;

    /**
     * Send the customer's payment reference (UTR) for a payin that was paid
     * but not credited. @return array{ok: bool, message: string} @throws PaymentException
     */
    public function submitUtr(OkpayOrder $order, string $utr): array;

    /** Check and apply a callback. True = answer success; false makes the gateway retry. */
    public function handleCallback(string $type, array $params): bool;

    /** Did the gateway accept the order when it was created? */
    public function accepted(OkpayOrder $order): bool;
}
