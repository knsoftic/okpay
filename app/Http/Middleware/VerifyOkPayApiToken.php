<?php

namespace App\Http\Middleware;

use App\Services\Payments\PaymentSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Protects this app's /api/okpay endpoints with the API token (Bearer) from Settings or OKPAY_API_TOKEN. */
class VerifyOkPayApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) app(PaymentSettings::class)->get('api_token');

        if ($expected === '') {
            return response()->json(['ok' => false, 'message' => 'The API token is not set (admin panel Settings).'], 503);
        }

        if (! hash_equals($expected, (string) $request->bearerToken())) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
