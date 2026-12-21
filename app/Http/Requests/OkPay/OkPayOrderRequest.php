<?php

namespace App\Http\Requests\OkPay;

use App\Services\Payments\Gateways;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a payin/payout request for the chosen gateway (default "okpay")
 * against that gateway's channels: the currency and pay_type must exist,
 * the channel's extra fields become required, and money follows the
 * gateway's rules for that currency.
 */
abstract class OkPayOrderRequest extends FormRequest
{
    /** "payin" or "payout" */
    abstract protected function channelType(): string;

    /** Rules for the optional fields this order type accepts. */
    abstract protected function fieldRules(): array;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $gatewayName = strtolower(trim((string) $this->input('gateway'))) ?: Gateways::OKPAY;
        $currency = strtoupper(trim((string) $this->input('currency')));
        $payType = trim((string) $this->input('pay_type'));

        // Accept any letter case, then use the gateway's own spelling
        // (HaoxPay's codes such as "PKR_Easypaisa" are case-sensitive).
        $gateway = $this->gateway($gatewayName);
        foreach (array_keys($gateway?->channels()[$this->channelType()][$currency] ?? []) as $known) {
            if (strcasecmp($known, $payType) === 0) {
                $payType = $known;
                break;
            }
        }

        $this->merge(['gateway' => $gatewayName, 'currency' => $currency, 'pay_type' => $payType]);
    }

    public function rules(): array
    {
        $gateway = $this->gateway((string) $this->input('gateway'));
        $channels = $gateway?->channels()[$this->channelType()] ?? [];
        $payTypes = $channels[$this->input('currency')] ?? [];
        $required = $payTypes[$this->input('pay_type')] ?? [];
        $moneyRules = $gateway?->moneyRules($this->channelType(), $this->input('currency')) ?? ['numeric'];

        $rules = [
            'gateway' => ['required', Rule::in(app(Gateways::class)->names())],
            'currency' => ['required', Rule::in(array_keys($channels))],
            'pay_type' => ['required', Rule::in(array_keys($payTypes))],
            'money' => array_merge(['required'], $moneyRules),
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'attach' => ['nullable', 'string', 'max:255'],
        ] + $this->fieldRules();

        foreach ($required as $field) {
            $rules[$field] = array_merge(
                ['required'],
                array_values(array_diff($rules[$field] ?? ['string'], ['nullable']))
            );
        }

        return $rules;
    }

    private function gateway(string $name): ?PaymentGateway
    {
        $gateways = app(Gateways::class);

        return in_array($name, $gateways->names(), true) ? $gateways->get($name) : null;
    }
}
