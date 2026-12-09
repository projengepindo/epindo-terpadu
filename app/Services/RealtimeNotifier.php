<?php

namespace App\Services;

use App\Models\KpiActual;
use App\Models\KpiTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pengirim notifikasi perubahan data secara real-time melalui WebSocket.
 *
 * Dipakai oleh observer model (perubahan lokal) dan oleh ErpSyncService
 * (hasil sinkronisasi). Pengiriman dilakukan langsung tanpa antrian agar
 * tidak bergantung pada queue worker.
 */
class RealtimeNotifier
{
    private static bool $muted = false;

    /**
     * Jalankan callback tanpa mengirim broadcast perubahan model.
     * Berguna saat sinkronisasi massal agar klien hanya menerima satu
     * ringkasan, bukan ratusan event per baris.
     */
    public static function mute(callable $callback): mixed
    {
        $previous = self::$muted;
        self::$muted = true;

        try {
            return $callback();
        } finally {
            self::$muted = $previous;
        }
    }

    public static function isMuted(): bool
    {
        return self::$muted;
    }

    public static function modelChanged(Model $model, string $action): void
    {
        if (self::$muted || ! config('realtime.enabled', true)) {
            return;
        }

        $meta = (array) config('realtime.models.'.get_class($model), []);

        self::broadcast((string) config('realtime.event', 'erp.data-changed'), [
            'kind' => 'model',
            'model' => class_basename($model),
            'label' => $meta['label'] ?? Str::headline(class_basename($model)),
            'action' => $action,
            'action_label' => self::actionLabel($action),
            'id' => $model->getKey(),
            'title' => self::title($model, $meta),
            'actor' => auth()->user()?->name ?? 'Sistem',
            'actor_id' => auth()->id(),
            'changed_at' => now()->toISOString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function broadcast(string $event, array $payload): void
    {
        if (! config('realtime.enabled', true)) {
            return;
        }

        try {
            Broadcast::connection((string) config('realtime.connection', 'reverb'))
                ->broadcast([(string) config('realtime.channel', 'erp.sync')], $event, $payload);
        } catch (Throwable $e) {
            // Server WebSocket yang sedang mati tidak boleh menggagalkan
            // penyimpanan data pengguna.
            Log::warning('Gagal mengirim broadcast realtime: '.$e->getMessage(), [
                'event' => $event,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private static function title(Model $model, array $meta): ?string
    {
        $attribute = $meta['title'] ?? null;

        if (is_string($attribute) && $attribute !== '') {
            $value = data_get($model, $attribute);

            if (filled($value)) {
                return (string) $value;
            }
        }

        // KPI target/actual tidak punya nama sendiri: tampilkan nama KPI
        // beserta periode agar notifikasi tetap informatif.
        if ($model instanceof KpiActual || $model instanceof KpiTarget) {
            $name = $model->kpi?->name;
            $period = $model->period?->label;

            if ($name) {
                return trim($name.($period ? " ({$period})" : ''));
            }
        }

        foreach (['number', 'nomor', 'code', 'name', 'label', 'reference', 'title'] as $fallback) {
            $value = $model->getAttribute($fallback);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    private static function actionLabel(string $action): string
    {
        return match ($action) {
            'created' => 'ditambahkan',
            'updated' => 'diperbarui',
            'deleted' => 'dihapus',
            default => $action,
        };
    }
}
