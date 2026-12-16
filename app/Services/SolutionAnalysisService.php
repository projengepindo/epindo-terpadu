<?php

namespace App\Services;

use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Models\SolutionAnalysisSyncLog;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Service jadwal & sinkronisasi analisa larutan (FES-PLB-0-002).
 *
 * Tanggung jawab:
 *  - Generate item harian dari master `solution_analysis_schedules`
 *    berdasarkan kode frekuensi (O/OO/OOO/OOOO) pada hari yang berlaku.
 *  - Menghitung verdict (pass/fail/warning) dari batas min/max.
 *  - Sinkronisasi hasil dari tabel ERP `project_epindo`:
 *      utama   : `hasil_analisa` + `item_hasil_analisa` (+ `proses_chemical`).
 *      tambahan: `checksheet_ph`, `monitor_temperatures`, `checksheet_ampere`.
 *  - Menulis jejak sinkronisasi ke `solution_analysis_sync_logs`.
 */
class SolutionAnalysisService
{
    /** Pemetaan kode line internal -> alias line pada database ERP. */
    private const LINE_ALIASES = [
        'PZ6' => ['PZ6'],
        'PZIR' => ['PZIR'],
        'PN1' => ['PN1', 'NIKEL'],
        'PBR' => ['PBR', 'BARREL'],
        'PHC' => ['PHC', 'PHC1'],
        'PEN' => ['PEN'],
    ];

    /** Tabel checksheet ERP tambahan: [tabel, kolom nilai, kata kunci check point]. */
    private const CHECKSHEET_SOURCES = [
        ['table' => 'checksheet_ph', 'value_column' => 'pH', 'keywords' => ['ph']],
        ['table' => 'monitor_temperatures', 'value_column' => 'temperature', 'keywords' => ['temperature', 'suhu', 'temp']],
        ['table' => 'checksheet_ampere', 'value_column' => 'ampere', 'keywords' => ['ampere', 'arus', 'amp']],
    ];

    public function __construct(private readonly QaScheduleService $qaScheduleService)
    {
    }

    /**
     * Generate item analisa untuk satu tanggal.
     *
     * @return int Jumlah item baru yang dibuat
     */
    public function generateDaily(?Carbon $date = null): int
    {
        $date = ($date ?? today())->copy()->startOfDay();

        if (! $this->qaScheduleService->isWorkingDay($date)) {
            return 0;
        }

        $dayCode = $date->format('D'); // Mon, Tue, ..., Sun
        $schedules = SolutionAnalysisSchedule::query()
            ->where('is_active', true)
            ->get();

        $created = 0;

        foreach ($schedules as $schedule) {
            $count = $schedule->testCountOn($dayCode);

            if ($count < 1) {
                continue;
            }

            for ($sequence = 1; $sequence <= $count; $sequence++) {
                $shift = $count === 1 ? 'Harian' : 'Tes '.$sequence;

                $exists = SolutionAnalysisItem::query()
                    ->where('solution_analysis_schedule_id', $schedule->id)
                    ->whereDate('test_date', $date->toDateString())
                    ->where('shift', $shift)
                    ->exists();

                if ($exists) {
                    continue;
                }

                SolutionAnalysisItem::create([
                    'solution_analysis_schedule_id' => $schedule->id,
                    'test_date' => $date->toDateString(),
                    'shift' => $shift,
                    'status' => 'pending',
                ]);

                $created++;
            }
        }

        return $created;
    }

    /**
     * Generate item untuk rentang tanggal (inklusif).
     *
     * @return int Jumlah item baru
     */
    public function generateRange(Carbon $from, Carbon $to): int
    {
        $created = 0;
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($cursor->lessThanOrEqualTo($end)) {
            $created += $this->generateDaily($cursor);
            $cursor->addDay();
        }

        return $created;
    }

    /**
     * Hitung verdict berdasarkan batas min/max.
     * Bernilai null jika hasil atau batas belum tersedia.
     */
    public function computeVerdict(?float $value, ?float $min, ?float $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $hasMax = $max !== null && $max > 0;

        if ($min === null && ! $hasMax) {
            return null;
        }

        if (($min !== null && $value < $min) || ($hasMax && $value > $max)) {
            return 'fail';
        }

        // Warning bila mendekati batas (5% rentang spesifikasi).
        if ($min !== null && $hasMax && $max > $min) {
            $margin = ($max - $min) * 0.05;

            if ($value <= $min + $margin || $value >= $max - $margin) {
                return 'warning';
            }
        }

        return 'pass';
    }

    /**
     * Simpan hasil pengukuran manual pada satu item.
     */
    public function saveResult(SolutionAnalysisItem $item, array $data, ?int $userId = null): SolutionAnalysisItem
    {
        $schedule = $item->schedule;
        $value = isset($data['actual_value']) && $data['actual_value'] !== ''
            ? (float) $data['actual_value']
            : null;

        $min = $schedule?->min_value !== null ? (float) $schedule->min_value : null;
        $max = $schedule?->max_value !== null ? (float) $schedule->max_value : null;

        $item->fill([
            'status' => 'done',
            'actual_value' => $value,
            'verdict' => $this->computeVerdict($value, $min, $max),
            'notes' => $data['notes'] ?? $item->notes,
            'executed_at' => now(),
            'executed_by' => $userId,
        ])->save();

        return $item;
    }

    /**
     * Tandai item terlewat (tidak diuji).
     */
    public function skip(SolutionAnalysisItem $item, ?string $reason = null): SolutionAnalysisItem
    {
        $item->update([
            'status' => 'skipped',
            'notes' => $reason ?: $item->notes,
        ]);

        return $item;
    }

    /**
     * Sinkronisasi hasil analisa dari `hasil_analisa` + `item_hasil_analisa`.
     *
     * @return array{read:int, synced:int, failed:int, lines:array<string,int>}
     */
    public function syncFromLab(?Carbon $date = null): array
    {
        $date = ($date ?? today())->copy()->startOfDay();
        $summary = ['read' => 0, 'synced' => 0, 'failed' => 0, 'lines' => []];

        if (! MasterReplica::isAvailable()) {
            $this->writeLog(null, 'item_hasil_analisa', 'ALL', $date, 'failed', 0, 0, 0, [
                'reason' => 'Replika master project_epindo tidak tersedia.',
            ]);

            return $summary;
        }

        $connection = MasterReplica::connection();

        foreach (self::LINE_ALIASES as $lineCode => $aliases) {
            $schedules = SolutionAnalysisSchedule::query()
                ->where('line_code', $lineCode)
                ->where('is_active', true)
                ->get();

            if ($schedules->isEmpty()) {
                continue;
            }

            try {
                $sessionIds = $connection->table('hasil_analisa')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->whereDate('tgl', $date->toDateString())
                    ->pluck('id');

                if ($sessionIds->isEmpty()) {
                    continue;
                }

                $processNames = $connection->table('proses_chemical')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->pluck('nama_proses', 'id');

                $rows = $connection->table('item_hasil_analisa')
                    ->whereIn('id_hasil_analisa', $sessionIds)
                    ->get(['id', 'id_proses', 'chemical', 'satuan', 'std_min', 'std_max', 'hasil_analisa'])
                    ->map(fn ($row) => [
                        'chemical' => (string) $row->chemical,
                        'process' => (string) ($processNames[$row->id_proses] ?? ''),
                        'value' => is_numeric($row->hasil_analisa) ? (float) $row->hasil_analisa : null,
                        'min' => is_numeric($row->std_min) ? (float) $row->std_min : null,
                        'max' => is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null,
                        'unit' => (string) ($row->satuan ?: ''),
                    ])
                    ->filter(fn ($row) => $row['value'] !== null)
                    ->values();

                $summary['read'] += $rows->count();

                foreach ($schedules as $schedule) {
                    $summary['synced'] += $this->applyLabRows($schedule, $date, $rows);
                }

                $summary['lines'][$lineCode] = $rows->count();

                $this->writeLog(null, 'item_hasil_analisa', $lineCode, $date, 'success', $rows->count(), $rows->count(), 0, null);
            } catch (Throwable $e) {
                $summary['failed']++;
                Log::warning("SolutionAnalysis: sync lab {$lineCode} gagal: {$e->getMessage()}");
                $this->writeLog(null, 'item_hasil_analisa', $lineCode, $date, 'failed', 0, 0, 0, [
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        return $summary;
    }

    /**
     * Sinkronisasi hasil dari checksheet pH / suhu / ampere.
     *
     * @return array{read:int, synced:int, failed:int}
     */
    public function syncFromChecksheets(?Carbon $date = null): array
    {
        $date = ($date ?? today())->copy()->startOfDay();
        $summary = ['read' => 0, 'synced' => 0, 'failed' => 0];

        if (! MasterReplica::isAvailable()) {
            return $summary;
        }

        $connection = MasterReplica::connection();

        foreach (self::CHECKSHEET_SOURCES as $source) {
            foreach (self::LINE_ALIASES as $lineCode => $aliases) {
                $schedules = SolutionAnalysisSchedule::query()
                    ->where('line_code', $lineCode)
                    ->where('is_active', true)
                    ->get()
                    ->filter(fn (SolutionAnalysisSchedule $schedule) => $this->matchesKeyword(
                        (string) $schedule->check_point,
                        $source['keywords']
                    ));

                if ($schedules->isEmpty()) {
                    continue;
                }

                try {
                    $rows = $connection->table($source['table'].' as t')
                        ->leftJoin('analisa_dan_proses as ap', 'ap.id', '=', 't.id_analisa_proses')
                        ->leftJoin('proses_chemical as pc', 'pc.id', '=', 'ap.id_proses')
                        ->whereIn(DB::raw('UPPER(t.line)'), $aliases)
                        ->whereDate('t.shift', $date->toDateString())
                        ->whereNull('t.deleted_at')
                        ->get([
                            DB::raw('t.'.$source['value_column'].' as nilai'),
                            't.std_min',
                            't.std_max',
                            'ap.chemical as chemical',
                            'pc.nama_proses as process',
                        ])
                        ->map(fn ($row) => [
                            'chemical' => (string) ($row->chemical ?: ''),
                            'process' => (string) ($row->process ?: ''),
                            'value' => is_numeric($row->nilai) ? (float) $row->nilai : null,
                            'min' => is_numeric($row->std_min) ? (float) $row->std_min : null,
                            'max' => is_numeric($row->std_max) && (float) $row->std_max > 0 ? (float) $row->std_max : null,
                            'unit' => '',
                        ])
                        ->filter(fn ($row) => $row['value'] !== null)
                        ->values();

                    $summary['read'] += $rows->count();

                    foreach ($schedules as $schedule) {
                        $summary['synced'] += $this->applyLabRows($schedule, $date, $rows);
                    }

                    $this->writeLog(null, $source['table'], $lineCode, $date, 'success', $rows->count(), $rows->count(), 0, null);
                } catch (Throwable $e) {
                    $summary['failed']++;
                    Log::warning("SolutionAnalysis: sync {$source['table']} {$lineCode} gagal: {$e->getMessage()}");
                    $this->writeLog(null, $source['table'], $lineCode, $date, 'failed', 0, 0, 0, [
                        'reason' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $summary;
    }

    /**
     * Sinkronisasi seluruh sumber ERP untuk satu tanggal.
     *
     * @return array{lab:array, checksheet:array}
     */
    public function syncAll(?Carbon $date = null): array
    {
        return [
            'lab' => $this->syncFromLab($date),
            'checksheet' => $this->syncFromChecksheets($date),
        ];
    }

    /**
     * Terapkan baris ERP yang cocok ke item jadwal pada tanggal tertentu.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return int Jumlah item yang diperbarui
     */
    private function applyLabRows(SolutionAnalysisSchedule $schedule, Carbon $date, Collection $rows): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        $matched = $rows
            ->map(fn (array $row) => ['row' => $row, 'score' => $this->matchScore($schedule, $row)])
            ->filter(fn (array $match) => $match['score'] > 0)
            ->sortByDesc('score')
            ->pluck('row')
            ->values();

        if ($matched->isEmpty()) {
            return 0;
        }

        $items = $schedule->items()
            ->whereDate('test_date', $date->toDateString())
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return 0;
        }

        $updated = 0;

        foreach ($items as $index => $item) {
            $row = $matched->get($index);

            if (! $row) {
                break;
            }

            $min = $row['min'] ?? $schedule->min_value;
            $max = $row['max'] ?? $schedule->max_value;

            $item->update([
                'status' => 'done',
                'actual_value' => $row['value'],
                'verdict' => $this->computeVerdict($row['value'], $min !== null ? (float) $min : null, $max !== null ? (float) $max : null),
                'notes' => trim(($item->notes ? $item->notes."\n" : '').'Sync ERP '.$row['chemical']),
                'executed_at' => now(),
            ]);

            // Lengkapi spesifikasi master bila masih kosong.
            $updates = [];
            if ($schedule->min_value === null && $row['min'] !== null) {
                $updates['min_value'] = $row['min'];
            }
            if ($schedule->max_value === null && $row['max'] !== null) {
                $updates['max_value'] = $row['max'];
            }
            if (! $schedule->unit && ! empty($row['unit'])) {
                $updates['unit'] = $row['unit'];
            }
            if ($updates !== []) {
                $schedule->forceFill($updates)->save();
            }

            $updated++;
        }

        return $updated;
    }

    /**
     * Skor kecocokan antara check point jadwal dan baris hasil analisa ERP.
     *
     * @param  array<string, mixed>  $row
     */
    private function matchScore(SolutionAnalysisSchedule $schedule, array $row): int
    {
        $chemical = $this->normalize((string) ($row['chemical'] ?? ''));
        $checkPoint = (string) $schedule->check_point;
        $whole = $this->normalize($checkPoint);
        $tokens = $this->checkPointTokens($checkPoint);

        if ($chemical === '') {
            return 0;
        }

        $score = 0;

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }

            if ($token === $chemical) {
                $score = max($score, 100);
            } elseif (str_starts_with($token, $chemical) && strlen($chemical) >= 2 && preg_match('/^\d+$/', substr($token, strlen($chemical)))) {
                // Contoh: "Ni" vs "Ni2", "Cr" vs "Cr3".
                $score = max($score, 90);
            } elseif (str_starts_with($chemical, $token) && strlen($token) >= 2 && preg_match('/^\d+$/', substr($chemical, strlen($token)))) {
                $score = max($score, 80);
            } elseif (strlen($chemical) >= 3 && str_contains($token, $chemical)) {
                $score = max($score, 60);
            } elseif (strlen($chemical) >= 3 && str_contains($whole, $chemical)) {
                $score = max($score, 50);
            }
        }

        if ($score === 0) {
            return 0;
        }

        $process = $this->normalize((string) ($row['process'] ?? ''));
        $scheduleProcess = $this->normalize((string) $schedule->process_name);

        if ($process !== '' && $scheduleProcess !== '') {
            if ($process === $scheduleProcess) {
                $score += 20;
            } elseif (str_contains($process, $scheduleProcess) || str_contains($scheduleProcess, $process)) {
                $score += 10;
            } else {
                // Proses berbeda: tetap boleh cocok, tetapi turunkan prioritas.
                $score -= 10;
            }
        }

        return $score;
    }

    /**
     * Pecah check point menjadi token yang dapat dibandingkan.
     *
     * @return list<string>
     */
    private function checkPointTokens(string $checkPoint): array
    {
        $parts = preg_split('/[\/,&]|\s+dan\s+/i', $checkPoint) ?: [];
        $tokens = [];
        $whole = $this->normalize($checkPoint);

        if ($whole !== '') {
            $tokens[] = $whole;
        }

        foreach ($parts as $part) {
            $normalized = $this->normalize($part);

            if ($normalized !== '') {
                $tokens[] = $normalized;
            }

            // Pisahkan juga per kata untuk check point seperti "Oil Content".
            foreach (preg_split('/\s+/', strtolower(trim($part))) ?: [] as $word) {
                $word = $this->normalize($word);

                if (strlen($word) >= 3) {
                    $tokens[] = $word;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    private function normalize(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesKeyword(string $value, array $keywords): bool
    {
        $normalized = $this->normalize($value);

        foreach ($keywords as $keyword) {
            if ($keyword !== '' && str_contains($normalized, $this->normalize($keyword))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $errorDetails
     */
    private function writeLog(
        ?int $scheduleId,
        string $table,
        string $lineCode,
        Carbon $date,
        string $status,
        int $read,
        int $synced,
        int $failed,
        ?array $errorDetails
    ): void {
        try {
            SolutionAnalysisSyncLog::create([
                'solution_analysis_schedule_id' => $scheduleId,
                'erp_table' => $table,
                'erp_line_code' => $lineCode,
                'data_date' => $date->toDateString(),
                'status' => $status,
                'records_read' => $read,
                'records_synced' => $synced,
                'records_failed' => $failed,
                'error_details' => $errorDetails,
                'synced_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning("SolutionAnalysis: gagal menulis sync log: {$e->getMessage()}");
        }
    }
}
