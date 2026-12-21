<?php

namespace App\Http\Requests\OkPay;

class PayinRequest extends OkPayOrderRequest
{
    protected function channelType(): string
    {
        return 'payin';
    }

    protected function fieldRules(): array
    {
        return [
            'money' => ['required', 'integer', 'min:1'], // OKPAY: payin amount has no decimals
            'returnUrl' => ['nullable', 'url', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'reserve1' => ['nullable', 'string', 'max:100'],
            'reserve2' => ['nullable', 'string', 'max:100'],
            'reserve3' => ['nullable', 'string', 'max:100'],
            'realname' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
        ];
    }
}
