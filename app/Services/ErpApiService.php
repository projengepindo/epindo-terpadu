<?php

namespace App\Services;

use App\Models\ErpMetricMapping;
use App\Models\KpiPeriod;
use InvalidArgumentException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Pembaca data ERP lokal untuk modul KPI.
 *
 * Sebelum penggabungan aplikasi, kelas ini adalah klien HTTP ke REST API
 * ERP. Setelah ERP dan KPI berada dalam satu aplikasi + satu database,
 * kelas ini memanggil EpindoTableApiService secara langsung sehingga tidak
 * ada latensi jaringan, tidak perlu API key, dan data selalu real-time.
 *
 * Bentuk respons dipertahankan sama dengan REST API lama agar seluruh
 * pemetaan KPI (erp_metric_mappings) tetap bekerja tanpa perubahan.
 */
class ErpApiService
{
    /** @var array<string, array<string, mixed>> */
    private array $responses = [];

    public function __construct(
        private readonly EpindoTableApiService $tableApi,
    ) {}

    public function baseUrl(): string
    {
        return 'internal://epindo-erp-kpi';
    }

    public function isConfigured(): bool
    {
        // Data ERP kini berada di database aplikasi yang sama.
        return true;
    }

    /**
     * @return array{ok: bool, message: string, data_source: ?string, latency_ms: ?int}
     */
    public function ping(): array
    {
        $started = microtime(true);

        try {
            $payload = $this->request('catalog');

            return [
                'ok' => true,
                'message' => (string) ($payload['service'] ?? 'EPINDO Table API'),
                'data_source' => isset($payload['data_source']) ? (string) $payload['data_source'] : null,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
                'data_source' => null,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function request(string $endpoint, ?int $year = null, ?int $month = null, ?string $line = null): array
    {
        $endpoint = trim($endpoint, '/');

        if (! in_array($endpoint, config('erp.api.endpoints', []), true)) {
            throw new InvalidArgumentException("Endpoint API [{$endpoint}] tidak termasuk allowlist integrasi.");
        }

        $query = array_filter([
            'year' => $year,
            'month' => $month,
            'line' => $line,
        ], fn ($value) => $value !== null && $value !== '');

        $cacheKey = $endpoint.'?'.http_build_query($query);

        if (isset($this->responses[$cacheKey])) {
            return $this->responses[$cacheKey];
        }

        $year ??= (int) now()->year;
        $month ??= (int) now()->month;
        $line = $line ?: 'ALL';

        $ttl = app()->runningUnitTests() ? 0 : (int) config('erp.api_cache_ttl', 120);

        $payload = $ttl > 0
            ? Cache::remember('erp.api.'.$cacheKey.'.'.$year.'.'.$month.'.'.$line, $ttl, fn () => $this->fetch($endpoint, $year, $month, $line))
            : $this->fetch($endpoint, $year, $month, $line);

        if (($payload['ok'] ?? false) !== true) {
            throw new RuntimeException("Sumber data ERP {$endpoint} mengembalikan status tidak OK.");
        }

        return $this->responses[$cacheKey] = $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $endpoint, int $year, int $month, string $line): array
    {
        return match ($endpoint) {
            'catalog' => $this->tableApi->catalog(),
            'forecast-hours' => $this->tableApi->forecastAndHours($year, $month, $line),
            'customer-incoming' => $this->tableApi->customerIncoming($year, $month, $line),
            'production-capacity' => $this->tableApi->productionCapacity($year, $month, $line),
            'jig-availability' => $this->tableApi->jigAvailability($year, $month, $line),
            'manpower' => $this->tableApi->manpower($year, $month, $line),
            'maintenance-downtime' => $this->tableApi->maintenanceDowntime($year, $month, $line),
            'quality-ng' => $this->tableApi->qualityNg($year, $month, $line),
            'qcpc-chemical' => $this->tableApi->qcpcChemical($year, $month, $line),
            'qcpc-parameters' => $this->tableApi->qcpcParameters($year, $month, $line),
            'oee-analytics' => $this->tableApi->oeeAnalytics($year, $month, $line),
            default => throw new InvalidArgumentException("Endpoint [{$endpoint}] belum diimplementasikan secara lokal."),
        };
    }

    public function calculate(ErpMetricMapping $mapping, KpiPeriod $period, ?string $line = null): float
    {
        $endpoint = (string) $mapping->api_endpoint;

        if ($endpoint === '') {
            throw new InvalidArgumentException("Mapping {$mapping->code} belum memiliki api_endpoint.");
        }

        $scope = (string) ($mapping->api_scope ?: 'summary');

        if (! in_array($scope, config('erp.api.scopes', []), true)) {
            throw new InvalidArgumentException("Scope API [{$scope}] tidak didukung.");
        }

        $targetLine = $mapping->api_line ?: $line;
        $requestLine = $scope === 'record'
            ? ($mapping->api_line ?: $line)
            : $line;

        $payload = $this->request(
            $endpoint,
            $period->year,
            $period->month,
            $requestLine,
        );

        $value = match ($scope) {
            'summary' => data_get($payload, 'summary.'.$mapping->api_field),
            'overall' => data_get($payload, 'oee.overall.'.$mapping->api_field),
            'record' => $this->recordValue($payload, $mapping, $targetLine),
            default => null,
        };

        if (! is_numeric($value)) {
            throw new RuntimeException(sprintf(
                'Nilai API %s.%s%s tidak ditemukan untuk periode %s%s.',
                $endpoint,
                $scope,
                $mapping->api_field ? '.'.$mapping->api_field : '',
                $period->label,
                $targetLine ? ' line '.$targetLine : '',
            ));
        }

        $result = (float) $value;
        $divisor = (float) $mapping->result_divisor;
        $result = $divisor != 0.0 ? $result / $divisor : $result;
        $result *= (float) $mapping->result_multiplier;

        return round($result, 4);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordValue(array $payload, ErpMetricMapping $mapping, ?string $line): mixed
    {
        $records = $payload['records'] ?? null;

        if (! is_array($records)) {
            return null;
        }

        $records = array_values(array_filter($records, 'is_array'));
        $field = (string) $mapping->api_field;

        if ($field === '') {
            throw new InvalidArgumentException("Mapping {$mapping->code} belum memiliki api_field.");
        }

        if ($line !== null) {
            foreach ($records as $record) {
                if (strcasecmp((string) ($record['line'] ?? ''), $line) === 0) {
                    return $record[$field] ?? null;
                }
            }

            return null;
        }

        $values = [];

        foreach ($records as $record) {
            if (isset($record[$field]) && is_numeric($record[$field])) {
                $values[] = (float) $record[$field];
            }
        }

        if ($values === []) {
            return null;
        }

        $aggregate = $mapping->api_aggregate ?: 'first';

        if (! in_array($aggregate, config('erp.api.aggregates', []), true)) {
            throw new InvalidArgumentException("Agregasi API [{$aggregate}] tidak didukung.");
        }

        return match ($aggregate) {
            'avg' => array_sum($values) / count($values),
            'sum' => array_sum($values),
            'min' => min($values),
            'max' => max($values),
            'count' => count($values),
            default => $values[0],
        };
    }
}
