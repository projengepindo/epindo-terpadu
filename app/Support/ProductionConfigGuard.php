<?php

namespace App\Support;

use RuntimeException;

/**
 * Menolak boot di production bila konfigurasi contoh dari .env.example masih terpakai.
 */
class ProductionConfigGuard
{
    /** Secret Reverb contoh yang ada di repo; siapa pun bisa menerbitkan event dengannya. */
    public const DEFAULT_REVERB_SECRET = 'epindo-secret';

    /**
     * @throws RuntimeException Bila production memakai APP_DEBUG=true atau secret Reverb contoh.
     */
    public static function assertSafe(bool $isProduction, bool $appDebug, ?string $reverbSecret): void
    {
        if (! $isProduction) {
            return;
        }

        if ($appDebug) {
            throw new RuntimeException('Konfigurasi ditolak di production: APP_DEBUG harus false.');
        }

        if ($reverbSecret === self::DEFAULT_REVERB_SECRET) {
            throw new RuntimeException('Konfigurasi ditolak di production: REVERB_APP_SECRET masih memakai nilai contoh. Isi dengan nilai acak.');
        }
    }
}
