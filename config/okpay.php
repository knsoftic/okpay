<?php

return [

    /*
    |--------------------------------------------------------------------------
    | OKPAY credentials
    |--------------------------------------------------------------------------
    |
    | base_url   : the gateway host OKPAY gives you, e.g. https://sandbox.wpay.one
    | mch_id     : your merchant id (mchId)
    | secret_key : your private key, used for the MD5 signature
    |
    */

    'base_url' => env('OKPAY_BASE_URL'),
    'mch_id' => env('OKPAY_MCH_ID'),
    'secret_key' => env('OKPAY_SECRET_KEY'),
    'timeout' => (int) env('OKPAY_TIMEOUT', 30),
    // Call OKPAY over IPv4 ("v4"), so it sees the IP you whitelisted. "v6" or empty to change.
    'ip_version' => env('OKPAY_IP_VERSION', 'v4'),

    /*
    |--------------------------------------------------------------------------
    | Callback (notify) and return URLs
    |--------------------------------------------------------------------------
    |
    | Leave the notify URLs empty to use this app's own callback routes
    | (/api/okpay/callback/payin and /api/okpay/callback/payout). OKPAY must be
    | able to reach them from the internet, so APP_URL has to be public.
    |
    */

    'payin_notify_url' => env('OKPAY_PAYIN_NOTIFY_URL'),
    'payout_notify_url' => env('OKPAY_PAYOUT_NOTIFY_URL'),
    'return_url' => env('OKPAY_RETURN_URL'),

    /*
    |--------------------------------------------------------------------------
    | API token
    |--------------------------------------------------------------------------
    |
    | Bearer token required by this app's own /api/okpay endpoints (create
    | payin/payout, balance, ...). Callbacks don't use it: they are checked
    | by OKPAY's signature instead. If empty, those endpoints are disabled.
    |
    */

    'api_token' => env('OKPAY_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Channels: currency => pay_type => extra required fields
    |--------------------------------------------------------------------------
    |
    | Taken from the OKPAY API documentation. Field names are OKPAY's own.
    |
    */

    'channels' => [

        'payin' => [
            // India: UPI (redirect) or UPI_INTENT (native, needs a real phone)
            'INR' => [
                'UPI' => [],
                'UPI_INTENT' => ['phone'],
            ],
            // Pakistan: cashier mode
            'PKR' => [
                'JAZZCASH' => [],
                'EASYPAISA' => [],
                'JC_QR' => [],
                'EP_QR' => [],
            ],
            // Philippines: GCash QR (native)
            'PHP' => [
                'GCASHQR' => [],
            ],
            // Bangladesh
            'BDT' => [
                'BKASH' => [],
                'NAGAD' => [],
            ],
            // Türkiye: reserve1 = bank code, reserve2 = first name,
            // reserve3 = last name, realname = username
            'TRY' => [
                'BANK' => ['reserve1', 'reserve2', 'reserve3', 'realname', 'email', 'phone'],
            ],
            // Korea: reserve1 = first name, reserve2 = last name
            'KRW' => [
                'TRANSFER' => ['reserve1', 'reserve2'],
            ],
        ],

        'payout' => [
            // India: reserve1 = IFSC
            'INR' => [
                'BANK' => ['account', 'userName', 'reserve1'],
            ],
            // Pakistan: wallet, or bank card (bankCode from the merchant backend)
            'PKR' => [
                'JAZZCASH' => ['account', 'userName'],
                'EASYPAISA' => ['account', 'userName'],
                'BANK' => ['account', 'userName', 'bankCode', 'phone'],
            ],
            // Philippines: reserve1 = bank code
            'PHP' => [
                'NATIVE' => ['account', 'userName', 'reserve1'],
            ],
            // Bangladesh
            'BDT' => [
                'BKASH' => ['account', 'userName'],
                'NAGAD' => ['account', 'userName'],
            ],
            // Türkiye: account = IBAN, reserve1 = first name, reserve2 = last name
            'TRY' => [
                'BANK' => ['account', 'userName', 'bankCode', 'reserve1', 'reserve2'],
            ],
            // Korea: reserve1 = first name, reserve2 = last name
            'KRW' => [
                'TRANSFER' => ['account', 'userName', 'bankCode', 'reserve1', 'reserve2'],
            ],
        ],

    ],

];
