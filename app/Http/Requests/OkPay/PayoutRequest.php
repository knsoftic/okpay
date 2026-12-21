<?php

namespace App\Http\Requests\OkPay;

class PayoutRequest extends OkPayOrderRequest
{
    protected function channelType(): string
    {
        return 'payout';
    }

    protected function fieldRules(): array
    {
        return [
            'money' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'account' => ['nullable', 'string', 'max:64'],
            'userName' => ['nullable', 'string', 'max:100'],
            'bankCode' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:32'],
            'reserve1' => ['nullable', 'string', 'max:100'],
            'reserve2' => ['nullable', 'string', 'max:100'],
        ];
    }
}
