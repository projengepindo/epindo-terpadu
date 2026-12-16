<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows access to EPINDO Analytics APIs for either:
 * 1) Authenticated web session users (browser dashboard), OR
 * 2) External BI / AI / ERP clients providing a matching `X-API-Key` or `Authorization: Bearer` token
 *    configured via `EPINDO_API_KEY` in `.env`.
 */
class AllowSessionOrApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            if (! (Auth::user()?->is_active ?? true)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Akun Anda tidak aktif.',
                ], 403);
            }

            return $next($request);
        }

        $configuredKey = (string) config('erp.api.inbound_key', '');
        if ($configuredKey !== '') {
            $provided = (string) ($request->header('X-API-Key') ?: $request->bearerToken() ?: '');
            if ($provided !== '' && hash_equals($configuredKey, $provided)) {
                return $next($request);
            }
        }

        return response()->json([
            'ok' => false,
            'message' => 'Unauthenticated. Login ke dashboard EPINDO atau kirim header X-API-Key yang valid.',
        ], 401);
    }
}
