<?php

namespace App\Services;

use App\Models\CalibrationRecord;
use App\Models\CalibrationVendor;
use App\Models\InstrumentNonconformity;
use App\Models\InstrumentSchedule;
use App\Models\InstrumentStatusLog;
use App\Models\MeasuringInstrument;
use App\Models\User;
use App\Models\VerificationRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service manajemen Kalibrasi Eksternal (KAN / ISO 17025) & Verifikasi Internal Alat Ukur.
 *
 * - Penjadwalan hari kerja (Senin–Jumat, libur nasional OFF via QaScheduleService).
 * - Validasi rantai ketertelusuran alat acuan terkalibrasi pada setiap verifikasi internal.
 * - Karantina otomatis + pencatatan NG + efek berantai (need_review) bila alat acuan NG.
 * - Pencatatan biaya kalibrasi & PO untuk proyeksi budget tahunan (project_epindo).
 */
class InstrumentCalibrationService
{
    public function __construct(private readonly QaScheduleService $qaScheduleService) {}

    /**
     * Geser tanggal ke hari kerja terdekat (Senin–Jumat, bukan libur nasional).
     */
    public function snapToWorkingDay(Carbon $date): Carbon
    {
        $cursor = $date->copy()->startOfDay();
        $guard = 0;
        while (! $this->qaScheduleService->isWorkingDay($cursor) && $guard < 30) {
            $cursor->addDay();
            $guard++;
        }

        return $cursor;
    }

    /**
     * Generate jadwal kalibrasi eksternal &/atau verifikasi internal untuk 1 tahun penuh.
     *
     * @return array{calibration:int, verification:int}
     */
    public function generateYearlySchedules(int $year, ?string $type = null, ?int $userId = null): array
    {
        $counts = ['calibration' => 0, 'verification' => 0];
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31)->startOfDay();

        $instruments = MeasuringInstrument::query()
            ->where('is_active', true)
            ->whereNotIn('status', ['scrapped', 'lost'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($instruments as $instrument) {
            // 1. Kalibrasi Eksternal
            if (($type === null || $type === 'calibration') && $instrument->needsExternalCalibration()) {
                $interval = max(1, $instrument->effectiveCalibrationMonths());
                $baseDue = $instrument->next_calibration_due?->copy()->startOfDay()
                    ?? ($instrument->last_calibrated_at
                        ? $instrument->last_calibrated_at->copy()->addMonths($interval)->startOfDay()
                        : Carbon::create($year, 1, 15)->startOfDay());

                $cursor = $this->alignDueIntoYear($baseDue, $interval, $yearStart, $yearEnd);
                while ($cursor && $cursor->lte($yearEnd)) {
                    if ($cursor->gte($yearStart)) {
                        $planned = $this->snapToWorkingDay($cursor);
                        if ($planned->year === $year && $this->ensureSchedule($instrument, 'calibration', $planned, $cursor, $userId)) {
                            $counts['calibration']++;
                        }
                    }
                    $cursor = $cursor->copy()->addMonths($interval);
                }
            }

            // 2. Verifikasi Internal
            if (($type === null || $type === 'verification') && $instrument->needsInternalVerification()) {
                $interval = max(1, $instrument->effectiveVerificationMonths());
                $baseDue = $instrument->next_verification_due?->copy()->startOfDay()
                    ?? ($instrument->last_verified_at
                        ? $instrument->last_verified_at->copy()->addMonths($interval)->startOfDay()
                        : Carbon::create($year, 1, 15)->startOfDay());

                $cursor = $this->alignDueIntoYear($baseDue, $interval, $yearStart, $yearEnd);
                while ($cursor && $cursor->lte($yearEnd)) {
                    if ($cursor->gte($yearStart)) {
                        $planned = $this->snapToWorkingDay($cursor);
                        if ($planned->year === $year && $this->ensureSchedule($instrument, 'verification', $planned, $cursor, $userId)) {
                            $counts['verification']++;
                        }
                    }
                    $cursor = $cursor->copy()->addMonths($interval);
                }
            }
        }

        return $counts;
    }

    private function alignDueIntoYear(Carbon $baseDue, int $intervalMonths, Carbon $yearStart, Carbon $yearEnd): ?Carbon
    {
        $cursor = $baseDue->copy()->startOfDay();
        $guard = 0;

        while ($cursor->lt($yearStart) && $guard < 60) {
            $cursor->addMonths($intervalMonths);
            $guard++;
        }

        while ($cursor->gt($yearEnd) && $cursor->copy()->subMonths($intervalMonths)->gte($yearStart) && $guard < 60) {
            $cursor->subMonths($intervalMonths);
            $guard++;
        }

        return $cursor->betweenIncluded($yearStart, $yearEnd) ? $cursor : null;
    }

    private function ensureSchedule(
        MeasuringInstrument $instrument,
        string $type,
        Carbon $plannedDate,
        Carbon $dueDate,
        ?int $userId
    ): bool {
        $monthStart = $plannedDate->copy()->startOfMonth()->toDateString();
        $monthEnd = $plannedDate->copy()->endOfMonth()->toDateString();

        $exists = InstrumentSchedule::query()
            ->where('measuring_instrument_id', $instrument->id)
            ->where('type', $type)
            ->whereBetween('planned_date', [$monthStart, $monthEnd])
            ->whereNotIn('status', ['cancelled'])
            ->exists();

        if ($exists) {
            return false;
        }

        $prefix = $type === 'calibration' ? 'SCH-CAL' : 'SCH-VER';
        $seq = InstrumentSchedule::whereYear('planned_date', $plannedDate->year)->count() + 1;
        $docNo = sprintf('%s-%s-%04d-%d', $prefix, $plannedDate->format('Ym'), $seq, $instrument->id);

        InstrumentSchedule::create([
            'document_no' => $docNo,
            'measuring_instrument_id' => $instrument->id,
            'type' => $type,
            'planned_date' => $plannedDate->toDateString(),
            'due_date' => $dueDate->toDateString(),
            'status' => 'scheduled',
            'created_by' => $userId,
        ]);

        return true;
    }

    /**
     * Pindahkan jadwal ke hari kerja valid (Senin–Jumat, bukan libur nasional).
     */
    public function reschedule(InstrumentSchedule $schedule, Carbon $toDate, ?string $reason = null): InstrumentSchedule
    {
        $toDate = $toDate->copy()->startOfDay();
        if (! $this->qaScheduleService->isWorkingDay($toDate)) {
            throw ValidationException::withMessages([
                'to_date' => "Tanggal {$toDate->format('d-m-Y')} bukan hari kerja (Sabtu, Minggu & libur nasional OFF).",
            ]);
        }

        $schedule->update([
            'rescheduled_from' => $schedule->rescheduled_from ?? $schedule->planned_date,
            'planned_date' => $toDate->toDateString(),
            'reschedule_reason' => $reason ?: $schedule->reschedule_reason,
        ]);

        return $schedule->fresh();
    }

    /**
     * Validasi alat acuan untuk verifikasi internal:
     * - Harus ditandai is_reference_standard = true
     * - Status harus active & is_active = true
     * - Harus memiliki kalibrasi eksternal terakhir yang OK (pass / pass_adjusted) dan belum kedaluwarsa pada tanggal verifikasi.
     */
    public function validateReferenceInstrument(MeasuringInstrument $ref, Carbon $verificationDate): CalibrationRecord
    {
        if (! $ref->is_reference_standard) {
            throw ValidationException::withMessages([
                'reference_instrument_id' => "Alat {$ref->code} ({$ref->name}) tidak terdaftar sebagai Alat Acuan (Master Standard).",
            ]);
        }

        if (! $ref->is_active || $ref->status !== 'active') {
            throw ValidationException::withMessages([
                'reference_instrument_id' => "Alat acuan {$ref->code} sedang berstatus '{$ref->status}' dan tidak boleh digunakan untuk verifikasi.",
            ]);
        }

        $latestCal = $ref->calibrationRecords()
            ->whereIn('result', ['pass', 'pass_adjusted'])
            ->orderByDesc('calibration_date')
            ->orderByDesc('id')
            ->first();

        if (! $latestCal) {
            throw ValidationException::withMessages([
                'reference_instrument_id' => "Alat acuan {$ref->code} belum memiliki catatan kalibrasi eksternal yang lulus (PASS).",
            ]);
        }

        $due = $latestCal->next_due_date ?? $ref->next_calibration_due;
        if (! $due || $due->copy()->startOfDay()->lt($verificationDate->copy()->startOfDay())) {
            $dueStr = $due ? $due->format('d-m-Y') : '-';
            throw ValidationException::withMessages([
                'reference_instrument_id' => "Kalibrasi eksternal alat acuan {$ref->code} sudah kedaluwarsa (jatuh tempo {$dueStr} < tanggal verifikasi {$verificationDate->format('d-m-Y')}).",
            ]);
        }

        return $latestCal;
    }

    /**
     * Simpan hasil Kalibrasi Eksternal (vendor KAN) beserta titik ukur, biaya, & status karantina / NG cascade.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $points
     */
    public function recordCalibration(
        MeasuringInstrument $instrument,
        array $data,
        array $points = [],
        ?InstrumentSchedule $schedule = null,
        ?User $actor = null
    ): CalibrationRecord {
        $calDate = Carbon::parse((string) $data['calibration_date'])->startOfDay();

        if (! empty($data['calibration_vendor_id'])) {
            $vendor = CalibrationVendor::find((int) $data['calibration_vendor_id']);
            if ($vendor && ! $vendor->isAccreditationValidOn($calDate)) {
                throw ValidationException::withMessages([
                    'calibration_vendor_id' => "Akreditasi vendor {$vendor->name} sudah tidak berlaku pada tanggal kalibrasi {$calDate->format('d-m-Y')}.",
                ]);
            }
        }

        return DB::transaction(function () use ($instrument, $data, $points, $schedule, $actor, $calDate) {
            $interval = max(1, $instrument->effectiveCalibrationMonths());
            $nextDue = ! empty($data['next_due_date'])
                ? Carbon::parse((string) $data['next_due_date'])->startOfDay()
                : $calDate->copy()->addMonths($interval);

            $result = (string) ($data['result'] ?? 'pass');
            $seq = CalibrationRecord::whereYear('calibration_date', $calDate->year)->count() + 1;
            $docNo = sprintf('QA-CAL-%s-%04d', $calDate->format('Ym'), $seq);

            $record = CalibrationRecord::create([
                'document_no' => $docNo,
                'instrument_schedule_id' => $schedule?->id,
                'measuring_instrument_id' => $instrument->id,
                'calibration_vendor_id' => ! empty($data['calibration_vendor_id']) ? (int) $data['calibration_vendor_id'] : null,
                'sent_date' => ! empty($data['sent_date']) ? Carbon::parse((string) $data['sent_date'])->toDateString() : null,
                'received_date' => ! empty($data['received_date']) ? Carbon::parse((string) $data['received_date'])->toDateString() : null,
                'calibration_date' => $calDate->toDateString(),
                'next_due_date' => $nextDue->toDateString(),
                'certificate_no' => $data['certificate_no'] ?? null,
                'certificate_file_path' => $data['certificate_file_path'] ?? null,
                'traceability' => $data['traceability'] ?? 'SI via KAN (ISO/IEC 17025)',
                'uncertainty' => isset($data['uncertainty']) && $data['uncertainty'] !== '' ? (float) $data['uncertainty'] : null,
                'result' => $result,
                'cost' => isset($data['cost']) && $data['cost'] !== '' ? (float) $data['cost'] : null,
                'po_number' => $data['po_number'] ?? null,
                'budget_year' => ! empty($data['budget_year']) ? (int) $data['budget_year'] : (int) $calDate->year,
                'notes' => $data['notes'] ?? null,
                'approval_status' => 'draft',
                'is_locked' => false,
                'created_by' => $actor?->id,
            ]);

            $sort = 1;
            foreach ($points as $pt) {
                if (! isset($pt['nominal_value']) || $pt['nominal_value'] === '') {
                    continue;
                }
                $nom = (float) $pt['nominal_value'];
                $asFound = isset($pt['as_found']) && $pt['as_found'] !== '' ? (float) $pt['as_found'] : null;
                $asLeft = isset($pt['as_left']) && $pt['as_left'] !== '' ? (float) $pt['as_left'] : $asFound;
                $tol = isset($pt['tolerance']) && $pt['tolerance'] !== '' ? (float) $pt['tolerance'] : $instrument->tolerance;
                $err = $asLeft !== null ? round($asLeft - $nom, 5) : null;
                $verdict = $pt['verdict'] ?? (($err !== null && $tol !== null && abs($err) > abs($tol)) ? 'fail' : 'pass');

                $record->points()->create([
                    'sort_order' => $sort++,
                    'nominal_value' => $nom,
                    'as_found' => $asFound,
                    'as_left' => $asLeft,
                    'error' => $err,
                    'uncertainty' => isset($pt['uncertainty']) && $pt['uncertainty'] !== '' ? (float) $pt['uncertainty'] : null,
                    'tolerance' => $tol,
                    'verdict' => $verdict,
                ]);
            }

            if ($schedule) {
                $schedule->update(['status' => 'done']);
            }

            if ($result === 'fail') {
                $this->handleInstrumentFail($instrument, $calDate, $record, null, $actor);
            } else {
                $prevStatus = $instrument->status;
                $instrument->update([
                    'last_calibrated_at' => $calDate->toDateString(),
                    'next_calibration_due' => $nextDue->toDateString(),
                    'status' => 'active',
                ]);
                if ($prevStatus !== 'active') {
                    $this->logStatusChange($instrument, $prevStatus, 'active', "Kalibrasi eksternal {$docNo} lulus ({$result})", 'calibration_record', $record->id, $actor?->id);
                }
            }

            return $record->load(['points', 'vendor', 'instrument']);
        });
    }

    /**
     * Simpan hasil Verifikasi Internal menggunakan alat acuan yang sudah terkalibrasi eksternal.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $points
     */
    public function recordVerification(
        MeasuringInstrument $instrument,
        MeasuringInstrument $referenceInstrument,
        array $data,
        array $points = [],
        ?InstrumentSchedule $schedule = null,
        ?User $actor = null
    ): VerificationRecord {
        $verDate = Carbon::parse((string) $data['verification_date'])->startOfDay();
        $refCal = $this->validateReferenceInstrument($referenceInstrument, $verDate);

        return DB::transaction(function () use ($instrument, $referenceInstrument, $refCal, $data, $points, $schedule, $actor, $verDate) {
            $interval = max(1, $instrument->effectiveVerificationMonths());
            $nextDue = ! empty($data['next_due_date'])
                ? Carbon::parse((string) $data['next_due_date'])->startOfDay()
                : $verDate->copy()->addMonths($interval);

            $computedAnyFail = false;
            $preparedPoints = [];
            $sort = 1;
            foreach ($points as $pt) {
                if (! isset($pt['standard_value']) || $pt['standard_value'] === '') {
                    continue;
                }
                $std = (float) $pt['standard_value'];
                $r1 = isset($pt['reading_1']) && $pt['reading_1'] !== '' ? (float) $pt['reading_1'] : null;
                $r2 = isset($pt['reading_2']) && $pt['reading_2'] !== '' ? (float) $pt['reading_2'] : null;
                $r3 = isset($pt['reading_3']) && $pt['reading_3'] !== '' ? (float) $pt['reading_3'] : null;
                $readings = array_values(array_filter([$r1, $r2, $r3], fn ($v) => $v !== null));
                $avg = $readings !== [] ? round(array_sum($readings) / count($readings), 5) : null;
                $dev = $avg !== null ? round($avg - $std, 5) : null;
                $tol = isset($pt['tolerance']) && $pt['tolerance'] !== '' ? (float) $pt['tolerance'] : $instrument->tolerance;
                $verdict = ($dev !== null && $tol !== null && abs($dev) > abs($tol)) ? 'fail' : 'pass';
                if ($verdict === 'fail') {
                    $computedAnyFail = true;
                }

                $preparedPoints[] = [
                    'sort_order' => $sort++,
                    'standard_value' => $std,
                    'reading_1' => $r1,
                    'reading_2' => $r2,
                    'reading_3' => $r3,
                    'average' => $avg,
                    'deviation' => $dev,
                    'tolerance' => $tol,
                    'verdict' => $verdict,
                ];
            }

            $result = ! empty($data['result'])
                ? (string) $data['result']
                : ($computedAnyFail ? 'fail' : 'pass');

            $seq = VerificationRecord::whereYear('verification_date', $verDate->year)->count() + 1;
            $docNo = sprintf('QA-VER-%s-%04d', $verDate->format('Ym'), $seq);

            $record = VerificationRecord::create([
                'document_no' => $docNo,
                'instrument_schedule_id' => $schedule?->id,
                'measuring_instrument_id' => $instrument->id,
                'reference_instrument_id' => $referenceInstrument->id,
                'reference_calibration_record_id' => $refCal->id,
                'verification_date' => $verDate->toDateString(),
                'next_due_date' => $nextDue->toDateString(),
                'method_ref' => $data['method_ref'] ?? 'IK-QA-VER-01',
                'ambient_temperature' => isset($data['ambient_temperature']) && $data['ambient_temperature'] !== '' ? (float) $data['ambient_temperature'] : null,
                'ambient_humidity' => isset($data['ambient_humidity']) && $data['ambient_humidity'] !== '' ? (float) $data['ambient_humidity'] : null,
                'result' => $result,
                'impact_status' => 'none',
                'notes' => $data['notes'] ?? null,
                'verified_by' => $actor?->id,
                'approval_status' => 'draft',
                'is_locked' => false,
            ]);

            foreach ($preparedPoints as $pRow) {
                $record->points()->create($pRow);
            }

            if ($schedule) {
                $schedule->update(['status' => 'done']);
            }

            if ($result === 'fail') {
                $this->handleInstrumentFail($instrument, $verDate, null, $record, $actor);
            } else {
                $prevStatus = $instrument->status;
                $instrument->update([
                    'last_verified_at' => $verDate->toDateString(),
                    'next_verification_due' => $nextDue->toDateString(),
                    'status' => 'active',
                ]);
                if ($prevStatus !== 'active') {
                    $this->logStatusChange($instrument, $prevStatus, 'active', "Verifikasi internal {$docNo} lulus (PASS)", 'verification_record', $record->id, $actor?->id);
                }
            }

            return $record->load(['points', 'referenceInstrument', 'referenceCalibration', 'instrument']);
        });
    }

    /**
     * Tangani hasil NG: karantina otomatis, buat dokumen ketidaksesuaian, dan tandai efek berantai
     * bila alat tersebut merupakan Alat Acuan (Master Standard) bagi verifikasi internal lain.
     */
    private function handleInstrumentFail(
        MeasuringInstrument $instrument,
        Carbon $foundDate,
        ?CalibrationRecord $calRecord,
        ?VerificationRecord $verRecord,
        ?User $actor
    ): InstrumentNonconformity {
        $prevStatus = $instrument->status;
        $lastGoodDate = $calRecord
            ? $instrument->last_calibrated_at
            : $instrument->last_verified_at;

        $instrument->update(['status' => 'quarantine']);

        $sourceType = $calRecord ? 'calibration_record' : 'verification_record';
        $sourceId = $calRecord?->id ?? $verRecord?->id;
        $sourceDoc = $calRecord?->document_no ?? $verRecord?->document_no ?? '-';

        $this->logStatusChange(
            $instrument,
            $prevStatus,
            'quarantine',
            "Karantina otomatis karena hasil NG pada {$sourceDoc}",
            $sourceType,
            $sourceId,
            $actor?->id
        );

        // Efek berantai: jika alat ini adalah alat acuan, tandai semua verifikasi yang memakainya
        // sejak tanggal kalibrasi OK terakhir sebagai 'need_review'.
        $impactedCount = 0;
        if ($calRecord && $instrument->is_reference_standard) {
            $impactQuery = VerificationRecord::query()
                ->where('reference_instrument_id', $instrument->id)
                ->whereDate('verification_date', '<=', $foundDate->toDateString());

            if ($lastGoodDate) {
                $impactQuery->whereDate('verification_date', '>=', $lastGoodDate->toDateString());
            }

            $impactedCount = $impactQuery->update(['impact_status' => 'need_review']);
        }

        $seq = InstrumentNonconformity::whereYear('found_date', $foundDate->year)->count() + 1;
        $ncDoc = sprintf('QA-NCR-MI-%s-%04d', $foundDate->format('Ym'), $seq);

        return InstrumentNonconformity::create([
            'document_no' => $ncDoc,
            'measuring_instrument_id' => $instrument->id,
            'calibration_record_id' => $calRecord?->id,
            'verification_record_id' => $verRecord?->id,
            'found_date' => $foundDate->toDateString(),
            'last_good_date' => $lastGoodDate?->toDateString(),
            'impact_assessment' => $impactedCount > 0
                ? "Alat acuan NG: {$impactedCount} verifikasi internal sejak ".($lastGoodDate?->format('d-m-Y') ?? 'awal').' ditandai Perlu Evaluasi Dampak.'
                : 'Alat ukur dikarantina otomatis. Lakukan evaluasi dampak terhadap produk yang diukur sejak tanggal OK terakhir.',
            'status' => 'open',
        ]);
    }

    public function logStatusChange(
        MeasuringInstrument $instrument,
        ?string $fromStatus,
        string $toStatus,
        string $reason,
        ?string $sourceType = 'manual',
        ?int $sourceId = null,
        ?int $userId = null
    ): void {
        InstrumentStatusLog::create([
            'measuring_instrument_id' => $instrument->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => mb_substr($reason, 0, 255),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'changed_by' => $userId,
        ]);
    }

    /**
     * Bangun matriks 12 bulan (Jan–Des) seperti Excel FES-PQA-0-002 + ringkasan budget tahunan.
     *
     * @return array<string, mixed>
     */
    public function buildAnnualMatrix(int $year, string $type = 'calibration', ?string $locationFilter = null): array
    {
        $instruments = MeasuringInstrument::with(['category', 'latestCalibration'])
            ->where('is_active', true)
            ->when($type === 'calibration', fn ($q) => $q->whereIn('control_method', ['calibration', 'both']))
            ->when($type === 'verification', fn ($q) => $q->whereIn('control_method', ['verification', 'both']))
            ->when($locationFilter, fn ($q) => $q->where(function ($sub) use ($locationFilter) {
                $sub->where('location', $locationFilter)->orWhere('line_code', $locationFilter);
            }))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $instIds = $instruments->pluck('id')->all();

        $schedulesByInst = InstrumentSchedule::query()
            ->whereIn('measuring_instrument_id', $instIds)
            ->where('type', $type)
            ->whereYear('planned_date', $year)
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('planned_date')
            ->get()
            ->groupBy('measuring_instrument_id');

        $calRecordsByInst = CalibrationRecord::with('vendor')
            ->whereIn('measuring_instrument_id', $instIds)
            ->whereYear('calibration_date', $year)
            ->orderBy('calibration_date')
            ->get()
            ->groupBy('measuring_instrument_id');

        $verRecordsByInst = VerificationRecord::with('referenceInstrument')
            ->whereIn('measuring_instrument_id', $instIds)
            ->whereYear('verification_date', $year)
            ->orderBy('verification_date')
            ->get()
            ->groupBy('measuring_instrument_id');

        $rows = [];
        $budgetByMonth = array_fill(1, 12, ['estimated' => 0.0, 'actual' => 0.0, 'count' => 0]);
        $totalEstimated = 0.0;
        $totalActual = 0.0;

        foreach ($instruments as $idx => $inst) {
            $months = [];
            for ($m = 1; $m <= 12; $m++) {
                $months[$m] = ['plan' => false, 'actual' => false, 'reschedule' => false, 'fail' => false, 'schedule' => null, 'record' => null];
            }

            // Planning dari next_due jika berada di tahun terpilih
            $dueField = $type === 'calibration' ? $inst->next_calibration_due : $inst->next_verification_due;
            if ($dueField && (int) $dueField->year === $year) {
                $dm = (int) $dueField->month;
                $months[$dm]['plan'] = true;
                if ($type === 'calibration' && $inst->estimated_cost) {
                    $budgetByMonth[$dm]['estimated'] += (float) $inst->estimated_cost;
                    $budgetByMonth[$dm]['count']++;
                    $totalEstimated += (float) $inst->estimated_cost;
                }
            }

            foreach (($schedulesByInst->get($inst->id) ?? collect()) as $sch) {
                $pm = (int) $sch->planned_date->month;
                $months[$pm]['plan'] = true;
                $months[$pm]['schedule'] = $sch;
                if ($sch->rescheduled_from) {
                    $months[$pm]['reschedule'] = true;
                }
            }

            $recs = $type === 'calibration'
                ? ($calRecordsByInst->get($inst->id) ?? collect())
                : ($verRecordsByInst->get($inst->id) ?? collect());

            foreach ($recs as $rec) {
                $rm = $type === 'calibration'
                    ? (int) $rec->calibration_date->month
                    : (int) $rec->verification_date->month;
                $months[$rm]['actual'] = true;
                $months[$rm]['record'] = $rec;
                if ($rec->result === 'fail') {
                    $months[$rm]['fail'] = true;
                }
                if ($type === 'calibration' && $rec->cost) {
                    $budgetByMonth[$rm]['actual'] += (float) $rec->cost;
                    $totalActual += (float) $rec->cost;
                }
            }

            $rows[] = [
                'no' => $idx + 1,
                'instrument' => $inst,
                'months' => $months,
                'health' => $inst->healthColor(),
            ];
        }

        return [
            'year' => $year,
            'type' => $type,
            'rows' => $rows,
            'budget' => [
                'total_estimated' => $totalEstimated,
                'total_actual' => $totalActual,
                'by_month' => $budgetByMonth,
            ],
        ];
    }

    /**
     * Ambil daftar seluruh karyawan aktif dari ERP `project_epindo.karyawan_all`
     * (fallback ke tabel `users` aktif jika koneksi ERP tidak tersedia).
     *
     * @return \Illuminate\Support\Collection<int, array{id:int, nik:string, nama:string, lane:string, sub_departemen:string, jabatan:string, status:string}>
     */
    public function activeEmployees(bool $fresh = false): \Illuminate\Support\Collection
    {
        if (! $fresh && ! app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Cache::remember(
                'qa_calibration_active_employees',
                now()->addMinutes(10),
                fn () => $this->fetchActiveEmployeesFresh()
            );
        }

        return $this->fetchActiveEmployeesFresh();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{id:int, nik:string, nama:string, lane:string, sub_departemen:string, jabatan:string, status:string}>
     */
    private function fetchActiveEmployeesFresh(): \Illuminate\Support\Collection
    {
        $inactiveStatuses = ['RESIGN', 'OUT', 'NON AKTIF', 'TIDAK AKTIF', 'PHK', 'BERHENTI', 'KELUAR'];

        try {
            $rows = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->whereNotNull('nama')
                ->where('nama', '!=', '')
                ->orderBy('nama')
                ->get(['id', 'nik', 'nama', 'lane', 'sub_departemen', 'jabatan', 'status']);

            $active = $rows->filter(function ($r) use ($inactiveStatuses) {
                $st = strtoupper(trim((string) ($r->status ?? '')));

                return ! in_array($st, $inactiveStatuses, true);
            })->map(fn ($r) => [
                'id' => (int) $r->id,
                'nik' => trim((string) ($r->nik ?? '')),
                'nama' => trim(preg_replace('/\s+/', ' ', (string) $r->nama) ?: (string) $r->nama),
                'lane' => strtoupper(trim((string) ($r->lane ?? ''))),
                'sub_departemen' => strtoupper(trim((string) ($r->sub_departemen ?? ''))),
                'jabatan' => strtoupper(trim((string) ($r->jabatan ?? ''))),
                'status' => strtoupper(trim((string) ($r->status ?? 'AKTIF'))),
            ])->values();

            if ($active->isNotEmpty()) {
                return $active;
            }
        } catch (\Throwable) {
            // Fallback ke users aktif lokal
        }

        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'nik' => '',
                'nama' => trim($u->name),
                'lane' => '',
                'sub_departemen' => '',
                'jabatan' => strtoupper($u->role?->label() ?? 'STAFF'),
                'status' => 'AKTIF',
            ])->values();
    }

    /**
     * Sinkronkan PIC seluruh alat ukur aktif berdasarkan data karyawan aktif (`karyawan_all`).
     *
     * - Jika alat sudah punya PIC yang masih aktif dan `$overwriteExisting = false`, nama/NIK/jabatan
     *   disegarkan tanpa mengganti orangnya.
     * - Jika PIC belum diisi, sudah tidak aktif (resign), atau `$overwriteExisting = true`,
     *   dipilih karyawan aktif terbaik (prioritas Supervisor -> Senior Leader -> Leader -> Staff)
     *   sesuai tempat/line alat ukur tersebut.
     *
     * @return array{total:int, synced:int, refreshed:int, reassigned_inactive:int, unmatched:int, employees_loaded:int}
     */
    public function syncPicsFromActiveEmployees(bool $overwriteExisting = false): array
    {
        $employees = $this->activeEmployees(true);
        $summary = [
            'total' => 0,
            'synced' => 0,
            'refreshed' => 0,
            'reassigned_inactive' => 0,
            'unmatched' => 0,
            'employees_loaded' => $employees->count(),
        ];

        if ($employees->isEmpty()) {
            return $summary;
        }

        $empById = $employees->keyBy('id');
        $usersByLowerName = User::query()
            ->where('is_active', true)
            ->get(['id', 'name'])
            ->keyBy(fn (User $u) => strtolower(trim($u->name)));

        $instruments = MeasuringInstrument::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $summary['total'] = $instruments->count();
        $now = now();

        foreach ($instruments as $inst) {
            $currentEmpId = $inst->pic_employee_id ? (int) $inst->pic_employee_id : null;
            $currentEmp = $currentEmpId ? $empById->get($currentEmpId) : null;

            // Jika sudah ada PIC & masih aktif serta tidak overwrite, cukup segarkan atribut nama/NIK/jabatan
            if ($currentEmp && ! $overwriteExisting) {
                $matchedUser = $usersByLowerName->get(strtolower($currentEmp['nama']));
                $inst->update([
                    'pic_user_id' => $matchedUser?->id ?? $inst->pic_user_id,
                    'pic_nik' => $currentEmp['nik'] ?: null,
                    'pic_name' => $currentEmp['nama'],
                    'pic_position' => $currentEmp['jabatan'] ?: null,
                    'pic_synced_at' => $now,
                ]);
                $summary['refreshed']++;

                continue;
            }

            $wasInactive = $currentEmpId !== null && $currentEmp === null;
            $chosen = $this->pickActiveEmployeeForLocation(
                $employees,
                (string) ($inst->location ?: $inst->line_code ?: 'PQA')
            );

            if (! $chosen) {
                $summary['unmatched']++;

                continue;
            }

            $matchedUser = $usersByLowerName->get(strtolower($chosen['nama']));

            $inst->update([
                'pic_user_id' => $matchedUser?->id ?? $inst->pic_user_id,
                'pic_employee_id' => $chosen['id'],
                'pic_nik' => $chosen['nik'] ?: null,
                'pic_name' => $chosen['nama'],
                'pic_position' => $chosen['jabatan'] ?: null,
                'pic_synced_at' => $now,
            ]);

            $summary['synced']++;
            if ($wasInactive) {
                $summary['reassigned_inactive']++;
            }
        }

        return $summary;
    }

    /**
     * Pilih karyawan aktif terbaik untuk lokasi/line alat ukur.
     *
     * @param  \Illuminate\Support\Collection<int, array{id:int, nik:string, nama:string, lane:string, sub_departemen:string, jabatan:string, status:string}>  $employees
     * @return array{id:int, nik:string, nama:string, lane:string, sub_departemen:string, jabatan:string, status:string}|null
     */
    private function pickActiveEmployeeForLocation(\Illuminate\Support\Collection $employees, string $location): ?array
    {
        $loc = strtoupper(trim($location));

        $candidates = match ($loc) {
            'PLB', 'LAB' => $employees->filter(fn ($e) => $e['lane'] === 'QA' && str_contains($e['sub_departemen'], 'LAB'))
                ->whenEmpty(fn () => $employees->filter(fn ($e) => in_array($e['lane'], ['QA', 'QC'], true))),
            'PQA', 'QA', 'QC' => $employees->filter(fn ($e) => in_array($e['lane'], ['QA', 'QC'], true)),
            'PWH', 'WH', 'WAREHOUSE' => $employees->filter(fn ($e) => str_contains($e['lane'], 'WAREHOUSE')),
            'APC' => $employees->filter(fn ($e) => in_array($e['lane'], ['PURCHASING', 'CSO', 'ACCOUNTING'], true)),
            'MTC' => $employees->filter(fn ($e) => str_contains($e['lane'], 'MTC') || str_contains($e['sub_departemen'], 'MTC')),
            'PHC', 'PHC1' => $employees->filter(fn ($e) => in_array($e['lane'], ['PHC1', 'PHC'], true)),
            'PZI', 'PZIR' => $employees->filter(fn ($e) => in_array($e['lane'], ['PZIR', 'PZI'], true)),
            'PZ6' => $employees->filter(fn ($e) => $e['lane'] === 'PZ6'),
            'PN1' => $employees->filter(fn ($e) => $e['lane'] === 'PN1'),
            'PBR' => $employees->filter(fn ($e) => $e['lane'] === 'PBR'),
            'PEN' => $employees->filter(fn ($e) => $e['lane'] === 'PEN'),
            default => $employees->filter(fn ($e) => $e['lane'] === $loc || str_contains($e['sub_departemen'], $loc)),
        };

        if ($candidates->isEmpty()) {
            $candidates = $employees->filter(fn ($e) => in_array($e['lane'], ['QA', 'QC'], true));
        }
        if ($candidates->isEmpty()) {
            $candidates = $employees;
        }

        $rankJabatan = function (string $jabatan): int {
            if (str_contains($jabatan, 'SUPERVISOR') || str_contains($jabatan, 'SPV')) {
                return 1;
            }
            if (str_contains($jabatan, 'SENIOR LEADER')) {
                return 2;
            }
            if (str_contains($jabatan, 'LEADER')) {
                return 3;
            }
            if (str_contains($jabatan, 'STAFF') || str_contains($jabatan, 'ADMIN')) {
                return 4;
            }
            if (str_contains($jabatan, 'MANAGER')) {
                return 5;
            }

            return 6;
        };

        return $candidates
            ->sortBy(fn ($e) => sprintf('%d|%s', $rankJabatan($e['jabatan']), $e['nama']))
            ->first();
    }

    /**
     * Tandai jadwal kalibrasi/verifikasi yang melewati due_date menjadi `overdue`
     * dan rangkum alat ukur jatuh tempo dalam <= 30 hari & <= 7 hari untuk pengingat harian.
     *
     * @return array{marked_overdue:int, due_7d:int, due_30d:int, overdue_instruments:int}
     */
    public function markOverdueAndSummarizeDue(?Carbon $refDate = null): array
    {
        $ref = ($refDate ?? today())->copy()->startOfDay();

        $markedOverdue = InstrumentSchedule::query()
            ->where('status', 'scheduled')
            ->where(function ($q) use ($ref) {
                $q->whereDate('due_date', '<', $ref->toDateString())
                    ->orWhere(function ($q2) use ($ref) {
                        $q2->whereNull('due_date')->whereDate('planned_date', '<', $ref->toDateString());
                    });
            })
            ->update(['status' => 'overdue']);

        $active = MeasuringInstrument::query()
            ->where('is_active', true)
            ->where('status', 'active')
            ->get();

        $due7 = 0;
        $due30 = 0;
        $overdueInst = 0;

        foreach ($active as $inst) {
            $dates = [];
            if ($inst->needsExternalCalibration() && $inst->next_calibration_due) {
                $dates[] = $inst->next_calibration_due->copy()->startOfDay();
            }
            if ($inst->needsInternalVerification() && $inst->next_verification_due) {
                $dates[] = $inst->next_verification_due->copy()->startOfDay();
            }
            if ($dates === []) {
                continue;
            }
            usort($dates, fn (Carbon $a, Carbon $b) => $a->timestamp <=> $b->timestamp);
            $nearest = $dates[0];

            if ($nearest->lt($ref)) {
                $overdueInst++;
            } elseif ($nearest->lte($ref->copy()->addDays(7))) {
                $due7++;
            } elseif ($nearest->lte($ref->copy()->addDays(30))) {
                $due30++;
            }
        }

        Cache::forget('qa_calibration_alert_summary_'.$ref->toDateString());

        return [
            'marked_overdue' => $markedOverdue,
            'due_7d' => $due7,
            'due_30d' => $due30,
            'overdue_instruments' => $overdueInst,
        ];
    }

    /**
     * Ringkasan notifikasi kalibrasi/verifikasi jatuh tempo untuk bel notifikasi topbar ERP.
     * Di-cache 5 menit agar tidak menambah beban query di setiap request halaman.
     *
     * @return array{overdue_count:int, due_7d_count:int, due_30d_count:int, total_urgent:int, top_items:array<int, array<string, mixed>>}
     */
    public function calibrationAlertSummary(?Carbon $refDate = null): array
    {
        $ref = ($refDate ?? today())->copy()->startOfDay();
        $cacheKey = 'qa_calibration_alert_summary_'.$ref->toDateString();

        $compute = function () use ($ref): array {
            $active = MeasuringInstrument::query()
                ->where('is_active', true)
                ->where('status', 'active')
                ->get(['id', 'code', 'name', 'control_method', 'location', 'line_code', 'next_calibration_due', 'next_verification_due']);

            $overdue = 0;
            $due7 = 0;
            $due30 = 0;
            $urgentItems = [];

            foreach ($active as $inst) {
                $candidates = [];
                if ($inst->needsExternalCalibration() && $inst->next_calibration_due) {
                    $candidates[] = ['type' => 'Kalibrasi', 'date' => $inst->next_calibration_due->copy()->startOfDay()];
                }
                if ($inst->needsInternalVerification() && $inst->next_verification_due) {
                    $candidates[] = ['type' => 'Verifikasi', 'date' => $inst->next_verification_due->copy()->startOfDay()];
                }
                if ($candidates === []) {
                    continue;
                }
                usort($candidates, fn (array $a, array $b) => $a['date']->timestamp <=> $b['date']->timestamp);
                $nearest = $candidates[0];
                $daysDiff = (int) $ref->diffInDays($nearest['date'], false);

                if ($daysDiff < 0) {
                    $overdue++;
                    $urgentItems[] = [
                        'id' => $inst->id,
                        'code' => $inst->code,
                        'name' => $inst->name,
                        'type' => $nearest['type'],
                        'due_date' => $nearest['date']->format('d-m-Y'),
                        'days_diff' => $daysDiff,
                        'severity' => 'overdue',
                    ];
                } elseif ($daysDiff <= 7) {
                    $due7++;
                    $urgentItems[] = [
                        'id' => $inst->id,
                        'code' => $inst->code,
                        'name' => $inst->name,
                        'type' => $nearest['type'],
                        'due_date' => $nearest['date']->format('d-m-Y'),
                        'days_diff' => $daysDiff,
                        'severity' => 'due_7d',
                    ];
                } elseif ($daysDiff <= 30) {
                    $due30++;
                }
            }

            usort($urgentItems, fn (array $a, array $b) => $a['days_diff'] <=> $b['days_diff']);

            return [
                'overdue_count' => $overdue,
                'due_7d_count' => $due7,
                'due_30d_count' => $due30,
                'total_urgent' => $overdue + $due7,
                'top_items' => array_slice($urgentItems, 0, 5),
            ];
        };

        if (app()->runningUnitTests()) {
            return $compute();
        }

        return Cache::remember($cacheKey, now()->addMinutes(5), $compute);
    }
}
