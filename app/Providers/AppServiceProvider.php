<?php

namespace App\Providers;

use App\Services\OkPay\OkPayClient;
use App\Services\OkPay\OkPaySettings;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: saved settings are read once per request (or queued job).
        $this->app->scoped(OkPaySettings::class);
        $this->app->bind(OkPayClient::class, fn () => OkPayClient::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Behind aaPanel's nginx the app is served over HTTPS: make every
        // generated link (forms, redirects) use it too.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
