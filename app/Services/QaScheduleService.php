<?php

namespace App\Services;

use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaRotationPointer;
use App\Models\QaTestSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service penjadwalan uji QA (SST, CASS, Thickness, Kalibrasi).
 *
 * Logika generate jadwal mengikuti penetapan final rencana penjadwalan:
 * - SST: 1 sample per grup warna aktif per line, rotasi part round-robin dari
 *   part_all aktif (partstatus = Continue) per line, per color1.
 * - CASS: dijadwalkan minggu terakhir bulan; due_date = hari kerja terakhir
 *   bulan (item_hari_kerja_hrd); boleh dieksekusi lebih awal dalam minggu itu.
 * - Thickness: 1 uji per line per hari kerja (awal shift).
 */
class QaScheduleService
{
    const PROGRAM_SST = 'sst';
    const PROGRAM_CASS = 'cass';
    const PROGRAM_THICKNESS = 'thickness';

    const SST_LINES = ['PZ6', 'PZIR', 'PBR', 'PEN'];
    const CASS_LINES = ['PN1', 'PHC'];
    const THICKNESS_LINES = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

    /**
     * Working days QA (SST, CASS, Thickness): Senin–Jumat (Sabtu, Minggu & libur nasional OFF).
     */
    const WORKING_DAYS = [1, 2, 3, 4, 5];

    /**
     * Cache per-tahun peta tanggal libur (YYYY-MM-DD => keterangan) dalam 1 lifecycle request.
     *
     * @var array<int, array<string, string>>
     */
    protected array $holidayCacheByYear = [];

    /**
     * Generate seluruh jadwal harian (SST + Thickness) untuk tanggal tertentu.
     *
     * @param  \Carbon\Carbon|null  $date
     * @return array{'sst' => int, 'thickness' => int} Jumlah jadwal yang dibuat
     */
    public function generateDailySchedules(?Carbon $date = null): array
    {
        $date = $date ?? today();

        if (! $this->isWorkingDay($date)) {
            Log::info("QaSchedule: {$date->format('Y-m-d')} bukan hari kerja, melewati generate harian.");

            return ['sst' => 0, 'thickness' => 0];
        }

        $sstCount = $this->generateSstDaily($date);
        $thicknessCount = $this->generateThicknessDaily($date);

        Log::info("QaSchedule: {$date->format('Y-m-d')} -> SST {$sstCount}, Thickness {$thicknessCount}.");

        return ['sst' => $sstCount, 'thickness' => $thicknessCount];
    }

    /**
     * Generate seluruh jadwal QA untuk 1 bulan penuh (dipisahkan per bulan):
     * SST harian, Thickness harian, CASS bulanan, dan Analisa Chemical.
     *
     * @return array{sst: int, thickness: int, cass: int, analisa: int}
     */
    public function generateMonthlyAll(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $sstTotal = 0;
        $thicknessTotal = 0;

        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if ($this->isWorkingDay($cursor)) {
                $sstTotal += $this->generateSstDaily($cursor->copy());
                $thicknessTotal += $this->generateThicknessDaily($cursor->copy());
            }
            $cursor->addDay();
        }

        $cassTotal = $this->generateCassMonthly($year, $month);

        $analisaTotal = 0;
        if (class_exists(SolutionAnalysisService::class)) {
            $analisaTotal = app(SolutionAnalysisService::class)->generateRange($start, $end);
        }

        Log::info("QaSchedule monthly {$year}-{$month} -> SST {$sstTotal}, Thickness {$thicknessTotal}, CASS {$cassTotal}, Analisa {$analisaTotal}.");

        return [
            'sst' => $sstTotal,
            'thickness' => $thicknessTotal,
            'cass' => $cassTotal,
            'analisa' => $analisaTotal,
        ];
    }

    /**
     * Generate jadwal SST harian untuk semua line dan grup warna aktif.
     *
     * Setiap grup warna menghasilkan 1 schedule dengan part dari rotasi
     * round-robin pool part_all aktif per line, per color1.
     *
     * @return int Jumlah schedule SST yang dibuat
     */
    public function generateSstDaily(Carbon $date): int
    {
        if (! $this->isWorkingDay($date)) {
            return 0;
        }

        $program = QaProgram::where('code', self::PROGRAM_SST)->where('is_active', true)->first();

        if (! $program) {
            Log::warning('QaSchedule: Program SST tidak ditemukan.');

            return 0;
        }

        $count = 0;

        $configuredLines = $program->programLines()->pluck('line_code')->all();
        $sstLines = $configuredLines !== []
            ? $program->programLines()->where('is_active', true)->pluck('line_code')->all()
            : self::SST_LINES;

        foreach ($sstLines as $lineCode) {
            $colorGroups = QaColorGroup::where('line_code', $lineCode)
                ->where('is_active', true)
                ->ordered()
                ->get();

            foreach ($colorGroups as $colorGroup) {
                // Hindari duplikasi jadwal untuk tanggal yang sama.
                $exists = QaTestSchedule::where('qa_program_id', $program->id)
                    ->where('line_code', $lineCode)
                    ->where('qa_color_group_id', $colorGroup->id)
                    ->where('test_date', $date)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $part = $this->getNextPartInRotation($lineCode, $colorGroup->group_name);

                QaTestSchedule::create([
                    'qa_program_id' => $program->id,
                    'line_code' => $lineCode,
                    'qa_color_group_id' => $colorGroup->id,
                    'part_id' => $part['part_id'] ?? null,
                    'part_name' => $part['partname'] ?? ($part['warna'] ?? null),
                    'test_date' => $date,
                    'status' => 'scheduled',
                    'notes' => 'Auto-generate SST harian (rotasi round-robin).',
                ]);

                // Maju pointer rotasi 1 langkah untuk jadwal berikutnya.
                $this->advanceRotationPointer($program->id, $colorGroup->id);

                $count++;
            }
        }

        return $count;
    }

    /**
     * Generate jadwal Thickness harian untuk semua line (1 uji per line).
     *
     * @return int Jumlah schedule Thickness yang dibuat
     */
    public function generateThicknessDaily(Carbon $date): int
    {
        if (! $this->isWorkingDay($date)) {
            return 0;
        }

        $program = QaProgram::where('code', self::PROGRAM_THICKNESS)->where('is_active', true)->first();

        if (! $program) {
            Log::warning('QaSchedule: Program Thickness tidak ditemukan.');

            return 0;
        }

        $count = 0;

        $configuredLines = $program->programLines()->pluck('line_code')->all();
        $thicknessLines = $configuredLines !== []
            ? $program->programLines()->where('is_active', true)->pluck('line_code')->all()
            : self::THICKNESS_LINES;

        foreach ($thicknessLines as $lineCode) {
            $exists = QaTestSchedule::where('qa_program_id', $program->id)
                ->where('line_code', $lineCode)
                ->where('test_date', $date)
                ->exists();

            if ($exists) {
                continue;
            }

            QaTestSchedule::create([
                'qa_program_id' => $program->id,
                'line_code' => $lineCode,
                'qa_color_group_id' => null,
                'part_id' => null,
                'part_name' => null,
                'test_date' => $date,
                'status' => 'scheduled',
                'notes' => 'Auto-generate Thickness harian (awal shift).',
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Generate jadwal CASS bulanan (minggu terakhir).
     *
     * - test_date = hari kerja pertama di minggu terakhir bulan.
     * - due_date = hari kerja terakhir bulan (item_hari_kerja_hrd).
     * - Boleh dieksekusi lebih awal dalam minggu tersebut.
     *
     * @return int Jumlah schedule CASS yang dibuat
     */
    public function generateCassMonthly(int $year, int $month): int
    {
        $program = QaProgram::where('code', self::PROGRAM_CASS)->where('is_active', true)->first();

        if (! $program) {
            Log::warning('QaSchedule: Program CASS tidak ditemukan.');

            return 0;
        }

        $lastWeekStart = $this->getLastWeekStart($year, $month);
        $dueDate = $this->getLastWorkingDayOfMonth($year, $month);

        if (! $lastWeekStart || ! $dueDate) {
            Log::warning("QaSchedule: Tidak dapat menentukan minggu terakhir / hari kerja terakhir {$year}-{$month}.");

            return 0;
        }

        $count = 0;

        foreach (self::CASS_LINES as $lineCode) {
            $exists = QaTestSchedule::where('qa_program_id', $program->id)
                ->where('line_code', $lineCode)
                ->where('test_date', $lastWeekStart)
                ->exists();

            if ($exists) {
                continue;
            }

            QaTestSchedule::create([
                'qa_program_id' => $program->id,
                'line_code' => $lineCode,
                'qa_color_group_id' => null,
                'part_id' => null,
                'part_name' => null,
                'test_date' => $lastWeekStart,
                'due_date' => $dueDate,
                'status' => 'scheduled',
                'notes' => "Auto-generate CASS bulanan minggu terakhir; due {$dueDate->format('Y-m-d')}.",
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Ambil part berikutnya dalam rotasi round-robin untuk line + grup warna.
     *
     * Pool = part_all aktif (partstatus = Continue) per line, per color1.
     * Pointer rotation_index digunakan untuk memilih part dalam pool, lalu
     * caller bertanggung jawab memajukan pointer setelah menciptakan jadwal.
     *
     * @return array{part_id: string|null, partname: string|null}
     */
    public function getNextPartInRotation(string $lineCode, string $groupName): array
    {
        $pointer = QaRotationPointer::whereHas('colorGroup', function ($q) use ($lineCode, $groupName) {
            $q->where('line_code', $lineCode)->where('group_name', $groupName);
        })->first();

        if (! $pointer) {
            Log::warning("QaSchedule: Rotation pointer tidak ditemukan untuk {$lineCode} / {$groupName}.");

            return ['part_id' => null, 'partname' => null];
        }

        $pool = $this->fetchPartPool($lineCode, $groupName);

        if (empty($pool)) {
            Log::warning("QaSchedule: Pool part kosong untuk {$lineCode} / {$groupName}.");

            return ['part_id' => null, 'partname' => null];
        }

        $index = $pointer->rotation_index % count($pool);
        $part = $pool[$index];

        return [
            'part_id' => $part['part_id'] ?? null,
            'partname' => $part['partname'] ?? ($part['warna'] ?? null),
        ];
    }

    /**
     * Maju rotation_index 1 langkah untuk program + grup warna.
     */
    public function advanceRotationPointer(int $programId, int $colorGroupId): void
    {
        $pointer = QaRotationPointer::where('qa_program_id', $programId)
            ->where('qa_color_group_id', $colorGroupId)
            ->first();

        if ($pointer) {
            $pointer->increment('rotation_index');
            $pointer->update(['last_rotated_at' => now()]);
        }
    }

    /**
     * Periksa apakah tanggal adalah hari kerja QA (Senin–Jumat, tanpa Sabtu/Minggu dan tanpa libur nasional/HRD).
     */
    public function isWorkingDay(Carbon $date): bool
    {
        return $this->nonWorkingReason($date) === null;
    }

    /**
     * Keterangan alasan hari OFF (Sabtu, Minggu, Libur Nasional / Cuti Bersama HRD), atau null bila hari kerja.
     */
    public function nonWorkingReason(Carbon $date): ?string
    {
        // Sabtu (6) dan Minggu (7) selalu OFF untuk schedule SST, CASS Test, dan Thickness.
        $dayOfWeek = (int) $date->format('N'); // 1=Senin, 5=Jumat, 6=Sabtu, 7=Minggu
        if ($dayOfWeek === 6) {
            return 'Sabtu (OFF)';
        }
        if ($dayOfWeek === 7) {
            return 'Minggu (OFF)';
        }

        $iso = $date->format('Y-m-d');
        $holidays = $this->holidaysForYear((int) $date->year);
        if (isset($holidays[$iso])) {
            return $holidays[$iso];
        }

        return null;
    }

    /**
     * Cek apakah tanggal termasuk hari libur nasional / cuti bersama HRD (termasuk yang jatuh pada Senin–Jumat).
     */
    public function holidayLabel(Carbon $date): ?string
    {
        $holidays = $this->holidaysForYear((int) $date->year);

        return $holidays[$date->format('Y-m-d')] ?? null;
    }

    /**
     * Peta tanggal libur nasional + cuti bersama HRD untuk satu tahun penuh (di-cache per tahun di memori).
     *
     * @return array<string, string>
     */
    protected function holidaysForYear(int $year): array
    {
        if (isset($this->holidayCacheByYear[$year])) {
            return $this->holidayCacheByYear[$year];
        }

        $map = [];
        foreach ((array) Config::get('epindo.national_holidays', []) as $iso) {
            if (is_string($iso) && str_starts_with($iso, $year.'-')) {
                $map[$iso] = 'Libur Nasional';
            }
        }

        // Cek hari libur nasional / cuti bersama dari kalender HRD jika tersedia.
        try {
            $pmHolidays = app(PreventiveMaintenanceService::class)->holidayDates(
                Carbon::create($year, 1, 1)->startOfDay(),
                Carbon::create($year, 12, 31)->endOfDay()
            );
            foreach ($pmHolidays as $iso => $label) {
                if (is_string($iso) && str_starts_with($iso, $year.'-')) {
                    $map[$iso] = is_string($label) && trim($label) !== '' ? trim($label) : 'Libur Nasional';
                }
            }
        } catch (\Throwable) {
            // Abaikan bila tabel HRD tidak tersedia
        }

        return $this->holidayCacheByYear[$year] = $map;
    }

    /**
     * Ambil hari kerja terakhir dari bulan tertentu (Senin–Jumat, bukan libur nasional).
     */
    public function getLastWorkingDayOfMonth(int $year, int $month): ?Carbon
    {
        $lastDay = Carbon::create($year, $month, 1)->endOfMonth();

        for ($i = 0; $i < 31; $i++) {
            $candidate = $lastDay->copy()->subDays($i);

            if ($this->isWorkingDay($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Ambil tanggal mulai minggu terakhir bulan (Senin minggu terakhir).
     */
    public function getLastWeekStart(int $year, int $month): ?Carbon
    {
        $lastDay = Carbon::create($year, $month, 1)->endOfMonth();

        // Cari hari kerja terakhir bulan.
        $lastWorkingDay = $this->getLastWorkingDayOfMonth($year, $month);

        if (! $lastWorkingDay) {
            return null;
        }

        // Minggu terakhir = 7 hari mundur dari hari kerja terakhir,
        // lalu cari hari kerja pertama dalam rentang itu.
        $weekStart = $lastWorkingDay->copy()->subDays(6)->startOfDay();

        // Jika weekStart bukan hari kerja, cari ke depan sampai ketemu.
        for ($i = 0; $i < 7; $i++) {
            $candidate = $weekStart->copy()->addDays($i);

            if ($candidate->month === $month && $this->isWorkingDay($candidate)) {
                return $candidate;
            }
        }

        return $lastWorkingDay;
    }

    /**
     * Ambil pool part aktif dari part_all (DB induk ERP via epindo_master) sesuai line dan grup warna.
     *
     * @return array<int, array{part_id: string, partname: string, partno: string, part_code: string, customer_name: string, spec: string, mikron: float|null, color: string}>
     */
    public function getPartsForLineAndColor(string $lineCode, ?string $groupName = null): array
    {
        if (app()->runningUnitTests()) {
            return $this->fetchPartPool($lineCode, $groupName);
        }

        $cacheKey = 'qa_part_pool:'.strtoupper(trim($lineCode)).':'.strtolower(trim((string) ($groupName ?? 'all')));

        return \Illuminate\Support\Facades\Cache::remember(
            $cacheKey,
            now()->addMinutes(10),
            fn () => $this->fetchPartPool($lineCode, $groupName)
        );
    }

    /**
     * Ambil pool part aktif dari part_all (DB induk ERP via epindo_master).
     *
     * Kolom line di project_epindo.part_all adalah processline1/processline2/processline3
     * (dengan alias PHC -> PHC1) dan warna di color1/color2/color3.
     *
     * @return array<int, array{part_id: string, partname: string, partno: string, part_code: string, customer_name: string, spec: string, mikron: float|null, color: string}>
     */
    protected function fetchPartPool(string $lineCode, ?string $groupName = null): array
    {
        if (! (bool) Config::get('epindo_master.enabled', false)) {
            return [];
        }

        try {
            $conn = DB::connection('epindo_master');
            $lineAliases = $this->erpLineAliases($lineCode);
            $hasProcessLine = $this->columnExistsOnMaster('part_all', 'processline1');
            $hasLineCode = ! $hasProcessLine && $this->columnExistsOnMaster('part_all', 'line_code');
            $hasLine = ! $hasProcessLine && ! $hasLineCode && $this->columnExistsOnMaster('part_all', 'line');

            $query = $conn->table('part_all as p')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
                ->select([
                    'p.part_id',
                    'p.part_code',
                    'p.partno',
                    'p.partname',
                    'p.spec',
                    'p.spec_baru',
                    'p.mikron',
                    'p.color1',
                    'p.plattingtype',
                    'p.cus_code',
                    'c.cus_name',
                ])
                ->where('p.partstatus', 'Continue');

            if ($hasProcessLine) {
                $query->where(function ($q) use ($lineAliases, $groupName) {
                    $q->where(function ($q1) use ($lineAliases, $groupName) {
                        $q1->whereIn('p.processline1', $lineAliases);
                        $this->applyColorFilter($q1, 'p.color1', $groupName);
                    })->orWhere(function ($q2) use ($lineAliases, $groupName) {
                        $q2->whereIn('p.processline2', $lineAliases);
                        $this->applyColorFilter($q2, 'p.color2', $groupName);
                    })->orWhere(function ($q3) use ($lineAliases, $groupName) {
                        $q3->whereIn('p.processline3', $lineAliases);
                        $this->applyColorFilter($q3, 'p.color3', $groupName);
                    });
                });
            } else {
                if ($hasLineCode) {
                    $query->whereIn('p.line_code', $lineAliases);
                } elseif ($hasLine) {
                    $query->whereIn('p.line', $lineAliases);
                }
                $this->applyColorFilter($query, 'p.color1', $groupName);
            }

            $rows = $query->orderBy('p.partname')->get();

            return $rows->map(function ($row) {
                $rawSpec = trim((string) ($row->spec_baru ?? $row->spec ?? $row->plattingtype ?? ''));
                $color = trim((string) ($row->color1 ?? ''));
                if (strtolower($color) === 'null') {
                    $color = '';
                }
                $spec = $rawSpec;
                if ($spec !== '' && $color !== '' && ! str_contains(strtolower($spec), strtolower($color))) {
                    $spec .= ' / '.$color;
                }

                return [
                    'part_id' => (string) $row->part_id,
                    'partname' => trim((string) ($row->partname ?? '')),
                    'partno' => trim((string) ($row->partno ?? $row->part_code ?? '')),
                    'part_code' => trim((string) ($row->part_code ?? '')),
                    'customer_name' => trim((string) ($row->cus_name ?? $row->cus_code ?? '')),
                    'spec' => $spec,
                    'mikron' => isset($row->mikron) && (float) $row->mikron > 0 ? (float) $row->mikron : null,
                    'color' => $color,
                ];
            })->all();
        } catch (\Throwable $e) {
            Log::warning("QaSchedule: Tidak dapat membuka part_all dari epindo_master: {$e->getMessage()}");

            return [];
        }
    }

    /**
     * Alias kode line pada tabel part_all (mis. PHC -> PHC1).
     *
     * @return list<string>
     */
    protected function erpLineAliases(string $lineCode): array
    {
        $code = strtoupper(trim($lineCode));
        $aliases = (array) Config::get("epindo.lines.{$code}.aliases", [$code]);
        if ($aliases === []) {
            $aliases = [$code];
        }

        return array_values(array_unique(array_map('strtoupper', $aliases)));
    }

    /**
     * Filter kolom warna pada part_all sesuai nama grup warna QA.
     */
    protected function applyColorFilter($query, string $column, ?string $groupName): void
    {
        if ($groupName === null || trim($groupName) === '') {
            return;
        }

        $trimmed = trim($groupName);
        if (strcasecmp($trimmed, 'Tanpa Warna') === 0) {
            $query->where(function ($cq) use ($column) {
                $cq->whereNull($column)
                    ->orWhereRaw("TRIM(COALESCE({$column}, '')) = ''")
                    ->orWhereRaw("LOWER(TRIM({$column})) = 'null'");
            });

            return;
        }

        $query->whereRaw("LOWER(TRIM(COALESCE({$column}, ''))) = ?", [strtolower($trimmed)]);
    }

    /**
     * Periksa apakah kolom ada pada tabel di database master (epindo_master).
     */
    protected function columnExistsOnMaster(string $table, string $column): bool
    {
        try {
            $result = DB::connection('epindo_master')
                ->select("SHOW COLUMNS FROM `{$table}` LIKE ?", [$column]);

            return ! empty($result);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
