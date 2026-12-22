<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HaoxPay credentials
    |--------------------------------------------------------------------------
    |
    | Normally added in the admin panel (Settings > HaoxPay); these .env
    | values are only the fallback. Merchant backend: https://merchant.skpay.pro
    |
    */

    'base_url' => env('HAOXPAY_BASE_URL', 'https://payment.skpay.pro'),
    'merchant_id' => env('HAOXPAY_MERCHANT_ID'),
    'secret_key' => env('HAOXPAY_SECRET_KEY'),
    'return_url' => env('HAOXPAY_RETURN_URL'),
    'timeout' => (int) env('HAOXPAY_TIMEOUT', 30),
    // Call HaoxPay over IPv4 ("v4"), so it sees the IP you whitelisted. "v6" or empty to change.
    'ip_version' => env('HAOXPAY_IP_VERSION', 'v4'),

    // Leave empty to use this app's routes: /api/haoxpay/callback/payin and /payout.
    'payin_notify_url' => env('HAOXPAY_PAYIN_NOTIFY_URL'),
    'payout_notify_url' => env('HAOXPAY_PAYOUT_NOTIFY_URL'),

    /*
    |--------------------------------------------------------------------------
    | Amount units
    |--------------------------------------------------------------------------
    |
    | HaoxPay amounts are whole numbers in the currency's smallest unit. Our
    | orders keep normal amounts, so 500.00 PKR is sent as 50000, while IDR
    | and VND have no smaller unit (100000 IDR is sent as 100000).
    |
    */

    'minor_units' => [
        'INR' => 100,
        'BDT' => 100,
        'PKR' => 100,
        'PHP' => 100,
        'IDR' => 1,
        'VND' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Channels: currency => payMethodCode => our fields that become required
    |--------------------------------------------------------------------------
    |
    | From the HaoxPay docs. Which methods are switched on for your account is
    | shown in the merchant backend (merchant info page). Codes are sent with
    | exactly this spelling. Our field names map to HaoxPay's like this:
    | account => bankAccount (accountData for INR UPI), bankCode => bankCode
    | (IFSC for INR IMPS), userName => payeeName, phone => payeePhone.
    |
    */

    'channels' => [
        'payin' => [
            // India: cashier page only, no payMethodCode is sent.
            'INR' => ['CASHIER' => []],
            'BDT' => ['BDT_BKASH' => [], 'BDT_NAGAD' => [], 'BDT_ROCKET' => []],
            'PKR' => ['PKR_Easypaisa' => [], 'PKR_Jazzcash' => [], 'PKR_EasypaisaQR' => [], 'PKR_JazzcashQR' => []],
            'PHP' => ['PHP_Gcash' => [], 'PHP_Maya' => []],
            'IDR' => ['BNI' => [], 'BRI' => [], 'MANDIRI' => [], 'PERMATA' => [], 'QRIS' => []],
            'VND' => [
                'BANK_QR' => [], 'MOMO' => [], 'ZALO' => [], 'VTPAY' => [],
                'VN_BANKAPI' => [], 'VN_MOMO' => [], 'VN_PAY' => [],
            ],
        ],
        'payout' => [
            // UPI: account = UPI id (name@bank). IMPS: account = bank account, bankCode = IFSC.
            // userName: English letters and spaces, 3-50 characters.
            'INR' => [
                'UPI' => ['account', 'userName'],
                'IMPS' => ['account', 'bankCode', 'userName'],
            ],
            // account = wallet phone number. Minimum 500 BDT.
            'BDT' => ['BDT_BKASH' => ['account'], 'BDT_NAGAD' => ['account'], 'BDT_ROCKET' => ['account']],
            // Wallets: account = phone, bankCode is filled in (see wallet_bank_codes).
            // Bank: bankCode such as MEEZAN_BANK, HABIB_BANK_LIMITED (docs appendix).
            'PKR' => ['PKR_Easypaisa' => ['account'], 'PKR_Jazzcash' => ['account'], 'PKR_Bank' => ['account', 'bankCode']],
            // Wallets: account = 11-digit phone starting 09. Bank: bankCode from the docs appendix (GRABPAY too).
            'PHP' => ['PHP_Gcash' => ['account'], 'PHP_Maya' => ['account'], 'PHP_Bank' => ['account', 'bankCode']],
            // BANK: bankCode such as BRI, BCA. WALLET: bankCode OVO, DANA, GOPAY, SHOPEEPAY, LINKAJA.
            'IDR' => ['BANK' => ['account', 'bankCode'], 'WALLET' => ['account', 'bankCode']],
            // bankCode such as VIETCOMBANK, BIDV, MB (docs appendix).
            'VND' => [
                'BANK_QR' => ['account', 'bankCode'], 'MOMO' => ['account', 'bankCode'], 'ZALO' => ['account', 'bankCode'],
                'VTPAY' => ['account', 'bankCode'], 'VN_BANKAPI' => ['account', 'bankCode'],
                'VN_MOMO' => ['account', 'bankCode'], 'VN_PAY' => ['account', 'bankCode'],
            ],
        ],
    ],

    /** Payout wallet methods whose bankCode is fixed, so it doesn't have to be typed. */
    'wallet_bank_codes' => [
        'PKR' => ['PKR_Easypaisa' => 'EASYPAISA', 'PKR_Jazzcash' => 'JAZZCASH'],
        'PHP' => ['PHP_Gcash' => 'GCASH', 'PHP_Maya' => 'MAYA'],
    ],

    /**
     * Payout bank codes, bankCode => bank name, from the docs appendix
     * (https://haoxpay.mintlify.site/pkr/appendix). The dashboard shows
     * them as a dropdown instead of a text box.
     */
    'bank_codes' => [
        'PKR' => [
            'EASYPAISA' => 'Easypaisa Wallet',
            'JAZZCASH' => 'JazzCash Wallet',
            'ALLIED_BANK_LIMITED' => 'Allied Bank Limited',
            'ASKARI_BANK_LIMITED' => 'Askari Bank Limited',
            'BANK_AL_HABIB_LIMITED' => 'Bank AL Habib Limited',
            'BANK_ALFALAH_LIMITED' => 'Bank Alfalah Limited',
            'BANK_ISLAMI_PAKISTAN_LIMITED' => 'Bank Islami Pakistan Limited',
            'FAYSAL_BANK_LIMITED' => 'Faysal Bank Limited',
            'FINCA_MICRO_FINANCE_BANK' => 'FINCA Micro Finance Bank',
            'HABIB_BANK_LIMITED' => 'Habib Bank Limited',
            'HABIB_METROPOLITAN_BANK_LIMITED' => 'Habib Metropolitan Bank Limited',
            'JS_BANK_LIMITED' => 'JS Bank Limited',
            'MCB_BANK_LIMITED' => 'MCB Bank Limited',
            'MCB_ISLAMIC' => 'MCB Islamic Bank Limited',
            'MEEZAN_BANK' => 'Meezan Bank Limited',
            'SONERI_BANK_LIMITED' => 'Soneri Bank Limited',
            'THE_BANK_OF_PUNJAB' => 'The Bank of Punjab',
            'UNITED_BANK_LIMITED' => 'United Bank Limited',
        ],
    ],

];
