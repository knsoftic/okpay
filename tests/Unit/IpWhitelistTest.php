<?php

namespace Tests\Unit;

use App\Services\Payments\IpWhitelist;
use PHPUnit\Framework\TestCase;

class IpWhitelistTest extends TestCase
{
    public function test_it_names_the_ip_the_request_left_from(): void
    {
        $this->assertSame(
            'IP 187.77.138.214 is not whitelisted at HaoxPay. Add it to the IP whitelist of this HaoxPay merchant account. (HaoxPay said: wrong ip address)',
            IpWhitelist::message('HaoxPay', 'wrong ip address', ['local_ip' => '187.77.138.214'])
        );
        $this->assertStringStartsWith('IP 2a02:4780:5e:a533::1 is not', IpWhitelist::message('OKPAY', 'IP error', ['local_ip' => '2a02:4780:5e:a533::1']));
    }

    public function test_an_ip_named_by_the_gateway_wins(): void
    {
        $this->assertStringStartsWith('IP 8.8.4.4 is not', IpWhitelist::message('OKPAY', 'IP error: 8.8.4.4', ['local_ip' => '187.77.138.214']));
    }

    public function test_a_private_or_unknown_ip_is_not_named(): void
    {
        $this->assertStringStartsWith("This server's IP is not", IpWhitelist::message('OKPAY', 'IP error', ['local_ip' => '192.168.1.5']));
        $this->assertStringStartsWith("This server's IP is not", IpWhitelist::message('OKPAY', '', []));
    }
}
