<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\OkPay\OkPayClient;
use App\Services\OkPay\OkPaySettings;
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
        $this->put('/okpay/settings', ['mch_id' => '1'])->assertRedirect(route('login'));
        $this->get('/login')->assertOk()->assertSee('No admin yet');
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => 'correct-horse-1']);

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'correct-horse-1'])
            ->assertRedirect(route('okpay.web.index'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_setup_link_creates_an_admin_and_works_once(): void
    {
        $link = URL::temporarySignedRoute('admin.setup', now()->addHour(), absolute: false);
        $form = [
            'name' => 'Owner', 'email' => 'Owner@Example.com',
            'password' => 'a-long-password', 'password_confirmation' => 'a-long-password',
        ];

        $this->get('/admin/setup?expires=1&signature=forged')->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Set your admin login');

        $this->post($link, $form)->assertRedirect(route('okpay.web.settings'));
        $user = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post($link, ['password' => 'another-password', 'password_confirmation' => 'another-password'] + $form)
            ->assertForbidden();
        $this->get($link)->assertOk()->assertSee('already used');
        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'a-long-password'])
            ->assertRedirect(route('okpay.web.index'));
    }

    public function test_admin_link_command_prints_a_working_link(): void
    {
        Artisan::call('okpay:admin-link', ['--minutes' => 5]);
        preg_match('#https?://\S+#', Artisan::output(), $match);
        $this->assertNotEmpty($match);

        $this->get($match[0])->assertOk()->assertSee('Set your admin login');

        User::factory()->create();
        Artisan::call('okpay:admin-link', ['--if-none' => true]);
        $this->assertStringContainsString('already exists', Artisan::output());
    }

    public function test_settings_are_saved_encrypted_and_override_env(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/okpay/settings')
            ->assertOk()
            ->assertSee('Now taken from .env')
            ->assertSee('/api/okpay/callback/payin');

        $this->actingAs($admin)->put('/okpay/settings', [
            'base_url' => 'https://panel.okpay.test/',
            'mch_id' => '2000',
            'secret_key' => 'panel-secret',
            'return_url' => '',
        ])->assertRedirect(route('okpay.web.settings'))->assertSessionHasNoErrors();

        $raw = DB::table('settings')->where('key', 'secret_key')->value('value');
        $this->assertNotSame('panel-secret', $raw);
        $this->assertSame('panel-secret', Setting::find('secret_key')->value);

        // A fresh request reads the saved values, not .env.
        $this->app->forgetScopedInstances();
        $settings = app(OkPaySettings::class);
        $this->assertSame('https://panel.okpay.test', $settings->get('base_url'));
        $this->assertSame('2000', $settings->get('mch_id'));
        $this->assertSame('panel', $settings->source('secret_key'));

        Http::fake(['panel.okpay.test/*' => Http::response(['code' => 0, 'msg' => 'success', 'data' => []])]);
        app(OkPayClient::class)->balance('PKR');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://panel.okpay.test/v1/balance'
            && $request->data()['mchId'] === '2000');

        // Leaving the secret empty keeps the saved one.
        $this->actingAs($admin)->put('/okpay/settings', [
            'base_url' => 'https://panel.okpay.test', 'mch_id' => '2001', 'secret_key' => '',
        ])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->assertSame('panel-secret', app(OkPaySettings::class)->get('secret_key'));
        $this->assertSame('2001', app(OkPaySettings::class)->get('mch_id'));
    }

    public function test_api_token_can_be_replaced_from_the_panel(): void
    {
        $admin = User::factory()->create();

        $this->withToken('env-token')->getJson('/api/okpay/orders/none')->assertNotFound();

        $this->actingAs($admin)->post('/okpay/settings/api-token')->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->post('/okpay/settings/api-token', ['confirm' => '1'])->assertSessionHasNoErrors();

        $this->app->forgetScopedInstances();
        $token = app(OkPaySettings::class)->get('api_token');
        $this->assertNotSame('env-token', $token);
        $this->assertSame(48, strlen($token));

        $this->withToken('env-token')->getJson('/api/okpay/orders/none')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/okpay/orders/none')->assertNotFound();
    }
}
