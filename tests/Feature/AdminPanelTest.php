<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\OkPay\OkPayClient;
use App\Services\Payments\PaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'okpay.base_url' => 'https://env.okpay.test',
            'okpay.mch_id' => '1000',
            'okpay.secret_key' => 'env-secret',
            'okpay.api_token' => 'env-token',
        ]);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/okpay');
        $this->get('/okpay')->assertRedirect(route('login'));
        $this->get('/okpay/settings')->assertRedirect(route('login'));
        $this->put('/okpay/settings/okpay', ['merchant_id' => '1'])->assertRedirect(route('login'));
        $this->get('/login')->assertOk()->assertSee('No PIN yet');
    }

    public function test_admin_logs_in_with_the_pin(): void
    {
        $admin = User::factory()->create(['password' => '4826']);

        $this->post('/login', ['pin' => '1111'])->assertSessionHasErrors(['pin' => 'Wrong PIN.']);
        $this->post('/login', ['pin' => 'abcd'])->assertSessionHasErrors('pin');
        $this->assertGuest();

        $this->post('/login', ['pin' => '4826'])->assertRedirect(route('okpay.web.index'));
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_locks_for_five_minutes_after_five_wrong_pins(): void
    {
        User::factory()->create(['password' => '4826']);

        foreach (['1000', '1001', '1002', '1003', '1004'] as $wrong) {
            $this->post('/login', ['pin' => $wrong])->assertSessionHasErrors(['pin' => 'Wrong PIN.']);
        }

        // Even the right PIN is refused while locked.
        $this->post('/login', ['pin' => '4826'])->assertSessionHasErrors('pin');
        $this->assertStringContainsString('locked', session('errors')->first('pin'));
        $this->assertGuest();

        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        $this->post('/login', ['pin' => '4826'])->assertRedirect(route('okpay.web.index'));
        $this->assertAuthenticated();
    }

    public function test_setup_link_sets_the_pin_and_works_once(): void
    {
        $link = URL::temporarySignedRoute('admin.setup', now()->addHour(), absolute: false);

        $this->get('/admin/setup?expires=1&signature=forged')->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Set your admin PIN');

        $this->post($link, ['pin' => '1234', 'pin_confirmation' => '1234'])->assertSessionHasErrors('pin');
        $this->post($link, ['pin' => '4826', 'pin_confirmation' => '4827'])->assertSessionHasErrors('pin');

        $this->post($link, ['pin' => '4826', 'pin_confirmation' => '4826'])->assertRedirect(route('okpay.web.settings'));
        $this->assertAuthenticatedAs(User::firstOrFail());
        $this->assertSame(1, User::count());

        $this->post('/logout');
        $this->post($link, ['pin' => '5937', 'pin_confirmation' => '5937'])->assertForbidden();
        $this->get($link)->assertOk()->assertSee('already used');
        $this->post('/login', ['pin' => '4826'])->assertRedirect(route('okpay.web.index'));
    }

    public function test_a_new_setup_link_resets_a_forgotten_pin(): void
    {
        User::factory()->create(['password' => '4826']);
        $link = URL::temporarySignedRoute('admin.setup', now()->addHour(), absolute: false);

        $this->post($link, ['pin' => '5937', 'pin_confirmation' => '5937'])->assertRedirect(route('okpay.web.settings'));
        $this->post('/logout');

        $this->assertSame(1, User::count());
        $this->post('/login', ['pin' => '4826'])->assertSessionHasErrors('pin');
        $this->post('/login', ['pin' => '5937'])->assertRedirect(route('okpay.web.index'));
    }

    public function test_admin_can_change_the_pin_in_settings(): void
    {
        $admin = User::factory()->create(['password' => '4826']);

        $this->actingAs($admin)->put('/okpay/settings/pin', [
            'current_pin' => '0000', 'pin' => '5937', 'pin_confirmation' => '5937',
        ])->assertSessionHasErrors('current_pin');

        $this->actingAs($admin)->put('/okpay/settings/pin', [
            'current_pin' => '4826', 'pin' => '5937', 'pin_confirmation' => '5937',
        ])->assertSessionHasNoErrors()->assertRedirect(route('okpay.web.settings'));

        $this->post('/logout');
        $this->post('/login', ['pin' => '5937'])->assertRedirect(route('okpay.web.index'));
    }

    public function test_admin_link_command_prints_a_working_link(): void
    {
        Artisan::call('okpay:admin-link', ['--minutes' => 5]);
        preg_match('#https?://\S+#', Artisan::output(), $match);
        $this->assertNotEmpty($match);

        $this->get($match[0])->assertOk()->assertSee('Set your admin PIN');

        User::factory()->create();
        Artisan::call('okpay:admin-link', ['--if-none' => true]);
        $this->assertStringContainsString('already set', Artisan::output());
    }

    public function test_settings_are_saved_encrypted_and_override_env(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/okpay/settings')
            ->assertOk()
            ->assertSee('Using the .env value')
            ->assertSee('/api/okpay/callback/payin');

        $this->actingAs($admin)->put('/okpay/settings/okpay', [
            'base_url' => 'https://panel.okpay.test/',
            'merchant_id' => '2000',
            'secret_key' => 'panel-secret',
            'return_url' => '',
        ])->assertRedirect(route('okpay.web.settings', ['gateway' => 'okpay']))->assertSessionHasNoErrors();

        $raw = DB::table('settings')->where('key', 'secret_key')->value('value');
        $this->assertNotSame('panel-secret', $raw);
        $this->assertSame('panel-secret', Setting::find('secret_key')->value);

        // A fresh request reads the saved values, not .env.
        $this->app->forgetScopedInstances();
        $settings = app(PaymentSettings::class);
        $this->assertSame('https://panel.okpay.test', $settings->get('base_url'));
        $this->assertSame('2000', $settings->get('mch_id'));
        $this->assertSame('panel', $settings->source('secret_key'));

        Http::fake(['panel.okpay.test/*' => Http::response(['code' => 0, 'msg' => 'success', 'data' => []])]);
        app(OkPayClient::class)->balance('PKR');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://panel.okpay.test/v1/balance'
            && $request->data()['mchId'] === '2000');

        // Leaving the secret empty keeps the saved one.
        $this->actingAs($admin)->put('/okpay/settings/okpay', [
            'base_url' => 'https://panel.okpay.test', 'merchant_id' => '2001', 'secret_key' => '',
        ])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->assertSame('panel-secret', app(PaymentSettings::class)->get('secret_key'));
        $this->assertSame('2001', app(PaymentSettings::class)->get('mch_id'));
    }

    public function test_api_token_can_be_replaced_from_the_panel(): void
    {
        $admin = User::factory()->create();

        $this->withToken('env-token')->getJson('/api/okpay/orders/none')->assertNotFound();

        $this->actingAs($admin)->post('/okpay/settings/api-token')->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->post('/okpay/settings/api-token', ['confirm' => '1'])->assertSessionHasNoErrors();

        $this->app->forgetScopedInstances();
        $token = app(PaymentSettings::class)->get('api_token');
        $this->assertNotSame('env-token', $token);
        $this->assertSame(48, strlen($token));

        $this->withToken('env-token')->getJson('/api/okpay/orders/none')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/okpay/orders/none')->assertNotFound();
    }
}
