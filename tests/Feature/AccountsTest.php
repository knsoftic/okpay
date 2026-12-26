<?php

namespace Tests\Feature;

use App\Models\OkpayOrder;
use App\Models\User;
use App\Services\HaoxPay\HaoxPaySigner;
use App\Services\Payments\PaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Accounts created by the admin: own PIN, own credentials, own orders. */
class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'haoxpay.base_url' => 'https://haox.test', 'haoxpay.merchant_id' => '1001', 'haoxpay.secret_key' => 'main-secret',
            'haoxpay.payin_notify_url' => null, 'haoxpay.payout_notify_url' => null, 'haoxpay.return_url' => null,
            'okpay.base_url' => 'https://okpay.test', 'okpay.mch_id' => '1000', 'okpay.secret_key' => 'main-okpay-secret',
            'okpay.api_token' => 'main-token',
        ]);
        $this->admin = User::factory()->create(['password' => '4826']);
    }

    public function test_admin_creates_an_account_that_logs_in_with_its_pin(): void
    {
        $this->actingAs($this->admin)->get('/okpay/accounts')->assertOk()->assertSee('No accounts yet');
        $this->actingAs($this->admin)->get('/okpay/accounts/create')->assertOk()->assertSee('https://haox.test');

        $this->actingAs($this->admin)->post('/okpay/accounts', [
            'name' => 'Ali', 'pin' => '7391',
            'haoxpay' => ['base_url' => 'https://haox.test/', 'merchant_id' => '2002', 'secret_key' => 'ali-secret'],
            'okpay' => ['base_url' => 'https://okpay.test'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $ali = User::accounts()->sole();
        $this->assertFalse($ali->is_admin);
        $settings = PaymentSettings::forAccount($ali->id);
        $this->assertSame(['https://haox.test', '2002', 'ali-secret'], [
            $settings->get('haoxpay_base_url'), $settings->get('haoxpay_merchant_id'), $settings->get('haoxpay_secret_key'),
        ]);
        $this->assertDatabaseMissing('account_settings', ['value' => 'ali-secret']);
        $this->actingAs($this->admin)->get('/okpay/accounts')->assertOk()->assertSee('Ali')->assertDontSee('ali-secret');
        $this->actingAs($this->admin)->get("/okpay/accounts/{$ali->id}/edit")->assertOk()->assertSee('••••cret')->assertDontSee('ali-secret');

        $this->post('/logout');
        $this->post('/login', ['pin' => '7391'])->assertRedirect(route('okpay.web.index'));
        $this->assertAuthenticatedAs($ali);

        // Its own gateway only, and nothing of the admin's.
        $this->get('/okpay')->assertOk()->assertSee('HaoxPay balance')->assertDontSee('OKPAY balance')->assertDontSee('/okpay/settings')->assertDontSee('/okpay/accounts');
        foreach (['/okpay/pay-in', '/okpay/pay-out', '/okpay/orders'] as $page) {
            $this->get($page)->assertOk();
        }
        foreach (['/okpay/settings', '/okpay/accounts', '/okpay/accounts/create', "/okpay/accounts/{$ali->id}", "/okpay/accounts/{$ali->id}/edit"] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->post("/okpay/accounts/{$ali->id}/status", ['active' => 0])->assertForbidden();
        $this->put('/okpay/settings/haoxpay', ['merchant_id' => '1'])->assertForbidden();
    }

    public function test_account_needs_a_free_pin_and_credentials(): void
    {
        $this->account('Ali', '7391');
        $form = ['name' => 'Sara', 'haoxpay' => ['base_url' => 'https://haox.test', 'merchant_id' => '3', 'secret_key' => 's']];
        $post = fn (array $data) => $this->actingAs($this->admin)->post('/okpay/accounts', $data + $form);

        $post(['pin' => '7391'])->assertSessionHasErrors(['pin' => 'This PIN is already used. Choose another one.']);
        $post(['pin' => '4826'])->assertSessionHasErrors('pin'); // the admin's
        $post(['pin' => '1234'])->assertSessionHasErrors('pin');
        $post(['pin' => '6052', 'haoxpay' => ['base_url' => 'https://haox.test']])->assertSessionHasErrors('haoxpay.merchant_id');
        $post(['pin' => '6052', 'haoxpay' => ['base_url' => 'https://haox.test', 'merchant_id' => '3']])->assertSessionHasErrors('haoxpay.secret_key');
        $this->assertSame(1, User::accounts()->count());

        // Neither the PIN nor a secret key stays in the session after an error.
        $post(['pin' => '1234', 'okpay' => ['secret_key' => 'typed-secret', 'merchant_id' => '9']]);
        $this->assertStringNotContainsString('typed-secret', json_encode(session()->all()));
        $this->assertNull(session()->getOldInput('pin'));

        $post(['pin' => '6052'])->assertSessionHasNoErrors();

        // The admin can't take an account's PIN either.
        $this->actingAs($this->admin)->put('/okpay/settings/pin', [
            'current_pin' => '4826', 'pin' => '6052', 'pin_confirmation' => '6052',
        ])->assertSessionHasErrors('pin');
    }

    public function test_orders_and_callbacks_use_the_accounts_own_credentials(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $sara = $this->account('Sara', '6052', '3003', 'sara-secret');
        Http::fake(['haox.test/*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['orderId' => 'T1', 'payData' => 'https://cashier.test/1']])]);

        $this->actingAs($ali)->post('/okpay/payin', $this->form(['gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Easypaisa', 'money' => 500]))
            ->assertSessionHasNoErrors();

        $order = OkpayOrder::sole();
        $this->assertSame($ali->id, $order->account_id);
        Http::assertSent(fn (Request $request) => $request->data()['merchantId'] === 2002
            && HaoxPaySigner::verify($request->data(), 'ali-secret'));
        $this->get("/okpay/orders/{$order->out_trade_no}")->assertOk()->assertSee('https://cashier.test/1');

        // Only Ali's key can confirm Ali's order: not the main account's, not Sara's.
        $this->notify($order, '1001', 'main-secret')->assertStatus(400);
        $this->notify($order, '3003', 'sara-secret')->assertStatus(400);
        $this->notify($order, '2002', 'sara-secret')->assertStatus(400);
        $this->assertTrue($order->refresh()->isPending());

        $this->notify($order, '2002', 'ali-secret')->assertOk()->assertSee('SUCCESS');
        $this->assertSame('success', $order->refresh()->status);
        $this->assertSame('500.00', $order->pay_money);
    }

    public function test_accounts_do_not_see_each_others_orders_or_balance(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $sara = $this->account('Sara', '6052', '3003', 'sara-secret');
        $orders = collect(['main' => null, 'ali' => $ali->id, 'sara' => $sara->id])->map(fn ($id) => $this->order($id));

        foreach (['ali' => $ali, 'sara' => $sara, 'main' => $this->admin] as $own => $user) {
            foreach ($orders as $owner => $order) {
                $list = $this->actingAs($user)->get('/okpay/orders')->assertOk();
                $page = $this->actingAs($user)->get("/okpay/orders/{$order->out_trade_no}");
                if ($owner === $own) {
                    $list->assertSee($order->out_trade_no);
                    $page->assertOk();
                    $this->actingAs($user)->get("/okpay/orders?q={$order->out_trade_no}")->assertRedirect(route('okpay.web.order', $order->out_trade_no));
                } else {
                    $list->assertDontSee($order->out_trade_no);
                    $page->assertNotFound();
                    $this->actingAs($user)->post("/okpay/orders/{$order->out_trade_no}/refresh")->assertNotFound();
                    $this->actingAs($user)->post("/okpay/orders/{$order->out_trade_no}/utr", ['utr' => '1'])->assertNotFound();
                    $this->actingAs($user)->get("/okpay/orders?q={$order->out_trade_no}")->assertOk()->assertSee('No order matches');
                }
            }
        }

        // The API token belongs to the main account.
        $this->withToken('main-token')->getJson("/api/okpay/orders/{$orders['main']->out_trade_no}")->assertOk();
        $this->withToken('main-token')->getJson("/api/okpay/orders/{$orders['ali']->out_trade_no}")->assertNotFound();

        Http::fake(['haox.test/*' => fn (Request $request) => Http::response([
            'code' => '200', 'msg' => 'SUCCESS', 'data' => ['balance' => $request->data()['merchantId'] * 100],
        ])]);
        foreach ([[$ali, '2002.00'], [$sara, '3003.00'], [$this->admin, '1001.00']] as [$user, $balance]) {
            $this->actingAs($user)->getJson('/okpay/balance?gateway=haoxpay&currency=PKR')->assertOk()->assertJsonPath('balance', $balance);
        }
    }

    public function test_an_account_never_falls_back_to_the_main_credentials(): void
    {
        $ali = $this->account('Ali', '7391');
        Http::fake();

        $this->actingAs($ali)->post('/okpay/payout', $this->form([
            'gateway' => 'okpay', 'currency' => 'PKR', 'pay_type' => 'JAZZCASH', 'money' => 100, 'account' => '03001234567', 'userName' => 'X',
        ]))->assertSessionHas('error');
        $this->actingAs($ali)->getJson('/okpay/balance?gateway=okpay&currency=PKR')->assertJsonValidationErrors('gateway');

        Http::assertNothingSent();
        $this->assertSame(0, OkpayOrder::count());
    }

    public function test_admin_works_inside_an_account(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        Http::fake(['haox.test/*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['orderId' => 'T9', 'balance' => 777700]])]);
        $base = "/okpay/accounts/{$ali->id}";
        $this->actingAs($this->admin);

        $this->get($base)->assertOk()->assertSee('You are working in the account')->assertSee("{$base}/pay-out");
        $this->get("{$base}/pay-in")->assertOk();
        $this->get("{$base}/pay-out")->assertOk()->assertSee(url("{$base}/payout"));
        $this->getJson("{$base}/balance?gateway=haoxpay&currency=PKR")->assertJsonPath('balance', '7777.00');

        $response = $this->post("{$base}/payout", $this->form([
            'gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Jazzcash', 'money' => 250, 'account' => '03001234567',
        ]))->assertSessionHasNoErrors();
        $order = OkpayOrder::sole();
        $response->assertRedirect(url("{$base}/orders/{$order->out_trade_no}"));
        $this->assertSame($ali->id, $order->account_id);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payout/create') && $request->data()['merchantId'] === 2002);

        $this->get("{$base}/orders/{$order->out_trade_no}")->assertOk()->assertSee('03001234567');
        $this->get("{$base}/orders")->assertOk()->assertSee($order->out_trade_no);
        $this->get('/okpay/orders')->assertDontSee($order->out_trade_no);
        $this->get("/okpay/accounts/{$this->admin->id}")->assertNotFound(); // the admin is not an account
    }

    public function test_one_form_makes_one_payout(): void
    {
        $ali = $this->account('Ali', '7391');
        Http::fake(['haox.test/*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['orderId' => 'T1']])]);
        $form = $this->form(['gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Jazzcash', 'money' => 250, 'account' => '03001234567']);

        $this->actingAs($ali)->post('/okpay/payout', $form)->assertSessionHas('success');
        $this->actingAs($ali)->post('/okpay/payout', $form)->assertRedirect(route('okpay.web.orders'))->assertSessionHas('error');
        $this->actingAs($ali)->post('/okpay/payout', ['once' => null] + $form)->assertSessionHasErrors('once');

        $this->assertSame(1, OkpayOrder::count());
        Http::assertSentCount(1);
    }

    public function test_an_unclear_answer_to_a_payout_leads_to_the_order_not_back_to_the_form(): void
    {
        $ali = $this->account('Ali', '7391');
        Http::fake(['haox.test/*' => Http::sequence()->push('gateway timeout', 504)->push(['code' => '-9', 'msg' => 'No balance'])]);
        $form = ['gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Jazzcash', 'money' => 250, 'account' => '03001234567'];

        $response = $this->actingAs($ali)->from('/okpay/pay-out')->post('/okpay/payout', $this->form($form));
        $response->assertRedirect(route('okpay.web.order', OkpayOrder::sole()->out_trade_no))->assertSessionHas('error');

        $this->actingAs($ali)->from('/okpay/pay-out')->post('/okpay/payout', $this->form($form))
            ->assertRedirect('/okpay/pay-out')->assertSessionHas('error', 'HaoxPay refused it: No balance');
    }

    public function test_a_wrong_ip_error_names_the_ip_to_whitelist(): void
    {
        $ali = $this->account('Ali', '7391');
        Http::fake(['haox.test/*' => Http::response(['code' => '-6', 'msg' => 'wrong ip address 187.77.138.214'])]);
        $error = 'IP 187.77.138.214 is not whitelisted at HaoxPay.';

        $this->actingAs($ali)->from('/okpay/pay-in')->post('/okpay/payin', $this->form([
            'gateway' => 'haoxpay', 'currency' => 'PKR', 'pay_type' => 'PKR_Jazzcash', 'money' => 250,
        ]))->assertRedirect('/okpay/pay-in');
        $this->assertStringContainsString($error, session('error'));

        $order = OkpayOrder::sole();
        $this->assertSame(OkpayOrder::STATUS_FAILED, $order->status);
        $this->actingAs($ali)->get("/okpay/orders/{$order->out_trade_no}")->assertSee($error);
        $this->assertStringContainsString($error, $this->actingAs($ali)->getJson('/okpay/balance?gateway=haoxpay&currency=PKR')->json('message'));
    }

    public function test_switching_an_account_off_stops_its_pin_and_its_open_login(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $order = $this->order($ali->id);
        $this->actingAs($ali)->get('/okpay')->assertOk();

        $this->actingAs($this->admin)->post("/okpay/accounts/{$ali->id}/status", ['active' => 0])->assertSessionHas('success');

        $this->actingAs($ali->refresh())->get('/okpay')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login', ['pin' => '7391'])->assertSessionHasErrors(['pin' => 'This account is switched off. Ask the admin.']);
        $this->assertGuest();

        // Money that is already on its way is still recorded.
        $this->notify($order, '2002', 'ali-secret')->assertOk();

        $this->actingAs($this->admin)->post("/okpay/accounts/{$ali->id}/status", ['active' => 1]);
        $this->post('/logout');
        $this->post('/login', ['pin' => '7391'])->assertRedirect(route('okpay.web.index'));
    }

    public function test_admin_changes_name_pin_and_credentials(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $this->actingAs($this->admin);

        $this->put("/okpay/accounts/{$ali->id}", ['name' => 'Ali Raza', 'pin' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(User::findByPin('7391')->is($ali));
        $this->put("/okpay/accounts/{$ali->id}", ['name' => 'Ali Raza', 'pin' => '4826'])->assertSessionHasErrors('pin');
        $this->put("/okpay/accounts/{$ali->id}", ['name' => 'Ali Raza', 'pin' => '5170'])->assertSessionHasNoErrors();
        $this->assertNull(User::findByPin('7391'));
        $this->assertSame('Ali Raza', User::findByPin('5170')->name);

        // An empty secret key keeps the saved one; OKPAY can be added later.
        $this->put("/okpay/accounts/{$ali->id}/gateways/haoxpay", ['base_url' => 'https://haox.test', 'merchant_id' => '2222', 'secret_key' => ''])->assertSessionHasNoErrors();
        $this->put("/okpay/accounts/{$ali->id}/gateways/okpay", ['base_url' => 'https://okpay.test', 'merchant_id' => '55'])->assertSessionHasErrorsIn('okpay', 'secret_key');
        $this->put("/okpay/accounts/{$ali->id}/gateways/okpay", ['base_url' => 'https://okpay.test', 'merchant_id' => '55', 'secret_key' => 'k'])->assertSessionHasNoErrors();

        $settings = PaymentSettings::forAccount($ali->id);
        $this->assertSame(['2222', 'ali-secret', '55', 'k'], array_map($settings->get(...), ['haoxpay_merchant_id', 'haoxpay_secret_key', 'mch_id', 'secret_key']));
        $this->assertSame('1001', PaymentSettings::forAccount(null)->get('haoxpay_merchant_id')); // the main account is untouched
    }

    public function test_an_account_changes_its_own_pin(): void
    {
        config(['session.driver' => 'database']); // before the first request
        $ali = $this->account('Ali', '7391');
        $change = fn (string $current, string $new, ?string $again = null) => $this->actingAs($ali->fresh())->from('/okpay/pin')
            ->put('/okpay/pin', ['current_pin' => $current, 'pin' => $new, 'pin_confirmation' => $again ?? $new]);

        $this->actingAs($ali)->get('/okpay')->assertSee('/okpay/pin');
        $this->actingAs($ali)->get('/okpay/pin')->assertOk()->assertSee('Ali');

        $change('7391', '5170', '5171')->assertSessionHasErrors('pin');
        $change('7391', '1234')->assertSessionHasErrors('pin');
        $change('0000', '5170')->assertSessionHasErrors('current_pin');
        $change('7391', '4826')->assertSessionHasErrors(['pin' => "This PIN can't be used. Choose another one."]); // the admin's
        $this->assertTrue(User::findByPin('7391')->is($ali));

        DB::table('sessions')->insert(['id' => 'other-phone', 'user_id' => $ali->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 'admins', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);
        $change('7391', '5170')->assertRedirect(route('okpay.web.pin'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull(User::findByPin('7391'));
        $this->assertTrue(User::findByPin('5170')->is($ali));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'admins']);
        $this->assertTrue(User::findByPin('4826')->is($this->admin));
    }

    public function test_an_account_cannot_search_for_used_pins(): void
    {
        $ali = $this->account('Ali', '7391');
        $this->actingAs($ali);

        foreach (range(1, 5) as $try) {
            $this->put('/okpay/pin', ['current_pin' => '7391', 'pin' => '4826', 'pin_confirmation' => '4826'])->assertSessionHasErrors('pin');
        }
        $this->put('/okpay/pin', ['current_pin' => '7391', 'pin' => '5170', 'pin_confirmation' => '5170']);
        $this->assertStringContainsString('Too many tries', session('errors')->first('pin'));

        $this->travel(61)->minutes();
        $this->put('/okpay/pin', ['current_pin' => '7391', 'pin' => '5170', 'pin_confirmation' => '5170'])->assertSessionHasNoErrors();
    }

    public function test_the_admins_pin_is_changed_in_settings_only(): void
    {
        $this->actingAs($this->admin)->get('/okpay/pin')->assertRedirect(route('okpay.web.settings'));
        $this->actingAs($this->admin)->put('/okpay/pin', ['current_pin' => '4826', 'pin' => '5170', 'pin_confirmation' => '5170'])->assertForbidden();
        $this->actingAs($this->admin)->get('/okpay')->assertDontSee('/okpay/pin"', false);
    }

    public function test_sync_asks_with_the_credentials_of_each_orders_account(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        foreach ([null, $ali->id] as $id) {
            $this->order($id)->forceFill(['created_at' => now()->subMinutes(10)])->save();
        }
        Http::fake(['haox.test/*' => Http::response(['code' => '200', 'msg' => 'SUCCESS', 'data' => ['stat' => 1, 'amount' => 50000]])]);

        $this->artisan('okpay:sync')->assertSuccessful();

        $this->assertSame(0, OkpayOrder::pending()->count());
        foreach ([1001 => 'main-secret', 2002 => 'ali-secret'] as $merchant => $secret) {
            Http::assertSent(fn (Request $request) => $request->data()['merchantId'] === $merchant && HaoxPaySigner::verify($request->data(), $secret));
        }
    }

    public function test_orders_are_hidden_after_seven_days_but_kept(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $old = $this->order($ali->id, 'pending', 8);
        $new = $this->order($ali->id, 'success', 6);

        $this->actingAs($ali);
        foreach (['/okpay', '/okpay/orders', '/okpay/orders?hidden=1'] as $page) {
            $this->get($page)->assertOk()->assertSee($new->out_trade_no)->assertDontSee($old->out_trade_no)->assertDontSee('Delete history');
        }
        $this->get("/okpay/orders?q={$old->out_trade_no}")->assertOk()->assertSee('No order matches');
        $this->get("/okpay/orders/{$old->out_trade_no}")->assertNotFound();
        $this->post("/okpay/orders/{$old->out_trade_no}/refresh")->assertNotFound();

        // The admin can show them, and the gateway's result still arrives.
        $this->actingAs($this->admin);
        $url = "/okpay/accounts/{$ali->id}/orders";
        $this->get($url)->assertSee('Show 1 hidden')->assertDontSee($old->out_trade_no);
        $this->get("{$url}?hidden=1")->assertSee($old->out_trade_no)->assertSee($new->out_trade_no);
        $this->get("{$url}?hidden=1&status=success")->assertDontSee($old->out_trade_no)->assertSee($new->out_trade_no);
        $this->get("{$url}/{$old->out_trade_no}")->assertOk();
        $this->notify($old, '2002', 'ali-secret')->assertOk();
        $this->assertSame('success', $old->refresh()->status);
    }

    public function test_only_the_admin_deletes_history_and_only_of_that_account(): void
    {
        $ali = $this->account('Ali', '7391');
        $bob = $this->account('Bob', '5170');
        $done = $this->order($ali->id, 'success');
        $failed = $this->order($ali->id, 'failed', 20);
        $pending = $this->order($ali->id, 'pending');
        $forgotten = $this->order($ali->id, 'pending', 31); // the gateway is no longer asked about it
        $others = [$this->order($bob->id, 'success'), $this->order(null, 'success')];
        $last = OkpayOrder::max('id');
        $later = $this->order($ali->id, 'success'); // finished after the admin opened the page

        $this->actingAs($ali)->delete('/okpay/orders', ['last' => $last])->assertForbidden();
        $this->actingAs($ali)->delete("/okpay/orders/{$done->out_trade_no}")->assertForbidden();
        $this->actingAs($ali)->delete("/okpay/accounts/{$ali->id}/orders", ['last' => $last])->assertForbidden();
        $this->assertSame(7, OkpayOrder::count());

        $this->actingAs($this->admin);
        $this->get("/okpay/accounts/{$ali->id}/orders")->assertSee('Delete 4 orders of Ali?')->assertSee('1 pending order stays');
        $this->delete("/okpay/accounts/{$ali->id}/orders")->assertSessionHasErrors('last');
        $this->delete("/okpay/accounts/{$ali->id}/orders", ['last' => $last])
            ->assertRedirect("/okpay/accounts/{$ali->id}/orders")->assertSessionHas('success', 'Deleted 3 orders of Ali.');

        $this->assertSame(
            collect([$pending, $later, ...$others])->pluck('id')->sort()->values()->all(),
            OkpayOrder::orderBy('id')->pluck('id')->all()
        );
    }

    public function test_admin_deletes_one_finished_order(): void
    {
        $ali = $this->account('Ali', '7391');
        $done = $this->order($ali->id, 'success');
        $pending = $this->order($ali->id, 'pending');
        $url = "/okpay/accounts/{$ali->id}/orders";

        $this->actingAs($ali)->get("/okpay/orders/{$done->out_trade_no}")->assertOk()->assertDontSee('Delete this order');
        $this->actingAs($this->admin);
        $this->get("{$url}/{$done->out_trade_no}")->assertSee('Delete this order');
        $this->get("{$url}/{$pending->out_trade_no}")->assertDontSee('Delete this order');
        $this->delete("{$url}/{$pending->out_trade_no}")->assertSessionHas('error');
        $this->delete("/okpay/orders/{$done->out_trade_no}")->assertNotFound(); // not an order of the main account
        $this->delete("{$url}/{$done->out_trade_no}")->assertRedirect($url)->assertSessionHas('success');
        $this->assertSame([$pending->id], OkpayOrder::pluck('id')->all());
    }

    public function test_an_account_login_does_not_reset_the_wrong_pin_count(): void
    {
        $this->account('Ali', '7391');

        foreach (['1000', '1001', '1002', '1003'] as $wrong) {
            $this->post('/login', ['pin' => $wrong])->assertSessionHasErrors('pin');
        }
        $this->post('/login', ['pin' => '7391'])->assertRedirect();
        $this->post('/logout');
        $this->post('/login', ['pin' => '1004'])->assertSessionHasErrors('pin');
        $this->post('/login', ['pin' => '4826']);
        $this->assertStringContainsString('locked', session('errors')->first('pin'));
    }

    public function test_transaction_id_of_a_paid_deposit_is_sent(): void
    {
        $ali = $this->account('Ali', '7391', '2002', 'ali-secret');
        $order = $this->order($ali->id);
        Http::fake(['haox.test/*' => Http::response(['code' => '200', 'msg' => 'SUCCESS'])]);

        $this->actingAs($ali)->get("/okpay/orders/{$order->out_trade_no}")->assertSee('Paid but still pending?');
        $this->actingAs($ali)->post("/okpay/orders/{$order->out_trade_no}/utr", ['utr' => 'TX123'])->assertSessionHas('success');
        Http::assertSent(fn (Request $request) => $request->data()['transactionId'] === 'TX123' && $request->data()['merchantId'] === 2002);
    }

    private function account(string $name, string $pin, string $merchant = '2002', string $secret = 'account-secret'): User
    {
        $account = new User(['name' => $name, 'email' => Str::random(8).'@okpay.local']);
        $account->setPin($pin)->save();
        PaymentSettings::forAccount($account->id)->saveGateway('haoxpay', [
            'base_url' => 'https://haox.test', 'merchant_id' => $merchant, 'secret_key' => $secret,
        ]);

        return $account->refresh();
    }

    private function form(array $data): array
    {
        return $data + ['once' => (string) Str::uuid()];
    }

    private function order(?int $accountId, string $status = 'pending', int $daysOld = 0): OkpayOrder
    {
        $order = new OkpayOrder([
            'account_id' => $accountId, 'gateway' => 'haoxpay', 'type' => 'payin', 'out_trade_no' => OkpayOrder::newOrderNumber(),
            'currency' => 'PKR', 'pay_type' => 'PKR_Easypaisa', 'money' => 500, 'status' => $status, 'api_code' => 200,
        ]);
        $order->created_at = now()->subDays($daysOld);
        $order->save();

        return $order;
    }

    private function notify(OkpayOrder $order, string $merchant, string $secret): TestResponse
    {
        $data = ['merchantId' => $merchant, 'referenceId' => $order->out_trade_no, 'stat' => 1, 'amount' => 50000];

        return $this->postJson('/api/haoxpay/callback/payin', $data + ['sign' => HaoxPaySigner::sign($data, $secret)]);
    }
}
