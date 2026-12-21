<?php

namespace App\Http\Requests\OkPay;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a payin/payout request against config('okpay.channels'):
 * the currency and pay_type must exist, and the channel's extra fields
 * become required.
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
        $this->merge([
            'currency' => strtoupper(trim((string) $this->input('currency'))),
            'pay_type' => strtoupper(trim((string) $this->input('pay_type'))),
        ]);
    }

    public function rules(): array
    {
        $channels = config('okpay.channels.'.$this->channelType(), []);
        $payTypes = $channels[$this->input('currency')] ?? [];
        $required = $payTypes[$this->input('pay_type')] ?? [];

        $rules = [
            'currency' => ['required', Rule::in(array_keys($channels))],
            'pay_type' => ['required', Rule::in(array_keys($payTypes))],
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
}
