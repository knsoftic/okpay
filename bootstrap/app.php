<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The local mock gateway's API is called server-to-server, like OKPAY.
        $middleware->validateCsrfTokens(except: ['okpay-mock/v1/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never keep these in the session when a form comes back with errors.
        $exceptions->dontFlash([
            'pin', 'pin_confirmation', 'current_pin', 'secret_key', 'okpay.secret_key', 'haoxpay.secret_key',
        ]);

        // Always answer /api/* with JSON (validation errors, 404s, ...).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
