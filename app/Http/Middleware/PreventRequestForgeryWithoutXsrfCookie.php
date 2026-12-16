<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Verifikasi CSRF tetap aktif, tetapi cookie XSRF-TOKEN tidak dikirim.
 *
 * Database dan host yang sama dipakai bersama aplikasi eaisy-v2, yang membaca
 * cookie XSRF-TOKEN miliknya sendiri. Dua aplikasi di host yang sama saling
 * menimpa cookie tersebut dan memicu error 419 di eaisy-v2. Aplikasi ini hanya
 * memakai token dari meta csrf-token dan header X-CSRF-TOKEN, sehingga cookie
 * tidak diperlukan.
 */
class PreventRequestForgeryWithoutXsrfCookie extends PreventRequestForgery
{
    public function shouldAddXsrfTokenCookie()
    {
        return false;
    }
}
