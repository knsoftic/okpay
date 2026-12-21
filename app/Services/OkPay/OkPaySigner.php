<?php

namespace App\Services\OkPay;

/**
 * OKPAY signature algorithm:
 *  1. drop "sign" and every empty value
 *  2. sort the rest by parameter name in ASCII order (case-sensitive)
 *  3. join as key1=value1&key2=value2
 *  4. append "&key=<secret>", MD5 it, lowercase the result
 */
final class OkPaySigner
{
    public static function sign(array $params, string $secret): string
    {
        unset($params['sign']);

        $params = array_filter(
            $params,
            fn ($value) => $value !== null && $value !== '' && ! is_array($value)
        );

        ksort($params, SORT_STRING);

        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = $key.'='.(is_bool($value) ? (int) $value : $value);
        }

        return strtolower(md5(implode('&', $pairs).'&key='.$secret));
    }

    public static function verify(array $params, string $secret): bool
    {
        $given = strtolower(trim((string) ($params['sign'] ?? '')));

        return $given !== '' && hash_equals(self::sign($params, $secret), $given);
    }
}
