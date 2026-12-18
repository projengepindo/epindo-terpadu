<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\CalibrationRecord;
use App\Models\CalibrationVendor;
use App\Models\InstrumentCategory;
use App\Models\InstrumentNonconformity;
use App\Models\InstrumentSchedule;
use App\Models\MeasuringInstrument;
use App\Models\VerificationRecord;
use App\Services\AuditLogger;
use App\Services\InstrumentCalibrationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InstrumentCalibrationController extends Controller
{
    public function __construct(private readonly InstrumentCalibrationService $service) {}

    private function ensureCanManage(): void
    {
        $user = Auth::user();
        $ok = $user !== null && in_array($user->role, [
            Role::SuperAdmin,
            Role::Management,
            Role::DivisionHead,
        ], true);
        abort_unless($ok, 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat mengelola master & jadwal kalibrasi.');
    }

    private function ensureCanInput(): void
    {
        $role = Auth::user()?->role;
        abort_unless((bool) ($role?->canInput() || $role?->canApprove()), 403, 'Anda tidak memiliki akses input kalibrasi/verifikasi.');
    }

    private function ensureCanApprove(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->role?->canApprove() || $user->isSuperAdmin()), 403, 'Anda tidak berhak menyetujui dokumen kalibrasi/verifikasi.');
    }

    /**
     * Tambah alat ukur baru (untuk kalibrasi eksternal, verifikasi internal, atau keduanya).
     */
    public function storeInstrument(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'code' => 'nullable|string|max:40|unique:measuring_instruments,code',
            'instrument_category_id' => 'nullable|exists:instrument_categories,id',
            'name' => 'required|string|max:160',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:120',
            'range_text' => 'nullable|string|max:80',
            'unit' => 'nullable|string|max:30',
            'tolerance' => 'nullable|numeric',
            'line_code' => 'nullable|string|max:24',
            'location' => 'nullable|string|max:80',
            'pic_employee_id' => 'nullable|integer',
            'control_method' => 'required|in:calibration,verification,both',
            'is_reference_standard' => 'nullable|boolean',
            'calibration_interval_months' => 'nullable|integer|min:1|max:60',
            'verification_interval_months' => 'nullable|integer|min:1|max:60',
            'last_calibrated_at' => 'nullable|date',
            'next_calibration_due' => 'nullable|date',
            'last_verified_at' => 'nullable|date',
            'next_verification_due' => 'nullable|date',
            'estimated_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $nextNum = (int) MeasuringInstrument::withTrashed()->max('id') + 1;
            $code = sprintf('EPD-MI-%03d', $nextNum);
        }

        $calInterval = (int) ($validated['calibration_interval_months'] ?? 12);
        $verInterval = (int) ($validated['verification_interval_months'] ?? 6);
        $nextCalDue = $validated['next_calibration_due']
            ?? (! empty($validated['last_calibrated_at']) ? Carbon::parse($validated['last_calibrated_at'])->addMonths($calInterval)->toDateString() : null);
        $nextVerDue = $validated['next_verification_due']
            ?? (! empty($validated['last_verified_at']) ? Carbon::parse($validated['last_verified_at'])->addMonths($verInterval)->toDateString() : null);

        $picData = $this->resolvePicFields(! empty($validated['pic_employee_id']) ? (int) $validated['pic_employee_id'] : null);

        $instrument = MeasuringInstrument::create(array_merge([
            'code' => $code,
            'instrument_category_id' => $validated['instrument_category_id'] ?? null,
            'name' => $validated['name'],
            'brand' => $validated['brand'] ?? null,
            'model' => $validated['model'] ?? null,
            'serial_number' => $validated['serial_number'] ?? null,
            'range_text' => $validated['range_text'] ?? null,
            'unit' => $validated['unit'] ?? null,
            'tolerance' => $validated['tolerance'] ?? null,
            'line_code' => ! empty($validated['line_code']) ? strtoupper((string) $validated['line_code']) : (! empty($validated['location']) ? strtoupper((string) $validated['location']) : null),
            'location' => ! empty($validated['location']) ? strtoupper((string) $validated['location']) : null,
            'control_method' => $validated['control_method'],
            'is_reference_standard' => (bool) ($validated['is_reference_standard'] ?? false),
            'calibration_interval_months' => in_array($validated['control_method'], ['calibration', 'both'], true) ? $calInterval : null,
            'verification_interval_months' => in_array($validated['control_method'], ['verification', 'both'], true) ? $verInterval : null,
            'last_calibrated_at' => $validated['last_calibrated_at'] ?? null,
            'next_calibration_due' => $nextCalDue,
            'last_verified_at' => $validated['last_verified_at'] ?? null,
            'next_verification_due' => $nextVerDue,
            'estimated_cost' => $validated['estimated_cost'] ?? null,
            'status' => 'active',
            'is_active' => true,
            'notes' => $validated['notes'] ?? null,
            'sort_order' => (int) MeasuringInstrument::max('sort_order') + 1,
        ], $picData));

        AuditLogger::log('create', $instrument, "Menambahkan alat ukur {$instrument->code} ({$instrument->name}) [{$instrument->control_method}]");

        return back()->with('success', "Alat ukur {$instrument->code} — {$instrument->name} berhasil ditambahkan.");
    }

    /**
     * Edit konfigurasi alat ukur (termasuk ubah metode kalibrasi eksternal / verifikasi internal / aktif-nonaktif).
     */
    public function updateInstrument(Request $request, MeasuringInstrument $instrument): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:160',
            'brand' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:120',
            'range_text' => 'nullable|string|max:80',
            'location' => 'nullable|string|max:80',
            'pic_employee_id' => 'nullable|integer',
            'control_method' => 'sometimes|required|in:calibration,verification,both',
            'is_reference_standard' => 'nullable|boolean',
            'calibration_interval_months' => 'nullable|integer|min:1|max:60',
            'verification_interval_months' => 'nullable|integer|min:1|max:60',
            'next_calibration_due' => 'nullable|date',
            'next_verification_due' => 'nullable|date',
            'estimated_cost' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:active,at_vendor,quarantine,repair,scrapped,lost',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        $prevStatus = $instrument->status;
        $newStatus = $validated['status'] ?? $instrument->status;

        $updates = [
            'name' => $validated['name'] ?? $instrument->name,
            'brand' => array_key_exists('brand', $validated) ? $validated['brand'] : $instrument->brand,
            'serial_number' => array_key_exists('serial_number', $validated) ? $validated['serial_number'] : $instrument->serial_number,
            'range_text' => array_key_exists('range_text', $validated) ? $validated['range_text'] : $instrument->range_text,
            'location' => ! empty($validated['location']) ? strtoupper((string) $validated['location']) : $instrument->location,
            'line_code' => ! empty($validated['location']) ? strtoupper((string) $validated['location']) : $instrument->line_code,
            'control_method' => $validated['control_method'] ?? $instrument->control_method,
            'is_reference_standard' => $request->has('is_reference_standard') ? $request->boolean('is_reference_standard') : $instrument->is_reference_standard,
            'calibration_interval_months' => $validated['calibration_interval_months'] ?? $instrument->calibration_interval_months,
            'verification_interval_months' => $validated['verification_interval_months'] ?? $instrument->verification_interval_months,
            'next_calibration_due' => $validated['next_calibration_due'] ?? $instrument->next_calibration_due,
            'next_verification_due' => $validated['next_verification_due'] ?? $instrument->next_verification_due,
            'estimated_cost' => $validated['estimated_cost'] ?? $instrument->estimated_cost,
            'status' => $newStatus,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $instrument->is_active,
            'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $instrument->notes,
        ];

        if ($request->has('pic_employee_id')) {
            $updates = array_merge($updates, $this->resolvePicFields(! empty($validated['pic_employee_id']) ? (int) $validated['pic_employee_id'] : null));
        }

        $instrument->update($updates);

        if ($prevStatus !== $newStatus) {
            $this->service->logStatusChange($instrument, $prevStatus, $newStatus, 'Perubahan status manual oleh '.Auth::user()?->name, 'manual', null, Auth::id());
        }

        AuditLogger::log('update', $instrument, "Memperbarui alat ukur {$instrument->code} ({$instrument->name})");

        return back()->with('success', "Alat ukur {$instrument->code} berhasil diperbarui.");
    }

    /**
     * Kurangi / hapus (soft delete) alat ukur dari daftar kalibrasi/verifikasi.
     */
    public function destroyInstrument(MeasuringInstrument $instrument): RedirectResponse
    {
        $this->ensureCanManage();

        $code = $instrument->code;
        $name = $instrument->name;
        $instrument->update(['is_active' => false]);
        $instrument->delete();

        AuditLogger::log('delete', $instrument, "Menghapus alat ukur {$code} ({$name}) dari daftar kalibrasi/verifikasi");

        return back()->with('success', "Alat ukur {$code} ({$name}) dihapus dari daftar aktif.");
    }

    /**
     * Tambah vendor kalibrasi eksternal terakreditasi KAN.
     */
    public function storeVendor(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'accreditation_body' => 'nullable|string|max:60',
            'accreditation_no' => 'nullable|string|max:80',
            'accreditation_scope' => 'nullable|string|max:1000',
            'accreditation_valid_until' => 'nullable|date',
            'contact_person' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:120',
            'address' => 'nullable|string|max:500',
        ]);

        $vendor = CalibrationVendor::create(array_merge($validated, [
            'accreditation_body' => $validated['accreditation_body'] ?: 'KAN',
            'is_active' => true,
        ]));

        AuditLogger::log('create', $vendor, "Menambahkan vendor kalibrasi KAN {$vendor->name}");

        return back()->with('success', "Vendor kalibrasi {$vendor->name} berhasil ditambahkan.");
    }

    /**
     * Generate jadwal kalibrasi eksternal &/atau verifikasi internal 1 tahun penuh.
     */
    public function generateYear(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'year' => 'required|integer|min:2024|max:2035',
            'type' => 'nullable|in:calibration,verification',
        ]);

        $counts = $this->service->generateYearlySchedules(
            (int) $validated['year'],
            $validated['type'] ?? null,
            Auth::id()
        );

        return back()->with(
            'success',
            "Generate jadwal alat ukur tahun {$validated['year']}: {$counts['calibration']} kalibrasi eksternal, {$counts['verification']} verifikasi internal."
        );
    }

    /**
     * Pindahkan tanggal jadwal kalibrasi/verifikasi ke hari kerja valid (Senin–Jumat, libur nasional OFF).
     */
    public function reschedule(Request $request, InstrumentSchedule $schedule): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'to_date' => 'required|date',
            'reason' => 'nullable|string|max:255',
        ]);

        $this->service->reschedule($schedule, Carbon::parse($validated['to_date']), $validated['reason'] ?? null);

        return back()->with('success', "Jadwal {$schedule->document_no} dipindahkan ke ".Carbon::parse($validated['to_date'])->format('d-m-Y').'.');
    }

    /**
     * Simpan hasil Kalibrasi Eksternal (vendor KAN + biaya + PO + titik ukur).
     */
    public function storeCalibration(Request $request): RedirectResponse
    {
        $this->ensureCanInput();

        $validated = $request->validate([
            'measuring_instrument_id' => 'required|exists:measuring_instruments,id',
            'instrument_schedule_id' => 'nullable|exists:instrument_schedules,id',
            'calibration_vendor_id' => 'nullable|exists:calibration_vendors,id',
            'sent_date' => 'nullable|date',
            'received_date' => 'nullable|date',
            'calibration_date' => 'required|date',
            'next_due_date' => 'nullable|date|after_or_equal:calibration_date',
            'certificate_no' => 'nullable|string|max:120',
            'certificate_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'traceability' => 'nullable|string|max:160',
            'uncertainty' => 'nullable|numeric',
            'result' => 'required|in:pass,pass_adjusted,fail',
            'cost' => 'nullable|numeric|min:0',
            'po_number' => 'nullable|string|max:80',
            'budget_year' => 'nullable|integer|min:2024|max:2035',
            'notes' => 'nullable|string|max:1500',
            'points' => 'nullable|array',
        ]);

        $instrument = MeasuringInstrument::findOrFail((int) $validated['measuring_instrument_id']);
        $schedule = ! empty($validated['instrument_schedule_id'])
            ? InstrumentSchedule::find((int) $validated['instrument_schedule_id'])
            : null;

        if ($request->hasFile('certificate_file')) {
            $validated['certificate_file_path'] = $request->file('certificate_file')->store('calibration-certificates', 'local');
        }

        $record = $this->service->recordCalibration(
            $instrument,
            $validated,
            (array) ($validated['points'] ?? []),
            $schedule,
            Auth::user()
        );

        AuditLogger::log('create', $record, "Input kalibrasi eksternal {$record->document_no} untuk {$instrument->code} (hasil: {$record->result})");

        $msg = "Hasil kalibrasi eksternal {$record->document_no} untuk {$instrument->code} tersimpan (".strtoupper($record->result).').';
        if ($record->result === 'fail') {
            $msg .= ' Alat otomatis dikarantina & dokumen NG dibuat.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Simpan hasil Verifikasi Internal (wajib alat acuan terkalibrasi eksternal yang masih valid).
     */
    public function storeVerification(Request $request): RedirectResponse
    {
        $this->ensureCanInput();

        $validated = $request->validate([
            'measuring_instrument_id' => 'required|exists:measuring_instruments,id',
            'reference_instrument_id' => 'required|exists:measuring_instruments,id|different:measuring_instrument_id',
            'instrument_schedule_id' => 'nullable|exists:instrument_schedules,id',
            'verification_date' => 'required|date',
            'next_due_date' => 'nullable|date|after_or_equal:verification_date',
            'method_ref' => 'nullable|string|max:120',
            'ambient_temperature' => 'nullable|numeric',
            'ambient_humidity' => 'nullable|numeric',
            'result' => 'nullable|in:pass,fail',
            'notes' => 'nullable|string|max:1500',
            'points' => 'nullable|array',
        ]);

        $instrument = MeasuringInstrument::findOrFail((int) $validated['measuring_instrument_id']);
        $reference = MeasuringInstrument::findOrFail((int) $validated['reference_instrument_id']);
        $schedule = ! empty($validated['instrument_schedule_id'])
            ? InstrumentSchedule::find((int) $validated['instrument_schedule_id'])
            : null;

        $record = $this->service->recordVerification(
            $instrument,
            $reference,
            $validated,
            (array) ($validated['points'] ?? []),
            $schedule,
            Auth::user()
        );

        AuditLogger::log('create', $record, "Input verifikasi internal {$record->document_no} untuk {$instrument->code} memakai acuan {$reference->code} (hasil: {$record->result})");

        $msg = "Verifikasi internal {$record->document_no} ({$instrument->code} ← acuan {$reference->code}) tersimpan (".strtoupper($record->result).').';
        if ($record->result === 'fail') {
            $msg .= ' Alat otomatis dikarantina & dokumen NG dibuat.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Simpan Check Sheet Verifikasi Internal Thermocontroler (FES-PQA-0-043).
     * Otomatis membuat VerificationRecord + VerificationRecordPoint untuk setiap alat
     * Thermo Controller yang diisi, serta menyimpan arsip lengkap FES-PQA-0-043 untuk dicetak.
     */
    public function storeThermoVerification(Request $request, \App\Services\ThermoVerificationSheetService $sheetService): RedirectResponse
    {
        $this->ensureCanInput();

        $validated = $request->validate([
            'reference_instrument_id' => 'required|exists:measuring_instruments,id',
            'verification_date' => 'required|date',
            'periode' => 'nullable|string|max:80',
            'lokasi_sheet' => 'nullable|string|max:40',
            'ambient_temperature' => 'nullable|numeric',
            'ambient_humidity' => 'nullable|numeric',
            'notes' => 'nullable|string|max:1500',
            'rows' => 'required|array|min:1',
            'rows.*.measuring_instrument_id' => 'nullable|exists:measuring_instruments,id',
            'rows.*.lokasi' => 'nullable|string|max:40',
            'rows.*.nama_proses' => 'nullable|string|max:160',
            'rows.*.display' => 'nullable|numeric',
            'rows.*.aktual_1' => 'nullable|numeric',
            'rows.*.aktual_2' => 'nullable|numeric',
            'rows.*.aktual_3' => 'nullable|numeric',
            'rows.*.toleransi' => 'nullable|numeric',
            'rows.*.judgment_1' => 'nullable|string|max:10',
            'rows.*.action' => 'nullable|string|max:255',
            'rows.*.actual_after_1' => 'nullable|numeric',
            'rows.*.actual_after_2' => 'nullable|numeric',
            'rows.*.actual_after_3' => 'nullable|numeric',
            'rows.*.judgment_2' => 'nullable|string|max:10',
            'rows.*.keterangan' => 'nullable|string|max:255',
        ]);

        $reference = MeasuringInstrument::findOrFail((int) $validated['reference_instrument_id']);
        $normalizedRows = [];
        $recordIds = [];
        $docNos = [];
        $passCount = 0;
        $failCount = 0;

        foreach ((array) $validated['rows'] as $rawRow) {
            $hasContent = ! empty($rawRow['nama_proses'])
                || ! empty($rawRow['measuring_instrument_id'])
                || (isset($rawRow['display']) && $rawRow['display'] !== '')
                || (isset($rawRow['aktual_1']) && $rawRow['aktual_1'] !== '');

            if (! $hasContent) {
                continue;
            }

            $inst = ! empty($rawRow['measuring_instrument_id'])
                ? MeasuringInstrument::find((int) $rawRow['measuring_instrument_id'])
                : null;

            if ($inst) {
                $rawRow['instrument_code'] = $inst->code;
                if (empty($rawRow['lokasi'])) {
                    $rawRow['lokasi'] = $inst->location ?: $inst->line_code ?: '';
                }
                if (empty($rawRow['nama_proses'])) {
                    $rawRow['nama_proses'] = trim($inst->name.' '.($inst->brand ?: '').' '.($inst->model ?: ''));
                }
            }

            $row = $sheetService->normalizeRow($rawRow);

            // Jika baris memiliki alat terdaftar & nilai ukur, simpan ke tabel verification_records
            if ($inst && $inst->id !== $reference->id && $row['display'] !== null && ($row['aktual_1'] !== null || $row['aktual_2'] !== null || $row['aktual_3'] !== null)) {
                $useAfter = ($row['actual_after_1'] !== null || $row['actual_after_2'] !== null || $row['actual_after_3'] !== null);
                $point = [
                    'standard_value' => $row['display'],
                    'reading_1' => $useAfter ? $row['actual_after_1'] : $row['aktual_1'],
                    'reading_2' => $useAfter ? $row['actual_after_2'] : $row['aktual_2'],
                    'reading_3' => $useAfter ? $row['actual_after_3'] : $row['aktual_3'],
                    'tolerance' => $row['toleransi'] ?? 2.0,
                ];

                $finalResult = $row['final_verdict'] === 'NG' ? 'fail' : 'pass';
                $rowNotes = trim(implode(' | ', array_filter([
                    'FES-PQA-0-043',
                    $row['nama_proses'] !== '' ? 'Proses: '.$row['nama_proses'] : null,
                    $row['action'] !== '' ? 'Action: '.$row['action'] : null,
                    $row['keterangan'] !== '' ? $row['keterangan'] : null,
                    $validated['notes'] ?? null,
                ])));

                $record = $this->service->recordVerification(
                    $inst,
                    $reference,
                    [
                        'verification_date' => $validated['verification_date'],
                        'method_ref' => 'FES-PQA-0-043',
                        'ambient_temperature' => $validated['ambient_temperature'] ?? null,
                        'ambient_humidity' => $validated['ambient_humidity'] ?? null,
                        'result' => $finalResult,
                        'notes' => $rowNotes,
                    ],
                    [$point],
                    null,
                    Auth::user()
                );

                $row['verification_record_id'] = $record->id;
                $row['document_no'] = $record->document_no;
                $recordIds[] = $record->id;
                $docNos[] = $record->document_no;

                AuditLogger::log('create', $record, "Input verifikasi internal Thermocontroler (FES-PQA-0-043) {$record->document_no} untuk {$inst->code} (hasil: {$record->result})");
            }

            if ($row['final_verdict'] === 'NG') {
                $failCount++;
            } else {
                $passCount++;
            }

            $normalizedRows[] = $row;
        }

        if ($normalizedRows === []) {
            return back()->withErrors(['rows' => 'Minimal isi 1 baris pemeriksaan Thermocontroler sebelum menyimpan.']);
        }

        $verDate = \Carbon\Carbon::parse((string) $validated['verification_date']);
        $periode = trim((string) ($validated['periode'] ?? ''));
        if ($periode === '') {
            $periode = $verDate->translatedFormat('F Y');
        }

        $lokasiSheet = strtoupper(trim((string) ($validated['lokasi_sheet'] ?? '')));
        if ($lokasiSheet === '') {
            $locs = array_values(array_unique(array_filter(array_column($normalizedRows, 'lokasi'))));
            $lokasiSheet = count($locs) === 1 ? $locs[0] : (count($locs) > 1 ? implode(', ', array_slice($locs, 0, 3)) : 'ALL');
        }

        $sheet = $sheetService->save([
            'document_no' => 'FES-PQA-0-043-'.$verDate->format('Ymd').'-'.str_pad((string) (count($sheetService->listAll($verDate->year)) + 1), 3, '0', STR_PAD_LEFT),
            'periode' => $periode,
            'lokasi' => $lokasiSheet,
            'verification_date' => $verDate->toDateString(),
            'reference_instrument_id' => $reference->id,
            'reference_instrument_code' => $reference->code,
            'reference_instrument_name' => $reference->name,
            'reference_serial_number' => $reference->serial_number,
            'ambient_temperature' => $validated['ambient_temperature'] ?? null,
            'ambient_humidity' => $validated['ambient_humidity'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'rows' => $normalizedRows,
            'summary' => [
                'total' => count($normalizedRows),
                'ok' => $passCount,
                'ng' => $failCount,
            ],
            'verification_record_ids' => $recordIds,
            'verification_document_nos' => $docNos,
            'dilaporkan_by' => Auth::user()?->name ?? 'Staff QA',
            'dilaporkan_at' => now()->format('d/m/Y H:i'),
            'diperiksa_by' => null,
            'diperiksa_at' => null,
            'disetujui_by' => null,
            'disetujui_at' => null,
        ]);

        return back()->with(
            'success',
            sprintf(
                'Check Sheet Verifikasi Internal Thermocontroler %s (%s) tersimpan: %d item (%d OK, %d NG).',
                $sheet['document_no'],
                $lokasiSheet,
                count($normalizedRows),
                $passCount,
                $failCount
            )
        )->with('thermo_sheet_id', $sheet['id']);
    }

    /**
     * Cetak / preview Check Sheet Verifikasi Internal Thermocontroler (FES-PQA-0-043) — A4 Landscape.
     */
    public function printThermoVerification(string $sheetId, \App\Services\ThermoVerificationSheetService $sheetService): View
    {
        $sheet = $sheetService->find($sheetId);
        abort_if(! $sheet, 404, 'Check Sheet Verifikasi Thermocontroler tidak ditemukan.');

        $user = Auth::user();

        return view('qa-schedule.print-thermo-verification', [
            'sheet' => $sheet,
            'canApproveQa' => (bool) ($user && ($user->role?->canApprove() || $user->isSuperAdmin())),
        ]);
    }

    /**
     * Persetujuan (Diperiksa Supervisor QA / Disetujui Ka. Div. QA) untuk Check Sheet FES-PQA-0-043.
     */
    public function approveThermoSheet(Request $request, string $sheetId, \App\Services\ThermoVerificationSheetService $sheetService): RedirectResponse
    {
        $this->ensureCanApprove();

        $sheet = $sheetService->find($sheetId);
        abort_if(! $sheet, 404, 'Check Sheet Verifikasi Thermocontroler tidak ditemukan.');

        $stage = $request->input('stage') === 'diperiksa' ? 'diperiksa' : 'disetujui';
        $actorName = Auth::user()?->name ?? 'QA Approver';

        if ($stage === 'diperiksa') {
            $sheet['diperiksa_by'] = $actorName;
            $sheet['diperiksa_at'] = now()->format('d/m/Y H:i');
        } else {
            if (empty($sheet['diperiksa_by'])) {
                $sheet['diperiksa_by'] = $actorName;
                $sheet['diperiksa_at'] = now()->format('d/m/Y H:i');
            }
            $sheet['disetujui_by'] = $actorName;
            $sheet['disetujui_at'] = now()->format('d/m/Y H:i');

            // Kunci semua VerificationRecord yang terhubung
            $recIds = array_map('intval', (array) ($sheet['verification_record_ids'] ?? []));
            if ($recIds !== []) {
                VerificationRecord::whereIn('id', $recIds)->update([
                    'approval_status' => 'approved',
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                    'is_locked' => true,
                ]);
            }
        }

        $sheetService->save($sheet);

        return back()->with('success', 'Check Sheet '.$sheet['document_no'].' ditandai '.($stage === 'diperiksa' ? 'Diperiksa (Supervisor QA)' : 'Disetujui (Ka. Div. QA)').' oleh '.$actorName.'.');
    }

    public function approveCalibration(CalibrationRecord $record): RedirectResponse
    {
        $this->ensureCanApprove();

        $record->update([
            'approval_status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'is_locked' => true,
        ]);

        AuditLogger::log('approve', $record, "Menyetujui & mengunci kalibrasi {$record->document_no}");

        return back()->with('success', "Kalibrasi {$record->document_no} disetujui dan terkunci.");
    }

    public function unlockCalibration(CalibrationRecord $record): RedirectResponse
    {
        abort_unless((bool) Auth::user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat membuka kunci dokumen kalibrasi.');

        $record->update(['approval_status' => 'draft', 'is_locked' => false]);
        AuditLogger::log('update', $record, "Membuka kunci kalibrasi {$record->document_no} oleh Super Admin");

        return back()->with('success', "Kunci kalibrasi {$record->document_no} dibuka oleh Super Admin.");
    }

    public function approveVerification(VerificationRecord $record): RedirectResponse
    {
        $this->ensureCanApprove();

        $record->update([
            'approval_status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'is_locked' => true,
        ]);

        AuditLogger::log('approve', $record, "Menyetujui & mengunci verifikasi {$record->document_no}");

        return back()->with('success', "Verifikasi {$record->document_no} disetujui dan terkunci.");
    }

    public function unlockVerification(VerificationRecord $record): RedirectResponse
    {
        abort_unless((bool) Auth::user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat membuka kunci dokumen verifikasi.');

        $record->update(['approval_status' => 'draft', 'is_locked' => false]);
        AuditLogger::log('update', $record, "Membuka kunci verifikasi {$record->document_no} oleh Super Admin");

        return back()->with('success', "Kunci verifikasi {$record->document_no} dibuka oleh Super Admin.");
    }

    /**
     * Tandai verifikasi terdampak (need_review) sudah dievaluasi dampaknya.
     */
    public function markVerificationReviewed(VerificationRecord $record): RedirectResponse
    {
        $this->ensureCanApprove();

        $record->update(['impact_status' => 'reviewed']);

        return back()->with('success', "Evaluasi dampak untuk {$record->document_no} ditandai selesai (Reviewed).");
    }

    /**
     * Tutup dokumen ketidaksesuaian (NG) alat ukur.
     */
    public function updateNonconformity(Request $request, InstrumentNonconformity $nonconformity): RedirectResponse
    {
        $this->ensureCanApprove();

        $validated = $request->validate([
            'action' => 'required|in:adjust,repair,replace,scrap,downgrade',
            'impact_assessment' => 'required|string|max:2000',
            'status' => 'required|in:open,in_progress,closed',
        ]);

        $nonconformity->update([
            'action' => $validated['action'],
            'impact_assessment' => $validated['impact_assessment'],
            'status' => $validated['status'],
            'closed_by' => $validated['status'] === 'closed' ? Auth::id() : null,
            'closed_at' => $validated['status'] === 'closed' ? now() : null,
        ]);

        if ($validated['status'] === 'closed' && $validated['action'] === 'scrap' && $nonconformity->instrument) {
            $prev = $nonconformity->instrument->status;
            $nonconformity->instrument->update(['status' => 'scrapped', 'is_active' => false]);
            $this->service->logStatusChange($nonconformity->instrument, $prev, 'scrapped', "Ditutup dengan aksi scrap ({$nonconformity->document_no})", 'manual', $nonconformity->id, Auth::id());
        }

        return back()->with('success', "Dokumen NG {$nonconformity->document_no} diperbarui ({$validated['status']}).");
    }

    /**
     * Sinkronkan PIC seluruh alat ukur berdasarkan data karyawan aktif (`karyawan_all`).
     */
    public function syncPics(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $overwrite = $request->boolean('overwrite', false);
        $summary = $this->service->syncPicsFromActiveEmployees($overwrite);

        return back()->with(
            'success',
            sprintf(
                'Sinkronisasi PIC Karyawan Aktif selesai (%d karyawan aktif): %d alat ditetapkan baru, %d disegarkan, %d diganti karena PIC non-aktif.',
                $summary['employees_loaded'],
                $summary['synced'],
                $summary['refreshed'],
                $summary['reassigned_inactive']
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePicFields(?int $employeeId): array
    {
        if (! $employeeId) {
            return [
                'pic_employee_id' => null,
                'pic_nik' => null,
                'pic_name' => null,
                'pic_position' => null,
                'pic_synced_at' => null,
            ];
        }

        $emp = $this->service->activeEmployees()->firstWhere('id', $employeeId);
        if (! $emp) {
            return [];
        }

        $matchedUser = \App\Models\User::where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [strtolower($emp['nama'])])
            ->first();

        return [
            'pic_user_id' => $matchedUser?->id,
            'pic_employee_id' => $emp['id'],
            'pic_nik' => $emp['nik'] ?: null,
            'pic_name' => $emp['nama'],
            'pic_position' => $emp['jabatan'] ?: null,
            'pic_synced_at' => now(),
        ];
    }

    /**
     * Unduh file sertifikat kalibrasi eksternal secara aman (wajib login).
     */
    public function downloadCertificate(CalibrationRecord $record)
    {
        $path = trim((string) ($record->certificate_file_path ?? ''));
        abort_if($path === '', 404, 'File sertifikat tidak tersedia.');

        if (\Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';

            return \Illuminate\Support\Facades\Storage::disk('local')->download($path, "{$record->document_no}.{$ext}");
        }

        // Kompatibilitas file lama yang pernah tersimpan di disk public
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';

            return \Illuminate\Support\Facades\Storage::disk('public')->download($path, "{$record->document_no}.{$ext}");
        }

        abort(404, 'File sertifikat tidak ditemukan di penyimpanan.');
    }

    /**
     * Export Schedule Kalibrasi Eksternal / Verifikasi Internal (FES-PQA-0-002) + Budget Tahunan ke .xlsx.
     */
    public function exportExcel(Request $request, \App\Services\QaExcelExportService $exporter)
    {
        $year = max(2024, min(2035, (int) $request->input('year', now()->year + 1)));
        $type = $request->input('type') === 'verification' ? 'verification' : 'calibration';
        $location = $request->filled('location') ? strtoupper(trim((string) $request->input('location'))) : null;

        return $exporter->exportCalibrationWorkbook($year, $type, $location);
    }

    /**
     * Cetak form Schedule Kalibrasi Eksternal (FES-PQA-0-002) sesuai format Excel.
     */
    public function printSchedule(Request $request): View
    {
        $year = max(2024, min(2035, (int) $request->input('year', now()->year + 1)));
        $type = $request->input('type') === 'verification' ? 'verification' : 'calibration';
        $location = $request->filled('location') ? strtoupper(trim((string) $request->input('location'))) : null;

        $matrix = $this->service->buildAnnualMatrix($year, $type, $location);

        return view('qa-schedule.print-calibration', [
            'matrix' => $matrix,
            'year' => $year,
            'type' => $type,
            'location' => $location,
        ]);
    }
}
