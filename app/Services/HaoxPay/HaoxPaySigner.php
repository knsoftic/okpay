<?php

namespace App\Services\HaoxPay;

/**
 * HaoxPay signature: every non-empty field except `sign`, sorted by name,
 * joined as name=value&..., then "&key=<secret>", MD5, UPPERCASE.
 * Values are used as they are (no URL encoding).
 */
class HaoxPaySigner
{
    public static function sign(array $params, string $secretKey): string
    {
        return strtoupper(md5(self::signString($params, $secretKey)));
    }

    public static function verify(array $params, string $secretKey): bool
    {
        $given = $params['sign'] ?? null;

        return is_string($given) && $given !== '' && $secretKey !== ''
            && hash_equals(self::sign($params, $secretKey), strtoupper($given));
    }

    public static function signString(array $params, string $secretKey): string
    {
        unset($params['sign']);
        ksort($params, SORT_STRING);

        $pairs = [];
        foreach ($params as $name => $value) {
            if ($value === null || is_array($value)) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $value = (string) $value;
            if (trim($value) === '') {
                continue; // HaoxPay skips null and blank values
            }
            $pairs[] = $name.'='.$value;
        }

        $pairs[] = 'key='.$secretKey;

        return implode('&', $pairs);
    }
}
