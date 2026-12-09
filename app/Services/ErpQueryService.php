<?php

namespace App\Services;

use App\Models\ErpMetricMapping;
use App\Models\KpiPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Menjalankan pemetaan KPI → tabel ERP secara read-only.
 *
 * Spesifikasi pemetaan (numerator / denominator):
 * [
 *   'table'        => 'nama_tabel',
 *   'date_column'  => 'tgl',              // null bila filter memakai bulan/tahun
 *   'value_column' => 'kolom_nilai',      // null / '*' untuk COUNT(*)
 *   'aggregation'  => 'sum|count|avg|min|max|distinct_count',
 *   'filters'      => [
 *       ['column' => 'line', 'operator' => '=', 'value' => 'PZ6'],
 *   ],
 *   'joins'        => [
 *       ['table' => 'laporan_spv', 'first' => 'isi_laporan_spv.id_laporan',
 *        'second' => 'laporan_spv.id', 'type' => 'inner'],
 *   ],
 * ]
 *
 * Nilai filter mendukung placeholder: {year}, {month}, {period}, {date_start},
 * {date_end}, dan {line}.
 */
class ErpQueryService
{
    /**
     * @return array<string, mixed>
     */
    public function validateMapping(ErpMetricMapping $mapping): array
    {
        $errors = [];

        try {
            $this->validateSpec($mapping->numerator);
        } catch (InvalidArgumentException $e) {
            $errors[] = 'Numerator: '.$e->getMessage();
        }

        if ($mapping->denominator !== null) {
            try {
                $this->validateSpec($mapping->denominator);
            } catch (InvalidArgumentException $e) {
                $errors[] = 'Denominator: '.$e->getMessage();
            }
        }

        if (! in_array($mapping->result_type, ['value', 'ratio', 'percent', 'ppm'], true)) {
            $errors[] = 'result_type harus value, ratio, percent, atau ppm.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function validateSpec(array $spec): void
    {
        $allowlist = config('erp.allowlist', []);

        $table = $spec['table'] ?? null;

        if (! is_string($table) || $table === '') {
            throw new InvalidArgumentException('tabel wajib diisi.');
        }

        if (! array_key_exists($table, $allowlist)) {
            throw new InvalidArgumentException("tabel [{$table}] tidak termasuk allowlist ERP.");
        }

        $aggregation = $spec['aggregation'] ?? 'sum';

        if (! in_array($aggregation, ['sum', 'count', 'avg', 'min', 'max', 'distinct_count'], true)) {
            throw new InvalidArgumentException("agregasi [{$aggregation}] tidak didukung.");
        }

        $valueColumn = $spec['value_column'] ?? null;

        if ($aggregation === 'count' && ($valueColumn === null || $valueColumn === '*')) {
            // COUNT(*)
        } else {
            if (! is_string($valueColumn) || $valueColumn === '') {
                throw new InvalidArgumentException("value_column wajib diisi untuk agregasi {$aggregation}.");
            }

            $this->assertColumn($table, $valueColumn, $this->joinedTables($spec));
        }

        $dateColumn = $spec['date_column'] ?? null;

        if ($dateColumn !== null) {
            $this->assertColumn($table, $dateColumn, $this->joinedTables($spec));
        }

        foreach ($spec['joins'] ?? [] as $join) {
            $this->validateJoin($table, $join, $allowlist);
        }

        foreach ($spec['filters'] ?? [] as $filter) {
            $this->validateFilter($table, $filter, $this->joinedTables($spec));
        }
    }

    public function calculate(ErpMetricMapping $mapping, KpiPeriod $period, ?string $line = null): float
    {
        $errors = $this->validateMapping($mapping);

        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $numerator = $this->aggregate($mapping->numerator, $period, $line);
        $denominator = $mapping->denominator !== null
            ? $this->aggregate($mapping->denominator, $period, $line)
            : null;

        $result = match ($mapping->result_type) {
            'percent' => $this->divide($numerator, $denominator) * 100,
            'ppm' => $this->divide($numerator, $denominator) * 1_000_000,
            'ratio' => $this->divide($numerator, $denominator),
            default => $numerator,
        };

        $divisor = (float) $mapping->result_divisor;
        $result = $divisor != 0.0 ? $result / $divisor : $result;
        $result *= (float) $mapping->result_multiplier;

        return round($result, 4);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function aggregate(array $spec, KpiPeriod $period, ?string $line = null): float
    {
        $query = $this->buildQuery($spec, $period, $line);

        $aggregation = $spec['aggregation'] ?? 'sum';
        $column = $spec['value_column'] ?? null;
        $column = ($column === null || $column === '*') ? null : $column;

        $value = match ($aggregation) {
            'count' => $column === null ? $query->count() : $query->count($column),
            'avg' => $query->avg($column),
            'min' => $query->min($column),
            'max' => $query->max($column),
            'distinct_count' => $query->distinct()->count($column),
            default => $query->sum($column),
        };

        return $value === null ? 0.0 : (float) $value;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function buildQuery(array $spec, KpiPeriod $period, ?string $line = null): Builder
    {
        $connection = (string) config('erp.connection', 'erp');
        $query = DB::connection($connection)->table($spec['table']);

        foreach ($spec['joins'] ?? [] as $join) {
            $method = ($join['type'] ?? 'inner') === 'left' ? 'leftJoin' : 'join';
            $query->{$method}($join['table'], $join['first'], '=', $join['second']);
        }

        $dateColumn = $spec['date_column'] ?? null;

        if ($dateColumn !== null) {
            $start = CarbonImmutable::createFromDate($period->year, $period->month, 1)->startOfMonth();
            $end = $start->addMonth();

            $query->where($dateColumn, '>=', $start->toDateString())
                ->where($dateColumn, '<', $end->toDateString());
        }

        $allowedLineColumns = array_values(array_filter(
            array_merge([$spec['table']], $this->joinedTables($spec)),
            fn (string $table) => in_array('line', config("erp.allowlist.{$table}", []), true),
        ));

        $hasExplicitLineFilter = collect($spec['filters'] ?? [])->contains(
            fn (array $filter) => ($filter['column'] ?? null) === 'line'
                || str_ends_with((string) ($filter['column'] ?? ''), '.line'),
        );

        if ($line !== null && ! $hasExplicitLineFilter && $allowedLineColumns !== []) {
            $query->where($allowedLineColumns[0].'.line', $line);
        }

        foreach ($spec['filters'] ?? [] as $filter) {
            $this->applyFilter($query, $filter, $period, $line);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function applyFilter(Builder $query, array $filter, KpiPeriod $period, ?string $line): void
    {
        $column = $filter['column'];
        $operator = $filter['operator'] ?? '=';
        $value = $this->resolvePlaceholders($filter['value'] ?? null, $period, $line);

        match ($operator) {
            'null' => $query->whereNull($column),
            'not_null' => $query->whereNotNull($column),
            'in' => $query->whereIn($column, (array) $value),
            'not_in' => $query->whereNotIn($column, (array) $value),
            'like' => $query->where($column, 'like', (string) $value),
            'not_like' => $query->where($column, 'not like', (string) $value),
            default => $query->where($column, $operator, $value),
        };
    }

    private function divide(float $numerator, ?float $denominator): float
    {
        if ($denominator === null || $denominator == 0.0) {
            return 0.0;
        }

        return $numerator / $denominator;
    }

    /**
     * @return array<int, string>
     */
    private function joinedTables(array $spec): array
    {
        return array_map(fn (array $join) => $join['table'], $spec['joins'] ?? []);
    }

    /**
     * @param  array<int, string>  $joinedTables
     */
    private function assertColumn(string $baseTable, string $column, array $joinedTables = []): void
    {
        $table = $baseTable;
        $name = $column;

        if (str_contains($column, '.')) {
            [$table, $name] = explode('.', $column, 2);
        }

        if ($table !== $baseTable && ! in_array($table, $joinedTables, true)) {
            throw new InvalidArgumentException("tabel [{$table}] tidak termasuk join pada spesifikasi.");
        }

        $columns = config("erp.allowlist.{$table}", []);

        if (! in_array($name, $columns, true)) {
            throw new InvalidArgumentException("kolom [{$column}] tidak termasuk allowlist tabel {$table}.");
        }
    }

    /**
     * @param  array<string, mixed>  $join
     * @param  array<string, array<int, string>>  $allowlist
     */
    private function validateJoin(string $baseTable, array $join, array $allowlist): void
    {
        $table = $join['table'] ?? null;

        if (! is_string($table) || ! array_key_exists($table, $allowlist)) {
            throw new InvalidArgumentException('tabel join tidak termasuk allowlist ERP.');
        }

        if (! in_array($join['type'] ?? 'inner', ['inner', 'left'], true)) {
            throw new InvalidArgumentException('tipe join harus inner atau left.');
        }

        $tables = array_merge([$baseTable], $this->joinedTables(['joins' => [$join]]));

        foreach (['first', 'second'] as $key) {
            $column = $join[$key] ?? null;

            if (! is_string($column) || ! str_contains($column, '.')) {
                throw new InvalidArgumentException("join.{$key} harus berupa kolom bertabel (tabel.kolom).");
            }

            [$columnTable, $columnName] = explode('.', $column, 2);

            if (! in_array($columnTable, $tables, true)) {
                throw new InvalidArgumentException("join.{$key} merujuk tabel yang tidak dikenal.");
            }

            if (! in_array($columnName, $allowlist[$columnTable], true)) {
                throw new InvalidArgumentException("join.{$key} merujuk kolom yang tidak diizinkan.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filter
     * @param  array<int, string>  $joinedTables
     */
    private function validateFilter(string $baseTable, array $filter, array $joinedTables): void
    {
        $operator = $filter['operator'] ?? '=';

        if (! in_array($operator, config('erp.operators', []), true)) {
            throw new InvalidArgumentException("operator filter [{$operator}] tidak didukung.");
        }

        if (! isset($filter['column']) || ! is_string($filter['column'])) {
            throw new InvalidArgumentException('filter.column wajib diisi.');
        }

        $this->assertColumn($baseTable, $filter['column'], $joinedTables);

        if (in_array($operator, ['in', 'not_in'], true) && ! is_array($filter['value'] ?? null)) {
            throw new InvalidArgumentException("filter {$operator} membutuhkan array value.");
        }
    }

    private function resolvePlaceholders(mixed $value, KpiPeriod $period, ?string $line): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->resolvePlaceholders($item, $period, $line), $value);
        }

        if (! is_string($value)) {
            return $value;
        }

        $start = CarbonImmutable::createFromDate($period->year, $period->month, 1)->startOfMonth();

        return str_replace(
            ['{year}', '{month}', '{period}', '{date_start}', '{date_end}', '{line}'],
            [
                (string) $period->year,
                (string) $period->month,
                sprintf('%04d-%02d', $period->year, $period->month),
                $start->toDateString(),
                $start->addMonth()->toDateString(),
                (string) $line,
            ],
            $value,
        );
    }
}
