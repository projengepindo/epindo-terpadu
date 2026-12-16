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
     * Working days: Senin–Sabtu (dari konvensi config/epindo.php).
     */
    const WORKING_DAYS = [1, 2, 3, 4, 5, 6];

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
     * Generate jadwal SST harian untuk semua line dan grup warna aktif.
     *
     * Setiap grup warna menghasilkan 1 schedule dengan part dari rotasi
     * round-robin pool part_all aktif per line, per color1.
     *
     * @return int Jumlah schedule SST yang dibuat
     */
    public function generateSstDaily(Carbon $date): int
    {
        $program = QaProgram::where('code', self::PROGRAM_SST)->where('is_active', true)->first();

        if (! $program) {
            Log::warning('QaSchedule: Program SST tidak ditemukan.');

            return 0;
        }

        $count = 0;

        foreach (self::SST_LINES as $lineCode) {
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
        $program = QaProgram::where('code', self::PROGRAM_THICKNESS)->where('is_active', true)->first();

        if (! $program) {
            Log::warning('QaSchedule: Program Thickness tidak ditemukan.');

            return 0;
        }

        $count = 0;

        foreach (self::THICKNESS_LINES as $lineCode) {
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
     * Periksa apakah tanggal adalah hari kerja (Senin–Sabtu, tanpa libur nasional).
     *
     * Menggunakan item_hari_kerja_hrd dari epindo_master bila tersedia,
     * lainnya hitung dari konvensi lokal + national_holidays di config/epindo.php.
     */
    public function isWorkingDay(Carbon $date): bool
    {
        // Coba baca dari kalender HRD eksternal.
        try {
            $exists = DB::connection('epindo_master')
                ->table('item_hari_kerja_hrd')
                ->where('tanggal', $date->format('Y-m-d'))
                ->where('is_hari_kerja', true)
                ->exists();

            if ($exists !== false) {
                return $exists;
            }
        } catch (\Throwable $e) {
            // External DB tidak tersedia, gunakan fallback lokal.
        }

        // Fallback: Senin–Sabtu, tanpa libur nasional.
        $dayOfWeek = (int) $date->format('N'); // 1=Senin, 7=Minggu

        if (! in_array($dayOfWeek, self::WORKING_DAYS, true)) {
            return false;
        }

        $holidays = Config::get('epindo.national_holidays', []);

        return ! in_array($date->format('Y-m-d'), $holidays, true);
    }

    /**
     * Ambil hari kerja terakhir dari bulan tertentu.
     */
    public function getLastWorkingDayOfMonth(int $year, int $month): ?Carbon
    {
        // Coba dari kalender HRD eksternal.
        try {
            $row = DB::connection('epindo_master')
                ->table('item_hari_kerja_hrd')
                ->whereYear('tanggal', $year)
                ->whereMonth('tanggal', $month)
                ->where('is_hari_kerja', true)
                ->orderByDesc('tanggal')
                ->first();

            if ($row) {
                return Carbon::parse($row->tanggal);
            }
        } catch (\Throwable $e) {
            // External DB tidak tersedia, gunakan fallback lokal.
        }

        // Fallback: cari mundur dari akhir bulan.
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
     * Ambil pool part aktif dari part_all (DB induk ERP via epindo_master).
     *
     * @return array<int, array{part_id: string, partname: string}>
     */
    protected function fetchPartPool(string $lineCode, string $groupName): array
    {
        try {
            $query = DB::connection('epindo_master')
                ->table('part_all as p')
                ->select('p.part_id', 'p.partname', 'p.color1', 'p.partstatus')
                ->where('p.partstatus', 'Continue')
                ->where('p.color1', $groupName);

            // Jika tabel part_all memiliki kolom line, filter juga oleh line.
            if ($this->columnExistsOnMaster('part_all', 'line_code')) {
                $query->where('p.line_code', $lineCode);
            } elseif ($this->columnExistsOnMaster('part_all', 'line')) {
                $query->where('p.line', $lineCode);
            }

            $rows = $query->get();

            return $rows->map(function ($row) {
                return [
                    'part_id' => $row->part_id,
                    'partname' => $row->partname,
                ];
            })->all();
        } catch (\Throwable $e) {
            Log::warning("QaSchedule: Tidak dapat membuka part_all dari epindo_master: {$e->getMessage()}");

            return [];
        }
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
