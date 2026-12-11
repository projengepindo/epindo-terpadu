<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Peringatan bila data hasil sinkronisasi terlalu tua, misalnya karena jadwal berhenti.
 */
class SyncFreshness
{
    public const STALE_AFTER_HOURS = 3;

    /**
     * Pesan peringatan, atau null bila data masih segar.
     */
    public static function warning(mixed $syncedAt): ?string
    {
        if ($syncedAt === null || $syncedAt === '') {
            return 'Data belum pernah disinkronkan.';
        }

        $syncedAt = Carbon::parse($syncedAt);

        if ($syncedAt->gte(now()->subHours(self::STALE_AFTER_HOURS))) {
            return null;
        }

        return 'Data terakhir disinkronkan '.$syncedAt->locale('id')->diffForHumans()
            .'. Periksa apakah jadwal sinkronisasi (scheduler) berjalan.';
    }
}
