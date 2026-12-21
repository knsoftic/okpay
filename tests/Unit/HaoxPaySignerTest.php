<?php

namespace Tests\Unit;

use App\Services\HaoxPay\HaoxPaySigner;
use PHPUnit\Framework\TestCase;

class HaoxPaySignerTest extends TestCase
{
    public function test_it_builds_the_string_from_the_docs_and_signs_in_uppercase(): void
    {
        $params = [
            'timestamp' => 1753257000000,
            'referenceId' => 'ORDER20260723001',
            'notifyUrl' => 'https://your.site/notify',
            'merchantId' => 1001,
            'amount' => 100000,
            'sign' => 'ignored',
            'payerName' => '',
            'payerEmail' => null,
        ];

        // The example string from HaoxPay's signature rules page.
        $expected = 'amount=100000&merchantId=1001&notifyUrl=https://your.site/notify&referenceId=ORDER20260723001&timestamp=1753257000000&key=YOUR_SECRET_KEY';

        $this->assertSame($expected, HaoxPaySigner::signString($params, 'YOUR_SECRET_KEY'));
        $this->assertSame(strtoupper(md5($expected)), HaoxPaySigner::sign($params, 'YOUR_SECRET_KEY'));
    }

    public function test_verify(): void
    {
        $params = ['merchantId' => 1001, 'referenceId' => 'A1', 'stat' => 1, 'amount' => 500];
        $params['sign'] = HaoxPaySigner::sign($params, 'secret');

        $this->assertTrue(HaoxPaySigner::verify($params, 'secret'));
        $this->assertTrue(HaoxPaySigner::verify(['sign' => strtolower($params['sign'])] + $params, 'secret'));
        $this->assertFalse(HaoxPaySigner::verify(['stat' => 2] + $params, 'secret'));
        $this->assertFalse(HaoxPaySigner::verify($params, 'other'));
        $this->assertFalse(HaoxPaySigner::verify($params, ''));
    }
}
