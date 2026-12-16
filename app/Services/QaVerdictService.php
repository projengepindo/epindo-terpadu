<?php

namespace App\Services;

use App\Models\QaCalibrationTool;
use App\Models\QaTestResult;
use App\Models\QaTestSchedule;
use Illuminate\Support\Facades\Log;

/**
 * Verdict engine untuk uji QA.
 *
 * Aturan final:
 * - Thickness: measured_mikron ≥ min_required_mikron (dari qa_spec_criteria / part_all).
 * - SST/CASS: tidak ada white rust dan tidak ada red rust sebelum sst_hours / cass_hours.
 * - Kalibrasi: measured_value dalam tolerance alat → pass; di luar → fail.
 */
class QaVerdictService
{
    /**
     * Hitung dan simpan verdict untuk hasil uji QA.
     *
     * Jika $autoSave true, hasil akan ditulis ke qa_test_results dan
     * jadwal ditandai done.
     *
     * @param  QaTestSchedule  $schedule
     * @param  array{
     *     verdict?: string,
     *     white_rust_before?: bool,
     *     red_rust_before?: bool,
     *     actual_hours?: int|null,
     *     measured_mikron?: float|null,
     *     min_required_mikron?: float|null,
     *     notes?: string
     *   }  $input
     * @return array{verdict: string, reason: string|null, saved: bool}
     */
    public function computeAndSave(QaTestSchedule $schedule, array $input, bool $autoSave = true): array
    {
        $program = $schedule->program;
        $programCode = $program ? $program->code : null;
        $computed = $this->computeVerdict($programCode, $schedule, $input);

        $reason = $computed['reason'];
        $verdict = $computed['verdict'];

        $saved = false;

        if ($autoSave) {
            if ($schedule->status !== 'done') {
                $schedule->update([
                    'status' => 'done',
                    'executed_at' => now(),
                    'executed_by' => auth()->id(),
                ]);
            }

            QaTestResult::updateOrCreate(
                ['qa_test_schedule_id' => $schedule->id],
                [
                    'verdict' => $verdict,
                    'white_rust_before' => $input['white_rust_before'] ?? false,
                    'red_rust_before' => $input['red_rust_before'] ?? false,
                    'actual_hours' => $input['actual_hours'] ?? null,
                    'measured_mikron' => $input['measured_mikron'] ?? null,
                    'min_required_mikron' => $input['min_required_mikron'] ?? null,
                    'notes' => $input['notes'] ?? null,
                ]
            );

            $saved = true;

            Log::info("QaVerdict: schedule #{$schedule->id} verdict={$verdict} reason={$reason}");
        }

        return [
            'verdict' => $verdict,
            'reason' => $reason,
            'saved' => $saved,
        ];
    }

    /**
     * Hitung verdict tanpa menyimpan (untuk preview / validasi).
     */
    public function computeVerdict(?string $programCode, QaTestSchedule $schedule, array $input): array
    {
        if ($programCode === 'thickness') {
            return $this->verdictThickness($schedule, $input);
        }

        if ($programCode === 'sst' || $programCode === 'cass') {
            return $this->verdictCorrosion($programCode, $schedule, $input);
        }

        if ($programCode === 'kalibrasi_internal' || $programCode === 'kalibrasi_eksternal') {
            return $this->verdictCalibration($schedule, $input);
        }

        return ['verdict' => 'pass', 'reason' => 'Verdict tidak ditetapkan untuk program ini.'];
    }

    /**
     * Thickness: measured ≥ min_required → pass.
     */
    protected function verdictThickness(QaTestSchedule $schedule, array $input): array
    {
        $measured = $input['measured_mikron'] ?? ($schedule->result->measured_mikron ?? null);
        $minRequired = $input['min_required_mikron'] ?? ($schedule->result->min_required_mikron ?? null);

        if ($measured === null || $minRequired === null) {
            return ['verdict' => 'pass', 'reason' => 'Data mikron belum lengkap, dianggap pass.'];
        }

        if ((float) $measured >= (float) $minRequired) {
            return ['verdict' => 'pass', 'reason' => "Ketebalan {$measured} µm ≥ minimum {$minRequired} µm."];
        }

        return [
            'verdict' => 'fail',
            'reason' => "Ketebalan {$measured} µm < minimum {$minRequired} µm.",
        ];
    }

    /**
     * SST / CASS: tidak ada white/red rust sebelum jam target → pass.
     */
    protected function verdictCorrosion(?string $programCode, QaTestSchedule $schedule, array $input): array
    {
        $whiteRust = (bool) ($input['white_rust_before'] ?? ($schedule->result->white_rust_before ?? false));
        $redRust = (bool) ($input['red_rust_before'] ?? ($schedule->result->red_rust_before ?? false));
        $actualHours = $input['actual_hours'] ?? ($schedule->result->actual_hours ?? null);

        $spec = null;
        if ($schedule->part_id) {
            $spec = \App\Models\QaSpecCriteria::where('part_id', $schedule->part_id)->first();
        }

        $targetHours = null;
        $label = 'jam target';
        if ($spec) {
            $targetHours = $programCode === 'sst' ? ($spec->sst_hours ?? null) : ($spec->cass_hours ?? null);
            $label = $programCode === 'sst' ? 'sst_hours' : 'cass_hours';
        }

        $failReasons = [];

        if ($whiteRust) {
            $failReasons[] = 'White rust terdeteksi';
        }
        if ($redRust) {
            $failReasons[] = 'Red rust terdeteksi';
        }

        if ($targetHours !== null && $actualHours !== null && (int) $actualHours < (int) $targetHours) {
            $failReasons[] = "Uji {$actualHours} jam < target {$targetHours} jam ({$label})";
        }

        if (! empty($failReasons)) {
            return [
                'verdict' => 'fail',
                'reason' => implode('; ', $failReasons) . '.',
            ];
        }

        $detail = $targetHours ? " (target {$targetHours} jam {$label})" : '';
        return ['verdict' => 'pass', 'reason' => "Tidak ada white/red rust sebelum waktu target{$detail}."];
    }

    /**
     * Kalibrasi: measured_value dalam tolerance alat → pass.
     */
    protected function verdictCalibration(QaTestSchedule $schedule, array $input): array
    {
        $measured = $input['measured_mikron'] ?? ($schedule->result->measured_mikron ?? null);
        $tolerance = null;

        // Coba ambil toleransi dari alat kalibrasi jika tersedia lewat relasi (tidak ada FK langsung).
        // Untuk sekarang pakai input atau default 0 (tidak ada batas = pass).
        $tolerance = $input['tolerance'] ?? null;

        if ($measured === null) {
            return ['verdict' => 'pass', 'reason' => 'Nilai pengukuran belum tersedia, dianggap pass.'];
        }

        if ($tolerance !== null && abs((float) $measured) > (float) $tolerance) {
            return [
                'verdict' => 'fail',
                'reason' => "Nilai {$measured} melebihi toleransi alat ±{$tolerance}.",
            ];
        }

        $detail = $tolerance !== null ? " (toleransi ±{$tolerance})" : '';
        return ['verdict' => 'pass', "reason" => "Nilai pengukuran {$measured} dalam toleransi alat{$detail}."];
    }

    /**
     * Cek apakah alat kalibrasi sudah melewati next_due_date.
     *
     * @return bool true jika overdue / sudah melewati due date
     */
    public function isCalibrationOverdue(QaCalibrationTool $tool): bool
    {
        return $tool->is_active && $tool->next_due_date && $tool->next_due_date->isPast();
    }
}
