<?php

namespace App\Services\Payments;

/** Gateways only say "wrong ip address". This names the IP that has to be whitelisted. */
final class IpWhitelist
{
    /**
     * @param  string  $said  the gateway's own message
     * @param  array  $stats  the request's transfer stats; "local_ip" is the address it left from
     */
    public static function message(string $gateway, string $said, array $stats): string
    {
        preg_match('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', $said, $named);

        // Behind a router (a laptop) local_ip is private: the gateway sees another one, so name none.
        $ip = collect([$named[0] ?? null, $stats['local_ip'] ?? null])->first(
            fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
        );

        return ($ip ? "IP {$ip}" : "This server's IP")
            ." is not whitelisted at {$gateway}. Add it to the IP whitelist of this {$gateway} merchant account."
            .($said !== '' ? " ({$gateway} said: {$said})" : '');
    }
}
