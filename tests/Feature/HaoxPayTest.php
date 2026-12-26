<?php

namespace Tests\Feature;

use App\Events\OkPayOrderStatusChanged;
use App\Models\OkpayOrder;
use App\Models\User;
use App\Services\HaoxPay\HaoxPaySigner;
use App\Services\Payments\PaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class HaoxPayTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'haox-secret';
    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'haoxpay.base_url' => 'https://haox.test',
            'haoxpay.merchant_id' => '1001',
            'haoxpay.secret_key' => self::SECRET,
            'haoxpay.payin_notify_url' => null,
            'haoxpay.payout_notify_url' => null,
            'haoxpay.return_url' => null,
            'okpay.api_token' => self::TOKEN,
        ]);
    }

    public function test_payin_sends_signed_json_in_the_smallest_unit(): void
    {
        Http::fake(['haox.test/api/pkr/payin/create' => Http::response([
            'code' => '200', 'msg' => 'SUCCESS',
            'data' => ['referenceId' => 'x', 'orderId' => 'THDIN1', 'payMethod' => '1', 'payData' => 'https://cashier.test/abc'],
        ])]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'haoxpay', 'currency' => 'pkr', 'pay_type' => 'pkr_easypaisa', 'money' => 500.5])
            ->assertCreated()
            ->assertJsonPath('order.gateway', 'haoxpay')
            ->assertJsonPath('order.pay_type', 'PKR_Easypaisa')
            ->assertJsonPath('order.money', '500.50')
            ->assertJsonPath('order.transaction_id', 'THDIN1')
            ->assertJsonPath('order.pay_url', 'https://cashier.test/abc');

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return $request->url() === 'https://haox.test/api/pkr/payin/create'
                && $request->isJson()
                && $data['merchantId'] === 1001
                && $data['amount'] === 50050
                && $data['payMethod'] === '1'
                && $data['payMethodCode'] === 'PKR_Easypaisa'
                && str_ends_with($data['notifyUrl'], '/api/haoxpay/callback/payin')
                && is_int($data['timestamp'])
                && $data['sign'] === HaoxPaySigner::sign($data, self::SECRET)
                && $data['sign'] === strtoupper($data['sign']);
        });
    }

    public function test_amount_units_and_india_cashier(): void
    {
        Http::fake(['*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['orderId' => 'T', 'payData' => 'https://c.test']])]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'haoxpay', 'currency' => 'INR', 'pay_type' => 'cashier', 'money' => 100])
            ->assertCreated();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/inr/payin/create')
            && $r->data()['amount'] === 10000 && ! array_key_exists('payMethodCode', $r->data()));

        // IDR has no smaller unit: sent as is, and decimals are refused.
        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'haoxpay', 'currency' => 'IDR', 'pay_type' => 'QRIS', 'money' => 100000])
            ->assertCreated();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/idr/payin/create') && $r->data()['amount'] === 100000);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'haoxpay', 'currency' => 'IDR', 'pay_type' => 'QRIS', 'money' => 100.5])
            ->assertJsonValidationErrors('money');

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'nope', 'currency' => 'PKR', 'pay_type' => 'X', 'money' => 1])
            ->assertJsonValidationErrors('gateway');
    }

    public function test_payout_maps_our_fields_to_haoxpay(): void
    {
        Http::fake(['*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['orderId' => 'THDOUT1']])]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payout', ['gateway' => 'haoxpay', 'currency' => 'INR', 'pay_type' => 'UPI', 'money' => 50])
            ->assertJsonValidationErrors(['account', 'userName']);

        $this->withToken(self::TOKEN)->postJson('/api/okpay/payout', [
            'gateway' => 'haoxpay', 'currency' => 'INR', 'pay_type' => 'upi', 'money' => 5000,
            'account' => 'rahul@okaxis', 'userName' => 'RAHUL SHARMA',
        ])->assertCreated();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/inr/payout/create')
            && $r->data()['amount'] === 500000
            && $r->data()['payMethodCode'] === 'UPI'
            && $r->data()['accountData'] === 'rahul@okaxis'
            && $r->data()['payeeName'] === 'RAHUL SHARMA'
            && ! array_key_exists('bankAccount', $r->data()));

        // Wallet payout: the wallet's bankCode is filled in.
        $this->withToken(self::TOKEN)->postJson('/api/okpay/payout', [
            'gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Jazzcash', 'money' => 200, 'account' => '03001234567',
        ])->assertCreated();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/pkr/payout/create')
            && $r->data()['bankAccount'] === '03001234567'
            && $r->data()['bankCode'] === 'JAZZCASH'
            && $r->data()['amount'] === 20000);
    }

    public function test_rejected_payout_is_marked_failed(): void
    {
        Event::fake([OkPayOrderStatusChanged::class]);
        Http::fake(['*' => Http::response(['code' => '-12', 'msg' => 'Insufficient balance'])]);

        $this->withToken(self::TOKEN)->postJson('/api/okpay/payout', [
            'gateway' => 'haoxpay', 'currency' => 'BDT', 'pay_type' => 'BDT_NAGAD', 'money' => 600, 'account' => '01800000082',
        ])
            ->assertStatus(422)
            ->assertJsonPath('order.status', OkpayOrder::STATUS_FAILED)
            ->assertJsonPath('message', 'Insufficient balance');

        Event::assertDispatched(OkPayOrderStatusChanged::class);
    }

    public function test_not_configured_saves_nothing(): void
    {
        config(['haoxpay.secret_key' => null]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Easypaisa', 'money' => 100])
            ->assertStatus(503)
            ->assertJsonPath('message', "HaoxPay is not configured: add the Secret key in the admin panel's Settings");

        $this->assertSame(0, OkpayOrder::count());
    }

    public function test_callback_marks_success_once_and_credits_the_paid_amount(): void
    {
        Event::fake([OkPayOrderStatusChanged::class]);
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYIN, 'PKR', '500.00');

        $this->sendCallback('payin', ['referenceId' => $order->out_trade_no, 'payOrderId' => 'THDIN9', 'amount' => 49950, 'stat' => 1])
            ->assertOk()
            ->assertSeeText('SUCCESS');

        $order->refresh();
        $this->assertSame(OkpayOrder::STATUS_SUCCESS, $order->status);
        $this->assertSame('499.50', $order->pay_money);
        $this->assertSame('THDIN9', $order->transaction_id);

        // A later "failed" callback can't undo a success.
        $this->sendCallback('payin', ['referenceId' => $order->out_trade_no, 'payOrderId' => 'THDIN9', 'amount' => 49950, 'stat' => 2])
            ->assertOk();
        $this->assertSame(OkpayOrder::STATUS_SUCCESS, $order->refresh()->status);
        Event::assertDispatchedTimes(OkPayOrderStatusChanged::class, 1);
    }

    public function test_callback_with_bad_signature_or_unknown_order_fails(): void
    {
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYOUT, 'INR', '100.00');

        $this->sendCallback('payout', ['referenceId' => $order->out_trade_no, 'stat' => 1, 'amount' => 10000], 'wrong-secret')
            ->assertStatus(400)
            ->assertSeeText('FAIL');
        $this->sendCallback('payout', ['referenceId' => 'nope', 'stat' => 1, 'amount' => 10000])->assertStatus(400);
        // An OKPAY order with the same number is not touched by a HaoxPay callback.
        $this->sendCallback('payin', ['referenceId' => $order->out_trade_no, 'stat' => 1, 'amount' => 10000])->assertStatus(400);

        $this->assertSame(OkpayOrder::STATUS_PENDING, $order->refresh()->status);

        $this->sendCallback('payout', ['referenceId' => $order->out_trade_no, 'payOrderId' => 'O1', 'stat' => 2, 'amount' => 10000])
            ->assertOk();
        $this->assertSame(OkpayOrder::STATUS_FAILED, $order->refresh()->status);
    }

    public function test_status_query_balance_and_sync(): void
    {
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYOUT, 'PKR', '200.00', ['created_at' => now()->subMinutes(10)]);

        Http::fake([
            'haox.test/api/pkr/payout/status' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => [
                'merchantId' => 1001, 'payOrderId' => 'THDOUT5', 'referenceId' => $order->out_trade_no, 'stat' => 1, 'amount' => 20000,
            ]]),
            'haox.test/api/pkr/payout/balance' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['balance' => 1234550]]),
        ]);

        $this->artisan('okpay:sync')->assertSuccessful();
        $this->assertSame(OkpayOrder::STATUS_SUCCESS, $order->refresh()->status);
        $this->assertSame('THDOUT5', $order->transaction_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/pkr/payout/status')
            && $r->data()['referenceId'] === $order->out_trade_no);

        $this->withToken(self::TOKEN)
            ->getJson('/api/okpay/balance?currency=PKR&gateway=haoxpay')
            ->assertOk()
            ->assertJson(['ok' => true, 'gateway' => 'haoxpay', 'currency' => 'PKR', 'balance' => '12345.50']);

        $this->withToken(self::TOKEN)->getJson('/api/okpay/banks?currency=PKR&gateway=haoxpay')->assertStatus(422);
    }

    public function test_utr_is_sent_for_inr_and_pkr_only(): void
    {
        Http::fake(['*' => Http::response(['code' => '200', 'msg' => 'SUCCESS'])]);
        $inr = $this->makeOrder(OkpayOrder::TYPE_PAYIN, 'INR', '100.00');
        $bdt = $this->makeOrder(OkpayOrder::TYPE_PAYIN, 'BDT', '100.00');

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/utr-repair', ['out_trade_no' => $inr->out_trade_no, 'utr' => '123456789012'])
            ->assertOk()
            ->assertJson(['ok' => true]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/inr/payin/submitTransactionId')
            && $r->data()['transactionId'] === '123456789012');

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/utr-repair', ['out_trade_no' => $bdt->out_trade_no, 'utr' => '1'])
            ->assertStatus(502);
    }

    public function test_dashboard_gets_the_pkr_bank_codes_for_the_payout_dropdown(): void
    {
        $this->actingAs(User::factory()->create())->get('/okpay/pay-out')
            ->assertOk()
            ->assertSee('"MEEZAN_BANK":"Meezan Bank Limited"', false)
            ->assertSee('"UNITED_BANK_LIMITED":"United Bank Limited"', false);
    }

    public function test_settings_dropdown_opens_haoxpay_settings(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/okpay/settings')
            ->assertOk()
            ->assertSee('OKPAY credentials')
            ->assertSee('/okpay/settings?gateway=haoxpay');

        $this->actingAs($admin)->get('/okpay/settings?gateway=haoxpay')
            ->assertOk()
            ->assertSee('HaoxPay credentials')
            ->assertSee('https://haox.test')
            ->assertSee('/api/haoxpay/callback/payin')
            ->assertDontSee('/api/okpay/callback/payin');

        $this->actingAs($admin)->put('/okpay/settings/haoxpay', [
            'base_url' => 'https://payment.skpay.pro/', 'merchant_id' => '2002', 'secret_key' => 'panel-haox',
        ])->assertRedirect(route('okpay.web.settings', ['gateway' => 'haoxpay']))->assertSessionHasNoErrors();

        $this->app->forgetScopedInstances();
        $settings = app(PaymentSettings::class);
        $this->assertSame('https://payment.skpay.pro', $settings->get('haoxpay_base_url'));
        $this->assertSame('2002', $settings->get('haoxpay_merchant_id'));
        $this->assertSame('panel-haox', $settings->get('haoxpay_secret_key'));
        // OKPAY's settings are separate.
        $this->assertNotSame('2002', $settings->get('mch_id'));

        $this->actingAs($admin)->put('/okpay/settings/other', ['merchant_id' => '1'])->assertNotFound();
    }

    public function test_dashboard_lists_both_gateways(): void
    {
        Http::fake(['haox.test/api/bdt/payout/balance' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['balance' => 500000]])]);
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYIN, 'BDT', '100.00');

        $order->update(['status' => OkpayOrder::STATUS_SUCCESS, 'completed_at' => now()]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/okpay')
            ->assertOk()
            ->assertSee('data-gateway="haoxpay"', false)
            ->assertSee('Received, last 24 hours')
            ->assertSee('100.00 <small>BDT</small>', false)
            ->assertSee($order->out_trade_no);

        $this->actingAs($admin)->getJson('/okpay/balance?gateway=haoxpay&currency=BDT')
            ->assertOk()
            ->assertJson(['ok' => true, 'gateway' => 'haoxpay', 'currency' => 'BDT', 'balance' => '5000.00']);
    }

    private function makeOrder(string $type, string $currency, string $money, array $extra = []): OkpayOrder
    {
        $order = OkpayOrder::create([
            'gateway' => 'haoxpay',
            'type' => $type,
            'out_trade_no' => OkpayOrder::newOrderNumber(),
            'currency' => $currency,
            'pay_type' => 'X',
            'money' => $money,
            'status' => OkpayOrder::STATUS_PENDING,
        ]);

        if (isset($extra['created_at'])) {
            $order->forceFill(['created_at' => $extra['created_at']])->save();
        }

        return $order;
    }

    private function sendCallback(string $type, array $fields, string $secret = self::SECRET): TestResponse
    {
        $payload = ['merchantId' => 1001, 'timestamp' => 1790035210000] + $fields;
        $payload['sign'] = HaoxPaySigner::sign($payload, $secret);

        return $this->call('POST', "/api/haoxpay/callback/{$type}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => '*/*',
        ], json_encode($payload));
    }
}
