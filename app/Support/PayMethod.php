<?php

namespace App\Support;

/** Readable names for the gateways' pay type codes: "PKR_EasypaisaQR" => "Easypaisa QR". */
class PayMethod
{
    private const NAMES = [
        'JAZZCASH' => 'JazzCash', 'Jazzcash' => 'JazzCash', 'JazzcashQR' => 'JazzCash QR', 'JC_QR' => 'JazzCash QR',
        'EASYPAISA' => 'Easypaisa', 'EasypaisaQR' => 'Easypaisa QR', 'EP_QR' => 'Easypaisa QR',
        'BKASH' => 'bKash', 'NAGAD' => 'Nagad', 'ROCKET' => 'Rocket', 'GCASHQR' => 'GCash QR', 'Gcash' => 'GCash',
        'UPI_INTENT' => 'UPI app', 'CASHIER' => 'Payment page', 'BANK' => 'Bank account', 'Bank' => 'Bank account',
        'IMPS' => 'Bank account (IMPS)', 'BANK_QR' => 'Bank QR', 'VN_BANKAPI' => 'Bank', 'TRANSFER' => 'Bank transfer',
        'NATIVE' => 'Bank or wallet', 'WALLET' => 'Wallet', 'MOMO' => 'MoMo', 'VN_MOMO' => 'MoMo (VN)', 'ZALO' => 'ZaloPay',
        'VTPAY' => 'Viettel Pay', 'VN_PAY' => 'VNPay', 'MANDIRI' => 'Mandiri', 'PERMATA' => 'Permata',
    ];

    public static function label(string $code): string
    {
        $short = preg_replace('/^(PKR|BDT|PHP|INR|IDR|VND)_/', '', $code);

        return self::NAMES[$short] ?? str_replace('_', ' ', $short);
    }
}
