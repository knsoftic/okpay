<?php

namespace Tests\Feature;

use App\Events\OkPayOrderStatusChanged;
use App\Models\OkpayOrder;
use App\Models\User;
use App\Services\OkPay\OkPaySigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OkPayTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret';
    private const TOKEN = 'test-token';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'okpay.base_url' => 'https://okpay.test',
            'okpay.mch_id' => '1000',
            'okpay.secret_key' => self::SECRET,
            'okpay.api_token' => self::TOKEN,
            'okpay.payin_notify_url' => null,
            'okpay.payout_notify_url' => null,
            'okpay.return_url' => null,
        ]);
    }

    public function test_api_needs_the_token(): void
    {
        $this->postJson('/api/okpay/payin', [])->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/okpay/payin', [])->assertUnauthorized();
    }

    public function test_payin_creates_a_signed_order_and_returns_the_pay_url(): void
    {
        Http::fake(['okpay.test/v1/Collect' => Http::response([
            'code' => 0, 'msg' => 'success',
            'data' => ['url' => 'https://okpay.test/Cashier/Index/abc', 'transaction_Id' => 'abc'],
        ])]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['currency' => 'pkr', 'pay_type' => 'jazzcash', 'money' => 500])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.transaction_id', 'abc')
            ->assertJsonPath('order.pay_url', 'https://okpay.test/Cashier/Index/abc');

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return $request->url() === 'https://okpay.test/v1/Collect'
                && $data['mchId'] === '1000'
                && $data['currency'] === 'PKR'
                && $data['pay_type'] === 'JAZZCASH'
                && $data['money'] === '500'
                && str_ends_with($data['notify_url'], '/api/okpay/callback/payin')
                && OkPaySigner::verify($data, self::SECRET);
        });

        $this->assertDatabaseHas('okpay_orders', ['type' => 'payin', 'transaction_id' => 'abc', 'status' => 'pending']);
    }

    public function test_channel_fields_are_validated(): void
    {
        Http::fake();

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['currency' => 'TRY', 'pay_type' => 'BANK', 'money' => 100])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reserve1', 'reserve2', 'reserve3', 'realname', 'email', 'phone']);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['currency' => 'INR', 'pay_type' => 'JAZZCASH', 'money' => 100.5])
            ->assertJsonValidationErrors(['pay_type', 'money']);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payout', ['currency' => 'INR', 'pay_type' => 'BANK', 'money' => 100])
            ->assertJsonValidationErrors(['account', 'userName', 'reserve1']);

        Http::assertNothingSent();
    }

    public function test_payout_rejected_by_okpay_is_marked_failed(): void
    {
        Event::fake([OkPayOrderStatusChanged::class]);
        Http::fake(['*' => Http::response(['code' => 9, 'msg' => 'Insufficient balance', 'data' => null])]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payout', [
                'currency' => 'PKR', 'pay_type' => 'BANK', 'money' => '150.50',
                'account' => '123456789', 'userName' => 'Ali', 'bankCode' => '604781', 'phone' => '03123456789',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('order.status', 'failed')
            ->assertJsonPath('order.api_code', 9)
            ->assertJsonPath('message', 'Insufficient balance');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://okpay.test/v1/Payout'
            && $request->data()['money'] === '150.5'
            && $request->data()['bankCode'] === '604781');

        Event::assertDispatchedTimes(OkPayOrderStatusChanged::class, 1);
    }

    public function test_dashboard_shows_balance_and_orders(): void
    {
        Http::fake(['okpay.test/v1/balance' => Http::response([
            'code' => 0, 'msg' => 'success', 'data' => ['mchId' => 1000, 'Balance' => [['code' => 'PKR', 'balance' => 12345.5]]],
        ])]);
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYIN);

        $admin = User::factory()->create();

        // The page itself doesn't wait for the gateways: balances come from /okpay/balance.
        $this->actingAs($admin)->get('/okpay')
            ->assertOk()
            ->assertSee('OKPAY balance')
            ->assertSee('HaoxPay balance')
            ->assertSee('Pending now')
            ->assertSee($order->out_trade_no);
        Http::assertNothingSent();

        $this->actingAs($admin)->getJson('/okpay/balance?gateway=okpay&currency=PKR')
            ->assertOk()
            ->assertJson(['ok' => true, 'gateway' => 'okpay', 'currency' => 'PKR', 'balance' => '12345.50']);

        // Answers are reused for a few seconds; ?fresh=1 asks the gateway again.
        $this->actingAs($admin)->getJson('/okpay/balance?gateway=okpay&currency=PKR')->assertOk();
        Http::assertSentCount(1);
        $this->actingAs($admin)->getJson('/okpay/balance?gateway=okpay&currency=PKR&fresh=1')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_balance_endpoint_needs_login_and_a_known_currency(): void
    {
        $this->getJson('/okpay/balance?gateway=okpay&currency=PKR')->assertUnauthorized();

        $admin = User::factory()->create();
        $this->actingAs($admin)->getJson('/okpay/balance?gateway=nope&currency=PKR')->assertJsonValidationErrors('gateway');
        $this->actingAs($admin)->getJson('/okpay/balance?gateway=okpay&currency=XXX')->assertJsonValidationErrors('currency');

        config(['okpay.secret_key' => null]);
        $this->actingAs($admin)->getJson('/okpay/balance?gateway=okpay&currency=INR')
            ->assertOk()
            ->assertJson(['ok' => false, 'balance' => null])
            ->assertJsonPath('message', "OKPAY is not configured: add the Secret key in the admin panel's Settings");
    }

    public function test_nothing_is_saved_when_okpay_is_not_configured(): void
    {
        config(['okpay.secret_key' => null]);
        Http::fake();

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payin', ['currency' => 'PKR', 'pay_type' => 'EASYPAISA', 'money' => 100])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', "OKPAY is not configured: add the Secret key in the admin panel's Settings");

        $this->assertDatabaseCount('okpay_orders', 0);
        Http::assertNothingSent();
    }

    public function test_payout_with_unknown_result_stays_pending(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->withToken(self::TOKEN)
            ->postJson('/api/okpay/payout', [
                'currency' => 'BDT', 'pay_type' => 'BKASH', 'money' => 200, 'account' => '01712345678', 'userName' => 'Rahim',
            ])
            ->assertAccepted()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('order.status', 'pending');
    }

    public function test_payin_callback_marks_order_success_only_once(): void
    {
        Event::fake([OkPayOrderStatusChanged::class]);
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYIN);

        $params = $this->signed([
            'mchId' => '1000', 'out_trade_no' => $order->out_trade_no, 'currency' => 'PKR',
            'money' => '500', 'attach' => ' note with spaces ', 'pay_money' => '480',
            'merchant_ratio' => '5', 'real_money' => '456', 'status' => '1',
        ]);

        $this->sendCallback('payin', $params)->assertOk()->assertContent('success');

        $order->refresh();
        $this->assertSame('success', $order->status);
        $this->assertSame('480.00', $order->pay_money);
        $this->assertSame('456.00', $order->real_money);
        $this->assertNotNull($order->notified_at);

        // OKPAY may send the same callback again: answer success, don't fire twice.
        $this->sendCallback('payin', $params)->assertOk()->assertContent('success');
        Event::assertDispatchedTimes(OkPayOrderStatusChanged::class, 1);
    }

    public function test_callback_with_bad_signature_is_rejected(): void
    {
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYIN);
        $params = $this->signed(['mchId' => '1000', 'out_trade_no' => $order->out_trade_no, 'money' => '500', 'status' => '1']);
        $params['money'] = '5000';

        $this->sendCallback('payin', $params)->assertStatus(400)->assertContent('fail');
        $this->assertSame('pending', $order->refresh()->status);
    }

    public function test_success_is_final(): void
    {
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYOUT, ['status' => OkpayOrder::STATUS_SUCCESS]);
        $params = $this->signed(['mchId' => '1000', 'out_trade_no' => $order->out_trade_no, 'money' => '500', 'status' => '2']);

        $this->sendCallback('payout', $params)->assertOk();
        $this->assertSame('success', $order->refresh()->status);
    }

    public function test_sync_command_settles_pending_orders(): void
    {
        $order = $this->makeOrder(OkpayOrder::TYPE_PAYOUT);
        $order->forceFill(['created_at' => now()->subMinutes(10)])->save();

        Http::fake(['okpay.test/v1/Query/Payout' => Http::response([
            'code' => 0, 'msg' => 'success',
            'data' => ['transaction_Id' => 'tx1', 'out_trade_no' => $order->out_trade_no, 'status' => 1, 'money' => 500, 'ratio' => 3.5, 'singleratio' => 4, 'real_money' => 521.5],
        ])]);

        $this->artisan('okpay:sync')->assertSuccessful();

        $order->refresh();
        $this->assertSame('success', $order->status);
        $this->assertSame('tx1', $order->transaction_id);
        $this->assertSame('521.50', $order->real_money);
    }

    private function makeOrder(string $type, array $attributes = []): OkpayOrder
    {
        return OkpayOrder::create($attributes + [
            'type' => $type,
            'out_trade_no' => '2026122100000'.random_int(1000000, 9999999),
            'currency' => 'PKR',
            'pay_type' => 'JAZZCASH',
            'money' => 500,
            'status' => OkpayOrder::STATUS_PENDING,
        ]);
    }

    private function signed(array $params): array
    {
        $params['sign'] = OkPaySigner::sign($params, self::SECRET);

        return $params;
    }

    /** Send the callback as OKPAY does: a raw x-www-form-urlencoded body. */
    public function test_code_16_is_explained_as_a_missing_whitelist_ip(): void
    {
        Http::fake(['*' => Http::response(['code' => 16, 'msg' => 'IP error'])]);

        $message = $this->actingAs(User::factory()->create())->getJson('/okpay/balance?gateway=okpay&currency=PKR')->json('message');

        $this->assertStringContainsString("This server's IP is not whitelisted at OKPAY.", $message);
    }

    private function sendCallback(string $type, array $params): TestResponse
    {
        return $this->call('POST', "/api/okpay/callback/{$type}", [], [], [], [
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], http_build_query($params));
    }
}
