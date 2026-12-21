<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Protects this app's /api/okpay endpoints with OKPAY_API_TOKEN (Bearer token). */
class VerifyOkPayApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('okpay.api_token');

        if ($expected === '') {
            return response()->json(['ok' => false, 'message' => 'OKPAY_API_TOKEN is not set.'], 503);
        }

        if (! hash_equals($expected, (string) $request->bearerToken())) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
