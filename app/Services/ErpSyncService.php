<?php

namespace App\Services;

use App\Enums\ActualStatus;
use App\Models\ErpMetricMapping;
use App\Models\IntegrationLog;
use App\Models\IntegrationSource;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class ErpSyncService
{
    public function __construct(
        private readonly ErpQueryService $query,
        private readonly ErpApiService $api,
    ) {}

    /**
     * Tarik nilai KPI dari ERP untuk satu periode.
     *
     * Perubahan baris KPI selama proses ini tidak dibroadcast satu per satu;
     * klien hanya menerima satu ringkasan setelah sinkronisasi selesai.
     *
     * @param  array{kpi_codes?: array<int, string>, line?: string|null, approve?: bool, dry_run?: bool, force?: bool}  $options
     * @return array<string, mixed>
     */
    public function syncPeriod(KpiPeriod $period, array $options = []): array
    {
        return RealtimeNotifier::mute(fn (): array => $this->performSync($period, $options));
    }

    /**
     * @param  array{kpi_codes?: array<int, string>, line?: string|null, approve?: bool, dry_run?: bool, force?: bool}  $options
     * @return array<string, mixed>
     */
    private function performSync(KpiPeriod $period, array $options = []): array
    {
        $summary = [
            'period' => $period->label,
            'period_id' => $period->id,
            'driver' => $this->driver(),
            'processed' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'dry_run' => (bool) ($options['dry_run'] ?? false),
            'errors' => [],
        ];

        if (! config('erp.enabled', false)) {
            $summary['errors'][] = 'Integrasi ERP dinonaktifkan (ERP_ENABLED=false).';

            return $summary;
        }

        if (! $period->allowsInput()) {
            $summary['errors'][] = "Periode {$period->label} berstatus {$period->status->label()} dan tidak menerima perubahan data.";

            return $summary;
        }

        $source = $this->source();

        $mappings = ErpMetricMapping::query()
            ->with('kpi')
            ->where('is_active', true)
            ->whereIn('source_type', $this->sourceTypes())
            ->whereHas('kpi', fn ($query) => $query->where('is_active', true))
            ->when(! empty($options['kpi_codes']), fn ($query) => $query->whereHas(
                'kpi',
                fn ($kpi) => $kpi->whereIn('code', $options['kpi_codes']),
            ))
            ->when(! empty($options['line']), function ($query) use ($options) {
                $line = $options['line'];

                $query->where(function ($query) use ($line) {
                    $query->whereHas('kpi', fn ($kpi) => $kpi->whereNull('production_line_id'))
                        ->orWhereHas('kpi.productionLine', fn ($productionLine) => $productionLine->where('code', $line));
                });
            })
            ->orderBy('code')
            ->get();

        $actuals = KpiActual::query()
            ->where('kpi_period_id', $period->id)
            ->get()
            ->keyBy('kpi_id');

        DB::beginTransaction();

        foreach ($mappings as $mapping) {
            $summary['processed']++;

            try {
                $value = $mapping->isApi()
                    ? $this->api->calculate($mapping, $period, $options['line'] ?? null)
                    : $this->query->calculate($mapping, $period, $options['line'] ?? null);

                if ($summary['dry_run']) {
                    $mapping->update([
                        'last_synced_at' => now(),
                        'last_value' => $value,
                        'last_error' => null,
                    ]);
                    $summary['updated']++;

                    continue;
                }

                $actual = $actuals->get($mapping->kpi_id)
                    ?? new KpiActual(['kpi_id' => $mapping->kpi_id, 'kpi_period_id' => $period->id]);

                if ($this->isProtected($actual, $options) || $this->isUnchangedErpValue($actual, $value)) {
                    $summary['skipped']++;
                    $mapping->update([
                        'last_synced_at' => now(),
                        'last_value' => $value,
                        'last_error' => null,
                    ]);

                    continue;
                }

                $status = ($options['approve'] ?? false)
                    ? ActualStatus::Approved
                    : (ActualStatus::tryFrom((string) config('erp.sync_status', 'submitted')) ?? ActualStatus::Submitted);

                $actual->fill([
                    'actual_value' => $value,
                    'note' => 'Sinkron otomatis dari ERP '.now()->locale('id')->translatedFormat('d M Y H:i'),
                    'source' => 'erp',
                    'status' => $status,
                    'submitted_by' => null,
                    'submitted_at' => now(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                ]);
                $actual->save();

                $mapping->update([
                    'last_synced_at' => now(),
                    'last_value' => $value,
                    'last_error' => null,
                ]);

                $summary['updated']++;
            } catch (Throwable $e) {
                $summary['failed']++;
                $summary['errors'][] = "{$mapping->code}: {$e->getMessage()}";

                $mapping->update([
                    'last_error' => mb_substr($e->getMessage(), 0, 1000),
                ]);
            }
        }

        DB::commit();

        $source->update(['last_synced_at' => now()]);

        if ($summary['updated'] > 0 || $summary['failed'] > 0) {
            IntegrationLog::create([
                'integration_source_id' => $source->id,
                'direction' => 'pull',
                'status' => $summary['failed'] > 0 ? 'partial' : 'success',
                'message' => sprintf(
                    'Sinkron ERP periode %s: %d diproses, %d diperbarui, %d dilewati, %d gagal.',
                    $period->label,
                    $summary['processed'],
                    $summary['updated'],
                    $summary['skipped'],
                    $summary['failed'],
                ),
                'payload' => $summary,
                'records_affected' => $summary['updated'],
            ]);
        }

        // Broadcast hanya bila ada data yang berubah atau gagal, agar browser tidak ter-refresh tiap jam tanpa perubahan.
        if ($summary['updated'] > 0 || $summary['failed'] > 0) {
            RealtimeNotifier::broadcast(
                'erp.data-synced',
                array_merge($summary, [
                    'kind' => 'sync',
                    'period' => $period->label,
                    'synced_at' => now()->toISOString(),
                    'socket' => null,
                ])
            );
        }

        return $summary;
    }

    /**
     * Sinkron otomatis dari dashboard bila data sudah melewati TTL.
     */
    public function syncIfStale(KpiPeriod $period): ?array
    {
        if (! config('erp.enabled', false) || ! config('erp.sync_on_dashboard', false)) {
            return null;
        }

        if (! $period->allowsInput()) {
            return null;
        }

        if (! $this->connectionIsAvailable()) {
            return null;
        }

        $source = IntegrationSource::where('name', config('erp.source_name'))->first();
        $ttl = (int) config('erp.cache_ttl', 900);

        if ($source?->last_synced_at?->gt(now()->subSeconds($ttl))) {
            return null;
        }

        $lock = Cache::lock('erp-sync-'.$period->id, 60);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->syncPeriod($period);
        } finally {
            $lock->release();
        }
    }

    public function source(): IntegrationSource
    {
        $driver = $this->driver();
        $isApi = $driver === 'api';

        $source = IntegrationSource::firstOrCreate(
            ['name' => config('erp.source_name', 'ERP EPINDO (project_epindo)')],
            [
                'type' => 'erp',
                'base_url' => $isApi ? $this->api->baseUrl() : config('database.connections.'.config('erp.connection').'.host'),
                'auth_type' => $isApi ? 'api_key' : 'none',
                'mapping' => [
                    'driver' => $driver,
                    'mode' => 'read-only',
                ],
                'is_active' => true,
            ],
        );

        $source->fill([
            'type' => 'erp',
            'base_url' => $isApi ? $this->api->baseUrl() : config('database.connections.'.config('erp.connection').'.host'),
            'auth_type' => $isApi ? 'api_key' : 'none',
            'mapping' => [
                'driver' => $driver,
                'connection' => $isApi ? null : config('erp.connection'),
                'database' => $isApi ? null : config('database.connections.'.config('erp.connection').'.database'),
                'api_endpoint' => $isApi ? $this->api->baseUrl() : null,
                'api_key_configured' => $this->api->isConfigured(),
                'mode' => 'read-only',
            ],
            'is_active' => true,
        ])->save();

        return $source;
    }

    public function driver(): string
    {
        $driver = (string) config('erp.driver', 'api');

        return in_array($driver, ['api', 'database', 'auto'], true) ? $driver : 'api';
    }

    /**
     * @return array<int, string>
     */
    private function sourceTypes(): array
    {
        return match ($this->driver()) {
            'api' => ['api'],
            'database' => ['sql'],
            default => ['api', 'sql'],
        };
    }

    private function isProtected(KpiActual $actual, array $options): bool
    {
        if (! $actual->exists) {
            return false;
        }

        if ($options['force'] ?? false) {
            return false;
        }

        // Data yang sudah disetujui tidak boleh berubah diam-diam, baik
        // berasal dari input manual maupun sinkronisasi ERP sebelumnya.
        return $actual->status === ActualStatus::Approved;
    }

    /**
     * Baris hasil ERP yang nilainya sama tidak ditulis ulang, sehingga status
     * dan catatan reviewer (termasuk status ditolak) tidak hilang tiap sinkron.
     */
    private function isUnchangedErpValue(KpiActual $actual, float $value): bool
    {
        if (! $actual->exists) {
            return false;
        }

        if ($actual->source !== 'erp' || $actual->actual_value === null) {
            return false;
        }

        return abs((float) $actual->actual_value - $value) < 0.00005;
    }

    public function connectionIsAvailable(): bool
    {
        return $this->testConnection()['ok'];
    }

    /**
     * @return array{ok: bool, driver: string, message: string, data_source: ?string, latency_ms: ?int}
     */
    public function testConnection(): array
    {
        $driver = $this->driver();

        if ($driver === 'api' || $driver === 'auto') {
            $result = $this->api->ping();

            if ($result['ok']) {
                return [
                    'ok' => true,
                    'driver' => 'api',
                    'message' => $result['message'],
                    'data_source' => $result['data_source'],
                    'latency_ms' => $result['latency_ms'],
                ];
            }

            if ($driver === 'api') {
                return [
                    'ok' => false,
                    'driver' => 'api',
                    'message' => $result['message'],
                    'data_source' => null,
                    'latency_ms' => $result['latency_ms'],
                ];
            }
        }

        try {
            DB::connection(config('erp.connection'))->getPdo();

            return [
                'ok' => true,
                'driver' => 'database',
                'message' => 'Koneksi database ERP tersedia.',
                'data_source' => null,
                'latency_ms' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'driver' => 'database',
                'message' => $e->getMessage(),
                'data_source' => null,
                'latency_ms' => null,
            ];
        }
    }
}
