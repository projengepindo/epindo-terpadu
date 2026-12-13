<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi endpoint Engineering AI Agent.
 *
 * - Sesi web (browser) memakai user yang sedang login.
 * - Klien API memakai X-API-Key / Bearer yang cocok dengan EPINDO_API_KEY,
 *   lalu dipetakan ke user sistem lewat ENG_AI_SYSTEM_USER_ID agar jejak
 *   query, session, dan feedback tetap tercatat atas nama user yang valid.
 */
class EngAiAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }

        $configuredKey = (string) env('EPINDO_API_KEY', '');
        $provided = (string) ($request->header('X-API-Key') ?: $request->bearerToken() ?: '');

        if ($configuredKey === '' || $provided === '' || ! hash_equals($configuredKey, $provided)) {
            return response()->json([
                'ok' => false,
                'message' => 'Unauthenticated. Login ke dashboard EPINDO atau kirim header X-API-Key yang valid.',
            ], 401);
        }

        $systemUserId = (int) config('eng_ai.system_user_id', 0);
        $systemUser = $systemUserId > 0 ? User::query()->find($systemUserId) : null;

        if (! $systemUser) {
            return response()->json([
                'ok' => false,
                'message' => 'ENG_AI_SYSTEM_USER_ID belum diset atau user tidak ditemukan; klien API belum bisa memakai Engineering AI.',
            ], 503);
        }

        Auth::setUser($systemUser);

        return $next($request);
    }
}
