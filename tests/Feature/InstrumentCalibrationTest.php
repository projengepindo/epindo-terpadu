<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CalibrationRecord;
use App\Models\CalibrationVendor;
use App\Models\InstrumentCategory;
use App\Models\InstrumentNonconformity;
use App\Models\InstrumentSchedule;
use App\Models\MeasuringInstrument;
use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaTestSchedule;
use App\Models\SolutionAnalysisSchedule;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\QaScheduleService;
use Carbon\Carbon;
use Database\Seeders\InstrumentCalibrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstrumentCalibrationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $divHead;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);
        $this->divHead = User::factory()->create(['role' => Role::DivisionHead, 'is_active' => true]);
        $this->staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
    }

    public function test_seeder_imports_32_excel_instruments_and_qa_hub_calibration_tabs_render(): void
    {
        $this->seed(InstrumentCalibrationSeeder::class);

        // 32 alat kalibrasi eksternal + 78 alat verifikasi internal = 110 alat ukur
        $this->assertSame(110, MeasuringInstrument::count());
        $this->assertSame(32, MeasuringInstrument::where('control_method', 'calibration')->count());
        $this->assertSame(78, MeasuringInstrument::where('control_method', 'verification')->count());
        $this->assertSame(32, CalibrationRecord::count());

        foreach (['external', 'verification', 'master', 'budget', 'ng'] as $sub) {
            $this->actingAs($this->divHead)
                ->get(route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => $sub, 'year' => 2027, 'month' => 1]))
                ->assertOk()
                ->assertSee('FES-PQA-0-002');
        }

        // Pastikan kolom Periode Kalibrasi & Periode Verifikasi tampil pada tabel UI & cetak
        $this->actingAs($this->divHead)
            ->get(route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => 'external', 'year' => 2027, 'month' => 1]))
            ->assertOk()
            ->assertSee('Periode Kalibrasi')
            ->assertSee('12 Bln');

        $this->actingAs($this->divHead)
            ->get(route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => 'verification', 'year' => 2027, 'month' => 1]))
            ->assertOk()
            ->assertSee('Periode Verifikasi')
            ->assertSee('Thermo Controller')
            ->assertSee('Ampere meter');

        $this->actingAs($this->divHead)
            ->get(route('qa-calibration.print-schedule', ['year' => 2027, 'type' => 'calibration']))
            ->assertOk()
            ->assertSee('SCHEDULE KALIBRASI')
            ->assertSee('Periode Kalibrasi')
            ->assertSee('Digital Weighing M/C')
            ->assertSee('FES-PQA-0-002');

        $this->actingAs($this->divHead)
            ->get(route('qa-calibration.print-schedule', ['year' => 2027, 'type' => 'verification']))
            ->assertOk()
            ->assertSee('SCHEDULE VERIFIKASI ALAT UKUR')
            ->assertSee('Periode Verifikasi')
            ->assertSee('Thermo Controller');
    }

    public function test_division_head_can_add_and_remove_instruments_while_staff_is_forbidden(): void
    {
        $payload = [
            'name' => 'Vernier Caliper 150mm',
            'brand' => 'Mitutoyo',
            'serial_number' => 'VC-2026-01',
            'location' => 'PZ6',
            'control_method' => 'verification',
            'verification_interval_months' => 6,
            'estimated_cost' => 350000,
        ];

        $this->actingAs($this->staff)
            ->post(route('qa-calibration.instruments.store'), $payload)
            ->assertForbidden();

        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.instruments.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $inst = MeasuringInstrument::where('serial_number', 'VC-2026-01')->firstOrFail();
        $this->assertSame('verification', $inst->control_method);

        $this->actingAs($this->divHead)
            ->delete(route('qa-calibration.instruments.destroy', $inst))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSoftDeleted('measuring_instruments', ['id' => $inst->id]);
    }

    public function test_verification_requires_valid_reference_instrument_and_reference_fail_cascades_need_review(): void
    {
        $vendor = CalibrationVendor::create([
            'name' => 'Lab KAN Uji',
            'accreditation_body' => 'KAN',
            'accreditation_no' => 'LK-999-IDN',
            'accreditation_valid_until' => '2029-12-31',
            'is_active' => true,
        ]);

        $refInst = MeasuringInstrument::create([
            'code' => 'EPD-REF-001',
            'name' => 'Master Micrometer',
            'control_method' => 'calibration',
            'is_reference_standard' => true,
            'calibration_interval_months' => 12,
            'status' => 'active',
            'is_active' => true,
        ]);

        $internalInst = MeasuringInstrument::create([
            'code' => 'EPD-INT-001',
            'name' => 'Caliper Line PZ6',
            'control_method' => 'verification',
            'verification_interval_months' => 6,
            'tolerance' => 0.05,
            'status' => 'active',
            'is_active' => true,
        ]);

        // 1. Belum ada kalibrasi eksternal pada alat acuan -> verifikasi internal HARUS ditolak
        $this->actingAs($this->staff)
            ->post(route('qa-calibration.records.verification.store'), [
                'measuring_instrument_id' => $internalInst->id,
                'reference_instrument_id' => $refInst->id,
                'verification_date' => '2026-06-10',
                'points' => [
                    ['standard_value' => 10.0, 'reading_1' => 10.01, 'reading_2' => 10.02, 'reading_3' => 10.01, 'tolerance' => 0.05],
                ],
            ])
            ->assertSessionHasErrors('reference_instrument_id');

        // 2. Kalibrasi eksternal alat acuan PASS (berlaku 2026-01-15 s.d. 2027-01-15) dengan biaya & PO
        $this->actingAs($this->staff)
            ->post(route('qa-calibration.records.calibration.store'), [
                'measuring_instrument_id' => $refInst->id,
                'calibration_vendor_id' => $vendor->id,
                'calibration_date' => '2026-01-15',
                'next_due_date' => '2027-01-15',
                'certificate_no' => 'CERT-2026-REF',
                'result' => 'pass',
                'cost' => 850000,
                'po_number' => 'PO-QA-2026-001',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 3. Verifikasi internal pada 2026-06-10 sekarang LULUS dan menyimpan snapshot sertifikat acuan
        $this->actingAs($this->staff)
            ->post(route('qa-calibration.records.verification.store'), [
                'measuring_instrument_id' => $internalInst->id,
                'reference_instrument_id' => $refInst->id,
                'verification_date' => '2026-06-10',
                'points' => [
                    ['standard_value' => 10.0, 'reading_1' => 10.01, 'reading_2' => 10.02, 'reading_3' => 10.00, 'tolerance' => 0.05],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $verRecord = VerificationRecord::firstOrFail();
        $this->assertSame('pass', $verRecord->result);
        $this->assertSame('none', $verRecord->impact_status);
        $this->assertNotNull($verRecord->reference_calibration_record_id);

        // 4. Alat acuan kemudian dinyatakan FAIL pada 2026-12-10 -> karantina + NCR + efek berantai need_review!
        $this->actingAs($this->staff)
            ->post(route('qa-calibration.records.calibration.store'), [
                'measuring_instrument_id' => $refInst->id,
                'calibration_vendor_id' => $vendor->id,
                'calibration_date' => '2026-12-10',
                'result' => 'fail',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('quarantine', $refInst->fresh()->status);
        $this->assertSame('need_review', $verRecord->fresh()->impact_status);
        $this->assertSame(1, InstrumentNonconformity::where('measuring_instrument_id', $refInst->id)->count());

        // 5. Approve & lock verifikasi oleh DivisionHead, hanya SuperAdmin yang boleh unlock
        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.records.verification.approve', $verRecord))
            ->assertRedirect();
        $this->assertTrue($verRecord->fresh()->isApprovedLocked());

        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.records.verification.unlock', $verRecord))
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->post(route('qa-calibration.records.verification.unlock', $verRecord))
            ->assertRedirect();
        $this->assertFalse($verRecord->fresh()->isApprovedLocked());
    }

    public function test_schedule_generation_and_reschedule_exclude_weekends_and_national_holidays(): void
    {
        $inst = MeasuringInstrument::create([
            'code' => 'EPD-MI-TEST',
            'name' => 'pH Meter Lab',
            'control_method' => 'calibration',
            'calibration_interval_months' => 12,
            'next_calibration_due' => '2026-12-25', // Jumat Natal (Libur Nasional)
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.schedules.generate-year'), ['year' => 2026])
            ->assertRedirect();

        $sch = InstrumentSchedule::where('measuring_instrument_id', $inst->id)->firstOrFail();
        // 2026-12-25 Natal, 26 Sabtu, 27 Minggu -> digeser ke Senin 2026-12-28
        $this->assertSame('2026-12-28', $sch->planned_date->format('Y-m-d'));

        // Reschedule ke Minggu ditolak
        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.schedules.reschedule', $sch), ['to_date' => '2026-12-27'])
            ->assertSessionHasErrors('to_date');

        // Reschedule ke Selasa 2026-12-29 diterima
        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.schedules.reschedule', $sch), ['to_date' => '2026-12-29', 'reason' => 'Vendor siap Selasa'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('2026-12-29', $sch->fresh()->planned_date->format('Y-m-d'));
    }

    public function test_qa_master_tools_can_add_and_reduce_analisa_sst_and_thickness_items(): void
    {
        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $thk = QaProgram::create(['code' => 'thickness', 'name' => 'Thickness', 'frequency' => 'harian', 'is_active' => true]);

        // 1. Tambah & kurangi item Analisa Larutan
        $this->actingAs($this->divHead)
            ->post(route('qa-master.analisa.store'), [
                'line_code' => 'PZ6',
                'process_name' => 'Sealer Baru',
                'check_point' => 'Konsentrasi Sealer',
                'days' => ['Mon' => 'O', 'Wed' => 'OO', 'Fri' => 'O'],
                'min_value' => 10,
                'max_value' => 20,
                'unit' => 'ml/L',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $analisa = SolutionAnalysisSchedule::where('check_point', 'Konsentrasi Sealer')->firstOrFail();
        $this->assertSame(['Mon' => 'O', 'Wed' => 'OO', 'Fri' => 'O'], $analisa->schedule_days);

        $this->actingAs($this->divHead)
            ->delete(route('qa-master.analisa.destroy', $analisa))
            ->assertRedirect();
        $this->assertDatabaseMissing('solution_analysis_schedules', ['id' => $analisa->id]);

        // 2. Tambah & nonaktifkan item SST (grup warna)
        $this->actingAs($this->divHead)
            ->post(route('qa-master.sst-groups.store'), [
                'line_code' => 'PZ6',
                'group_name' => 'Trivalent Hijau',
            ])
            ->assertRedirect();

        $cg = QaColorGroup::where('line_code', 'PZ6')->where('group_name', 'Trivalent Hijau')->firstOrFail();
        $this->assertTrue($cg->is_active);

        $this->actingAs($this->divHead)
            ->patch(route('qa-master.sst-groups.toggle', $cg))
            ->assertRedirect();
        $this->assertFalse($cg->fresh()->is_active);

        // 3. Kurangi line PEN dari jadwal Thickness -> generateThicknessDaily tidak lagi membuat PEN
        $this->actingAs($this->divHead)
            ->post(route('qa-master.program-lines.toggle'), [
                'program_code' => 'thickness',
                'line_code' => 'PEN',
                'is_active' => 0,
            ])
            ->assertRedirect();

        $count = app(QaScheduleService::class)->generateThicknessDaily(Carbon::parse('2026-12-14')); // Senin
        $this->assertSame(5, $count);
        $this->assertFalse(QaTestSchedule::where('qa_program_id', $thk->id)->where('line_code', 'PEN')->exists());
    }

    public function test_seeder_is_permanent_and_respects_crud_edits_and_deletes_and_syncs_active_employee_pics(): void
    {
        // Mock tabel karyawan_all di koneksi epindo_master in-memory SQLite
        config(['database.connections.epindo_master' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        \Illuminate\Support\Facades\DB::purge('epindo_master');
        $erp = \Illuminate\Support\Facades\DB::connection('epindo_master');
        $erp->getSchemaBuilder()->create('karyawan_all', function ($t) {
            $t->increments('id');
            $t->string('nik')->nullable();
            $t->string('nama');
            $t->string('lane')->nullable();
            $t->string('sub_departemen')->nullable();
            $t->string('jabatan')->nullable();
            $t->string('status')->nullable();
        });

        $erp->table('karyawan_all')->insert([
            ['id' => 10, 'nik' => '1001', 'nama' => 'ALAMSYAH LUBIS', 'lane' => 'PBR', 'sub_departemen' => null, 'jabatan' => 'SUPERVISOR', 'status' => 'TETAP'],
            ['id' => 11, 'nik' => '1002', 'nama' => 'BUDI QA', 'lane' => 'QA', 'sub_departemen' => 'LAB', 'jabatan' => 'LEADER', 'status' => 'TETAP'],
            ['id' => 12, 'nik' => '1003', 'nama' => 'EX KARYAWAN', 'lane' => 'PBR', 'sub_departemen' => null, 'jabatan' => 'SUPERVISOR', 'status' => 'RESIGN'],
        ]);

        // 1. Jalankan seeder awal permanen (110 alat) -> PIC otomatis tersinkron ke karyawan aktif
        $this->seed(InstrumentCalibrationSeeder::class);
        $this->assertSame(110, MeasuringInstrument::count());

        $pbrInst = MeasuringInstrument::where('code', 'EPD-MI-004')->firstOrFail(); // lokasi PBR
        $this->assertSame('ALAMSYAH LUBIS', $pbrInst->pic_name);
        $this->assertSame(10, $pbrInst->pic_employee_id);

        $labInst = MeasuringInstrument::where('code', 'EPD-MI-001')->firstOrFail(); // lokasi PLB
        $this->assertSame('BUDI QA', $labInst->pic_name);

        // 2. Edit satu alat & hapus satu alat lewat CRUD, lalu jalankan seeder ulang -> tidak tertimpa & tidak muncul lagi
        $pbrInst->update(['name' => 'Timbangan PBR Edited CRUD']);
        $deletedInst = MeasuringInstrument::where('code', 'EPD-MI-002')->firstOrFail();
        $this->actingAs($this->divHead)->delete(route('qa-calibration.instruments.destroy', $deletedInst))->assertRedirect();

        $this->seed(InstrumentCalibrationSeeder::class);
        $this->assertSame('Timbangan PBR Edited CRUD', $pbrInst->fresh()->name);
        $this->assertSoftDeleted('measuring_instruments', ['id' => $deletedInst->id]);
        $this->assertSame(109, MeasuringInstrument::count());

        // 3. Jika PIC lama berstatus RESIGN, sync PIC otomatis mengganti ke karyawan aktif
        $pbrInst->update(['pic_employee_id' => 12, 'pic_name' => 'EX KARYAWAN']);
        $this->actingAs($this->divHead)
            ->post(route('qa-calibration.sync-pics'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(10, $pbrInst->fresh()->pic_employee_id);
        $this->assertSame('ALAMSYAH LUBIS', $pbrInst->fresh()->pic_name);
    }

    public function test_certificate_download_requires_auth_and_check_due_command_marks_overdue(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $inst = MeasuringInstrument::create([
            'code' => 'EPD-CERT-001',
            'name' => 'Micrometer Cert Test',
            'control_method' => 'calibration',
            'calibration_interval_months' => 12,
            'next_calibration_due' => today()->subDays(3)->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        // Upload sertifikat ke disk private (local)
        $file = \Illuminate\Http\UploadedFile::fake()->create('sertifikat-kan.pdf', 50, 'application/pdf');
        $this->actingAs($this->staff)
            ->post(route('qa-calibration.records.calibration.store'), [
                'measuring_instrument_id' => $inst->id,
                'calibration_date' => today()->toDateString(),
                'result' => 'pass',
                'certificate_no' => 'CERT-PRIV-001',
                'certificate_file' => $file,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $record = CalibrationRecord::where('certificate_no', 'CERT-PRIV-001')->firstOrFail();
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($record->certificate_file_path);

        // Guest ditolak (redirect ke login), user terautentikasi bisa unduh (200 OK)
        \Illuminate\Support\Facades\Auth::logout();
        $this->get(route('qa-calibration.records.calibration.certificate', $record))
            ->assertRedirect(route('login'));

        $this->actingAs($this->staff)
            ->get(route('qa-calibration.records.calibration.certificate', $record))
            ->assertOk();

        // Command qa-calibration:check-due menandai jadwal lewat due_date sebagai overdue
        $pastSchedule = InstrumentSchedule::create([
            'document_no' => 'SCH-CAL-OVERDUE-001',
            'measuring_instrument_id' => $inst->id,
            'type' => 'calibration',
            'planned_date' => today()->subDays(5)->toDateString(),
            'due_date' => today()->subDays(2)->toDateString(),
            'status' => 'scheduled',
        ]);

        $this->artisan('qa-calibration:check-due')->assertExitCode(0);
        $this->assertSame('overdue', $pastSchedule->fresh()->status);
    }

    public function test_excel_exports_return_valid_xlsx_workbooks_for_calibration_and_qa_recap(): void
    {
        $this->seed(InstrumentCalibrationSeeder::class);

        $calResp = $this->actingAs($this->divHead)
            ->get(route('qa-calibration.export-excel', ['year' => 2027, 'type' => 'calibration']))
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $calResp->headers->get('content-type')
        );
        // ZIP signature "PK" untuk file .xlsx valid
        $this->assertStringStartsWith('PK', $calResp->streamedContent());

        $verResp = $this->actingAs($this->divHead)
            ->get(route('qa-calibration.export-excel', ['year' => 2027, 'type' => 'verification']))
            ->assertOk();
        $this->assertStringStartsWith('PK', $verResp->streamedContent());

        $sstResp = $this->actingAs($this->divHead)
            ->get(route('qa-schedule.export-excel', ['tab' => 'sst', 'year' => 2026, 'month' => 12]))
            ->assertOk();
        $this->assertStringStartsWith('PK', $sstResp->streamedContent());
    }

    public function test_sidebar_has_calibration_link_and_topbar_bell_shows_due_calibration_alerts(): void
    {
        $cat = InstrumentCategory::create([
            'code' => 'BELL',
            'name' => 'Bell Alert',
            'default_calibration_months' => 12,
            'default_verification_months' => 3,
        ]);

        MeasuringInstrument::create([
            'instrument_category_id' => $cat->id,
            'code' => 'INS-OVERDUE-BELL',
            'name' => 'pH Meter Overdue Bell',
            'control_method' => 'calibration',
            'next_calibration_due' => today()->subDays(3)->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        MeasuringInstrument::create([
            'instrument_category_id' => $cat->id,
            'code' => 'INS-DUE7-BELL',
            'name' => 'Thermometer Due 5D',
            'control_method' => 'calibration',
            'next_calibration_due' => today()->addDays(5)->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($this->staff)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('tab=kalibrasi')
            ->assertSee('Kalibrasi &amp; Verifikasi Alat Ukur', false)
            ->assertSee('INS-OVERDUE-BELL')
            ->assertSee('INS-DUE7-BELL')
            ->assertSee('Overdue: 1')
            ->assertSee('≤7 Hari: 1');
    }
}
