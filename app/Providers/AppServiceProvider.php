<?php

namespace App\Providers;

use App\Models\User;
use App\Services\HaoxPay\HaoxPayClient;
use App\Services\OkPay\OkPayClient;
use App\Services\Payments\PaymentSettings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The main account's settings. Scoped: read once per request (or queued job).
        $this->app->scoped(PaymentSettings::class);
        $this->app->bind(OkPayClient::class, fn ($app) => OkPayClient::fromSettings($app->make(PaymentSettings::class)));
        $this->app->bind(HaoxPayClient::class, fn ($app) => HaoxPayClient::fromSettings($app->make(PaymentSettings::class)));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // {account} and {workspace} in admin URLs: an account the admin created, never the admin.
        foreach (['account', 'workspace'] as $parameter) {
            Route::bind($parameter, fn (string $id) => User::accounts()->findOrFail($id));
        }

        // Behind aaPanel's nginx the app is served over HTTPS: make every
        // generated link (forms, redirects) use it too.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
