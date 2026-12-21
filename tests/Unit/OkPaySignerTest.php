<?php

namespace Tests\Unit;

use App\Services\OkPay\OkPaySigner;
use PHPUnit\Framework\TestCase;

class OkPaySignerTest extends TestCase
{
    public function test_it_sorts_by_ascii_name_and_skips_sign_and_empty_values(): void
    {
        $params = [
            'mchId' => '1000',
            'currency' => 'INR',
            'attach' => '',
            'out_trade_no' => 'A1',
            'Zeta' => 'z',     // uppercase sorts before lowercase in ASCII
            'status' => '0',   // "0" is not empty and must be signed
            'sign' => 'ignored',
        ];

        $expected = md5('Zeta=z&currency=INR&mchId=1000&out_trade_no=A1&status=0&key=secret');

        $this->assertSame($expected, OkPaySigner::sign($params, 'secret'));
    }

    public function test_verify(): void
    {
        $params = ['mchId' => '1000', 'money' => '500'];
        $params['sign'] = OkPaySigner::sign($params, 'secret');

        $this->assertTrue(OkPaySigner::verify($params, 'secret'));
        $this->assertTrue(OkPaySigner::verify(['sign' => strtoupper($params['sign'])] + $params, 'secret'));
        $this->assertFalse(OkPaySigner::verify(['money' => '5000'] + $params, 'secret'));
        $this->assertFalse(OkPaySigner::verify($params, 'other-secret'));
        $this->assertFalse(OkPaySigner::verify(['mchId' => '1000', 'money' => '500'], 'secret'));
    }
}
