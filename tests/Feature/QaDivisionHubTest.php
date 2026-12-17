<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\MeetingAudit;
use App\Models\MeetingNotification;
use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaTestSchedule;
use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Models\User;
use App\Services\MeetingNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QaDivisionHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_qa_hub_renders_all_tabs_and_separates_documents_by_month(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $thk = QaProgram::create(['code' => 'thickness', 'name' => 'Thickness', 'frequency' => 'harian', 'is_active' => true]);
        $cass = QaProgram::create(['code' => 'cass', 'name' => 'CASS', 'frequency' => 'bulanan', 'is_active' => true]);

        QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Januari',
            'test_date' => '2026-01-15',
            'status' => 'scheduled',
        ]);
        QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Februari',
            'test_date' => '2026-02-10',
            'status' => 'in_progress',
        ]);
        QaTestSchedule::create([
            'qa_program_id' => $thk->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Thickness',
            'test_date' => '2026-01-15',
            'status' => 'done',
        ]);
        QaTestSchedule::create([
            'qa_program_id' => $cass->id,
            'line_code' => 'PN1',
            'part_name' => 'Part CASS',
            'test_date' => '2026-01-28',
            'status' => 'scheduled',
        ]);

        // Bulan Januari hanya menampilkan Part Januari, tidak menampilkan Part Februari
        $this->actingAs($user)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'sub' => 'schedule', 'year' => 2026, 'month' => 1]))
            ->assertOk()
            ->assertSee('Part Januari')
            ->assertDontSee('Part Februari');

        // Sub-tab In Progress SST bulan Februari menampilkan Part Februari
        $this->actingAs($user)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'sub' => 'in_progress', 'year' => 2026, 'month' => 2]))
            ->assertOk()
            ->assertSee('Part Februari');

        // Semua tab utama lainnya merender 200 OK
        foreach (['thickness', 'cass', 'analisa', 'audit', 'meeting'] as $tab) {
            $this->actingAs($user)
                ->get(route('qa-schedule.index', ['tab' => $tab, 'year' => 2026, 'month' => 1]))
                ->assertOk();
        }
    }

    public function test_qa_schedule_in_progress_and_approval_lock_enforces_super_admin_only_edit(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $head = User::factory()->create(['role' => Role::DepartmentHead, 'is_active' => true]);
        $superAdmin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $schedule = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Bracket A',
            'test_date' => '2026-12-17',
            'status' => 'scheduled',
        ]);

        // Staff mulai pengujian -> in_progress
        $this->actingAs($staff)->post(route('qa-schedule.start', $schedule))->assertRedirect();
        $this->assertSame('in_progress', $schedule->fresh()->status);

        // Staff selesaikan
        $this->actingAs($staff)->post(route('qa-schedule.execute', $schedule))->assertRedirect();
        $this->assertSame('done', $schedule->fresh()->status);
        $this->assertNotNull($schedule->fresh()->document_no);

        // Staff tidak boleh approve
        $this->actingAs($staff)->post(route('qa-schedule.approve', $schedule))->assertForbidden();

        // DepartmentHead approve & kunci dokumen
        $this->actingAs($head)->post(route('qa-schedule.approve', $schedule))->assertRedirect();
        $this->assertTrue($schedule->fresh()->isApprovedLocked());

        // Setelah terkunci, Staff & DepartmentHead dilarang mengedit atau membuka kunci
        $this->actingAs($staff)->post(route('qa-schedule.execute', $schedule))->assertForbidden();
        $this->actingAs($head)->post(route('qa-schedule.skip', $schedule))->assertForbidden();
        $this->actingAs($head)->post(route('qa-schedule.unlock', $schedule))->assertForbidden();

        // SuperAdmin tetap bisa membuka kunci
        $this->actingAs($superAdmin)->post(route('qa-schedule.unlock', $schedule))->assertRedirect();
        $this->assertFalse($schedule->fresh()->isApprovedLocked());
    }

    public function test_solution_analysis_and_meeting_audit_approval_locks_non_superadmin(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $head = User::factory()->create(['role' => Role::DepartmentHead, 'is_active' => true]);
        $superAdmin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        // 1) Analisa Chemical
        $solSched = SolutionAnalysisSchedule::create([
            'line_code' => 'PZ6',
            'process_group' => 'V. ALKALINE ZINC RACK 6',
            'process_name' => 'Degreasing',
            'check_point' => 'Konsentrasi Alkali',
            'frequency_code' => 'O',
            'frequency_label' => 'Harian',
            'schedule_days' => ['Mon' => 'O', 'Tue' => 'O', 'Wed' => 'O', 'Thu' => 'O', 'Fri' => 'O'],
            'min_value' => 40,
            'max_value' => 60,
            'unit' => 'g/L',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $item = SolutionAnalysisItem::create([
            'solution_analysis_schedule_id' => $solSched->id,
            'test_date' => '2026-12-17',
            'status' => 'done',
            'actual_value' => 50,
            'verdict' => 'pass',
        ]);

        $this->actingAs($head)->post(route('solution-analysis.items.approve', $item))->assertRedirect();
        $this->assertTrue($item->fresh()->isApprovedLocked());

        $this->actingAs($staff)->post(route('solution-analysis.items.result', $item), ['actual_value' => 55])->assertForbidden();
        $this->actingAs($superAdmin)->post(route('solution-analysis.items.unlock', $item))->assertRedirect();
        $this->assertFalse($item->fresh()->isApprovedLocked());

        // 2) Audit & Meeting
        $audit = MeetingAudit::create([
            'code' => 'AUD9001-2026-001',
            'type' => 'iso_9001',
            'title' => 'Audit Internal ISO 9001 Des 2026',
            'meeting_date' => '2026-12-17',
            'status' => 'in_progress',
            'created_by' => $head->id,
        ]);

        $this->actingAs($head)->post(route('meetings.approve', $audit))->assertRedirect();
        $this->assertTrue($audit->fresh()->isApprovedLocked());

        $this->actingAs($staff)->post(route('meetings.action-items.store', $audit), [
            'topic_or_clause' => 'Klausul 8.5',
            'category' => 'Temuan',
            'action_plan' => 'Perbaikan dokumen',
            'due_date' => '2026-12-25',
        ])->assertForbidden();

        $this->actingAs($superAdmin)->post(route('meetings.unlock', $audit))->assertRedirect();
        $this->assertFalse($audit->fresh()->isApprovedLocked());
    }

    public function test_division_head_can_generate_edit_and_reschedule_qa_while_staff_cannot_and_no_japanese_text(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $deptHead = User::factory()->create(['role' => Role::DepartmentHead, 'is_active' => true]);
        $divHead = User::factory()->create(['role' => Role::DivisionHead, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $schedule = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Uji 1',
            'test_date' => '2026-12-17', // Kamis
            'status' => 'scheduled',
        ]);

        // Staff & DeptHead dilarang generate bulanan, edit, dan reschedule
        $this->actingAs($staff)->post(route('qa-schedule.generate-month'), ['year' => 2026, 'month' => 12])->assertForbidden();
        $this->actingAs($deptHead)->post(route('qa-schedule.generate-month'), ['year' => 2026, 'month' => 12])->assertForbidden();
        $this->actingAs($staff)->post(route('qa-schedule.reschedule', $schedule), ['to_date' => '2026-12-18'])->assertForbidden();

        // Kepala Divisi boleh generate bulanan
        $this->actingAs($divHead)
            ->post(route('qa-schedule.generate-month'), ['year' => 2026, 'month' => 12])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Pindah ke hari Sabtu (2026-12-19) atau Minggu (2026-12-20) ditolak
        $this->actingAs($divHead)
            ->post(route('qa-schedule.reschedule', $schedule), ['to_date' => '2026-12-19'])
            ->assertSessionHasErrors('to_date');
        $this->actingAs($divHead)
            ->post(route('qa-schedule.reschedule', $schedule), ['to_date' => '2026-12-20'])
            ->assertSessionHasErrors('to_date');

        // Pindah ke hari kerja (Jumat 2026-12-18) berhasil
        $this->actingAs($divHead)
            ->post(route('qa-schedule.reschedule', $schedule), [
                'to_date' => '2026-12-18',
                'reason' => 'Penyesuaian sample',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('2026-12-18', $schedule->fresh()->test_date->format('Y-m-d'));

        // Edit detail jadwal berhasil
        $this->actingAs($divHead)
            ->patch(route('qa-schedule.schedule.update', $schedule), [
                'test_date' => '2026-12-18',
                'line_code' => 'PZIR',
                'part_name' => 'Part Uji Revisi',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('PZIR', $schedule->fresh()->line_code);

        // Pastikan tidak ada tulisan Jepang pada form
        $html = $this->actingAs($divHead)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->getContent();
        $this->assertDoesNotMatchRegularExpression('/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', $html);
    }

    public function test_qa_staff_creates_audit_meeting_schedule_manually_and_mr_checks_and_approves(): void
    {
        $div = Division::create(['code' => 'QA', 'name' => 'Divisi QA', 'is_active' => true, 'sort_order' => 1]);
        $dept = Department::create(['division_id' => $div->id, 'code' => 'QA', 'name' => 'Quality Assurance', 'is_active' => true, 'sort_order' => 1]);

        $qaStaff = User::factory()->create(['role' => Role::Staff, 'department_id' => $dept->id, 'is_active' => true]);
        $mrUser = User::factory()->create([
            'role' => Role::Staff,
            'department_id' => $dept->id,
            'job_title' => 'Management Representative (MR)',
            'is_active' => true,
        ]);

        // Staf QA membuat schedule audit secara manual lengkap dengan pemimpin & peserta
        $this->actingAs($qaStaff)
            ->post(route('meetings.qa-schedule.store'), [
                'type' => 'iso_9001',
                'title' => 'Audit Internal ISO 9001 Semester 2',
                'meeting_date' => '2026-12-22',
                'start_time' => '10:00',
                'location' => 'Ruang QA',
                'auditor_or_leader' => 'Budi Santoso',
                'attendees' => [
                    "{$dept->id}|Andi Wijaya|Staff QA|{$qaStaff->id}",
                    "{$dept->id}|Siti Rahma|Leader QC|",
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $audit = MeetingAudit::where('title', 'Audit Internal ISO 9001 Semester 2')->firstOrFail();
        $this->assertSame('scheduled', $audit->status);
        $this->assertSame('draft', $audit->approval_status);
        $this->assertFalse($audit->isApprovedLocked());
        $this->assertCount(2, $audit->attendees ?? []);

        // Notifikasi 1 jam sebelum audit (09:15 untuk jadwal 10:00) menampilkan nama-nama peserta
        $notifSvc = app(MeetingNotificationService::class);
        $refNow = Carbon::parse('2026-12-22 09:15:00');
        $notifSvc->syncUpcomingOneHourNotifications($refNow);

        $upcomingNotif = MeetingNotification::where('meeting_audit_id', $audit->id)
            ->where('notif_type', 'upcoming_1h')
            ->first();
        $this->assertNotNull($upcomingNotif);
        $this->assertStringContainsString('Andi Wijaya', $upcomingNotif->message);
        $this->assertStringContainsString('Siti Rahma', $upcomingNotif->message);

        // Staf QA biasa tidak boleh memeriksa atau menyetujui sebagai MR
        $this->actingAs($qaStaff)->post(route('meetings.mr-check', $audit))->assertForbidden();
        $this->actingAs($qaStaff)->post(route('meetings.approve', $audit))->assertForbidden();

        // MR memeriksa dokumen -> approval_status = checked_mr
        $this->actingAs($mrUser)
            ->post(route('meetings.mr-check', $audit))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('checked_mr', $audit->fresh()->approval_status);
        $this->assertSame($mrUser->id, $audit->fresh()->checked_by);

        // MR menyetujui dokumen -> approval_status = approved & terkunci
        $this->actingAs($mrUser)
            ->post(route('meetings.approve', $audit))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertTrue($audit->fresh()->isApprovedLocked());
        $this->assertSame($mrUser->id, $audit->fresh()->approved_by);
    }

    public function test_sst_report_form_saves_data_and_updates_master_schedule_circle_colors(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);

        $schedOk = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Bracket OK',
            'test_date' => '2026-12-10',
            'status' => 'scheduled',
        ]);
        $schedNg = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Bracket NG',
            'test_date' => '2026-12-11',
            'status' => 'scheduled',
        ]);

        // Simpan SST Report OK
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $schedOk), [
                'is_sst_report_form' => '1',
                'test_no' => '001/PQA/XII/2026',
                'customer_name' => 'PT Customer A',
                'part_name' => 'Bracket OK',
                'part_no' => 'BRK-001',
                'plating_spec' => 'Zn-Ni 8 um',
                'thickness_values' => ['9.2', '10.1', '9.8'],
                'thickness_judgement' => 'OK',
                'sample_judgements' => [1 => 'OK', 2 => 'OK', 3 => 'OK'],
                'final_judgement' => 'OK',
                'notes' => 'Part After SST 72 Hrs No White Rust',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('pass', $schedOk->fresh()->result?->verdict);
        $this->assertSame('Zn-Ni 8 um', $schedOk->fresh()->result?->report_data['plating_spec'] ?? null);

        // Simpan SST Report NG
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $schedNg), [
                'is_sst_report_form' => '1',
                'part_name' => 'Bracket NG',
                'final_judgement' => 'NG',
                'notes' => 'White rust terdeteksi pada 48 jam',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('fail', $schedNg->fresh()->result?->verdict);

        // Simpan SST Report tanpa Final Judgement -> masuk status IN PROGRESS
        $schedProg = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Bracket Progress',
            'test_date' => '2026-12-14',
            'status' => 'scheduled',
        ]);
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $schedProg), [
                'is_sst_report_form' => '1',
                'part_name' => 'Bracket Progress',
                'plating_spec' => 'Zn-Ni 8 um',
                'final_judgement' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('in_progress', $schedProg->fresh()->status);
        $this->assertNull($schedProg->fresh()->result?->verdict);

        // Master Schedule menampilkan tanda bulat hijau terang (OK) dan merah (NG)
        $this->actingAs($staff)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'sub' => 'schedule', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('bg-green-500', false)
            ->assertSee('bg-rose-600', false)
            ->assertSee('Belum Judgement');

        // Print SST untuk status In Progress menampilkan IN PROGRESS (bukan PASSED)
        $this->actingAs($staff)
            ->get(route('qa-schedule.print-sst', $schedProg))
            ->assertOk()
            ->assertSee('IN PROGRESS')
            ->assertDontSee('PASSED (OK)');
    }

    public function test_cass_and_thickness_excel_forms_save_in_progress_without_judgement_and_finalize_on_ok_ng(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $cass = QaProgram::create(['code' => 'cass', 'name' => 'CASS', 'frequency' => 'bulanan', 'is_active' => true]);
        $thk = QaProgram::create(['code' => 'thickness', 'name' => 'Thickness', 'frequency' => 'harian', 'is_active' => true]);

        $cassSched = QaTestSchedule::create([
            'qa_program_id' => $cass->id,
            'line_code' => 'PN1',
            'part_name' => 'Cover Handle Chrome',
            'test_date' => '2026-12-28',
            'due_date' => '2026-12-31',
            'status' => 'scheduled',
        ]);

        // Form CASS tampil sesuai format Excel (FES-PQA-0-011) tanpa harus klik Selesai dulu
        $this->actingAs($staff)
            ->get(route('qa-schedule.show', $cassSched))
            ->assertOk()
            ->assertSee('CASS TEST REPORT')
            ->assertSee('FES-PQA-0-011');

        // Simpan CASS tanpa Final Judgement -> status IN PROGRESS, verdict = null
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $cassSched), [
                'is_cass_report_form' => '1',
                'test_no' => '001/CASS/XII/2026',
                'customer_name' => 'PT Customer Chrome',
                'part_name' => 'Cover Handle Chrome',
                'part_no' => 'CHR-01',
                'plating_spec' => 'Ni-Cr 15 um',
                'testing_cycle' => '16 Hrs',
                'thickness_values' => ['16.2', '17.0', '16.5'],
                'final_judgement' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('in_progress', $cassSched->fresh()->status);
        $this->assertNull($cassSched->fresh()->result?->verdict);

        // Simpan CASS dengan Final Judgement OK -> status done, verdict pass
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $cassSched), [
                'is_cass_report_form' => '1',
                'test_no' => '001/CASS/XII/2026',
                'part_name' => 'Cover Handle Chrome',
                'final_judgement' => 'OK',
                'notes' => '16 jam tidak ada blister/rust',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('done', $cassSched->fresh()->status);
        $this->assertSame('pass', $cassSched->fresh()->result?->verdict);

        $this->actingAs($staff)
            ->get(route('qa-schedule.print-sst', $cassSched))
            ->assertOk()
            ->assertSee('CASS TEST REPORT')
            ->assertSee('PASSED (OK)');

        // Thickness Test Report (FES-PQA-0-012)
        $thkSched = QaTestSchedule::create([
            'qa_program_id' => $thk->id,
            'line_code' => 'PZ6',
            'part_name' => 'Bracket Zinc',
            'test_date' => '2026-12-15',
            'status' => 'scheduled',
        ]);

        $this->actingAs($staff)
            ->get(route('qa-schedule.show', $thkSched))
            ->assertOk()
            ->assertSee('COATING THICKNESS TEST REPORT')
            ->assertSee('FES-PQA-0-012');

        // Simpan Thickness tanpa Final Judgement -> status IN PROGRESS
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $thkSched), [
                'is_thickness_report_form' => '1',
                'test_no' => '001/THK/XII/2026',
                'part_name' => 'Bracket Zinc',
                'min_required_mikron' => '8',
                'samples' => [
                    1 => ['location' => 'High Current', 'p1' => '11.2', 'p2' => '10.8', 'p3' => '11.0', 'judgement' => ''],
                    2 => ['location' => 'Low Current', 'p1' => '9.1', 'p2' => '9.4', 'p3' => '9.3', 'judgement' => ''],
                ],
                'final_judgement' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('in_progress', $thkSched->fresh()->status);
        $this->assertNull($thkSched->fresh()->result?->verdict);
        $this->assertSame('9.10', (string) $thkSched->fresh()->result?->measured_mikron);

        // Muncul pada sub-tab In Progress Thickness
        $this->actingAs($staff)
            ->get(route('qa-schedule.index', ['tab' => 'thickness', 'sub' => 'in_progress', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Bracket Zinc')
            ->assertSee('Belum Judgement');

        // Finalisasi Thickness NG
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $thkSched), [
                'is_thickness_report_form' => '1',
                'part_name' => 'Bracket Zinc',
                'min_required_mikron' => '8',
                'samples' => [
                    1 => ['location' => 'Low Current', 'p1' => '6.5', 'p2' => '6.8', 'p3' => '7.0', 'judgement' => 'NG'],
                ],
                'final_judgement' => 'NG',
                'notes' => 'Di bawah standar 8 mikron',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('done', $thkSched->fresh()->status);
        $this->assertSame('fail', $thkSched->fresh()->result?->verdict);

        $this->actingAs($staff)
            ->get(route('qa-schedule.print-sst', $thkSched))
            ->assertOk()
            ->assertSee('COATING THICKNESS TEST REPORT')
            ->assertSee('NG / FAIL');
    }

    public function test_qa_schedule_generation_and_reschedule_exclude_weekends_and_national_holidays(): void
    {
        $divHead = User::factory()->create(['role' => Role::DivisionHead, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $thk = QaProgram::create(['code' => 'thickness', 'name' => 'Thickness', 'frequency' => 'harian', 'is_active' => true]);
        $cass = QaProgram::create(['code' => 'cass', 'name' => 'CASS', 'frequency' => 'bulanan', 'is_active' => true]);
        QaColorGroup::create(['line_code' => 'PZ6', 'group_name' => 'Blue', 'is_active' => true, 'sort_order' => 1]);

        // Generate bulan Desember 2026 (2026-12-25 Jumat adalah Hari Raya Natal = Libur Nasional)
        $this->actingAs($divHead)
            ->post(route('qa-schedule.generate-month'), ['year' => 2026, 'month' => 12])
            ->assertRedirect()
            ->assertSessionHas('success');

        $all = QaTestSchedule::all();
        $this->assertGreaterThan(0, $all->count());

        foreach ($all as $sc) {
            // Tidak ada jadwal pada Sabtu (6) atau Minggu (7)
            $this->assertContains((int) $sc->test_date->format('N'), [1, 2, 3, 4, 5], "Jadwal #{$sc->id} jatuh di akhir pekan: {$sc->test_date->format('Y-m-d')}");
            // Tidak ada jadwal pada Libur Nasional 2026-12-25 (Hari Raya Natal)
            $this->assertNotSame('2026-12-25', $sc->test_date->format('Y-m-d'), 'Jadwal tidak boleh jatuh pada libur nasional 2026-12-25.');
        }

        // Pastikan CASS bulanan juga jatuh di hari kerja Senin–Jumat bukan libur nasional
        $cassSchedules = QaTestSchedule::where('qa_program_id', $cass->id)->get();
        $this->assertGreaterThan(0, $cassSchedules->count());
        foreach ($cassSchedules as $cs) {
            $this->assertContains((int) $cs->test_date->format('N'), [1, 2, 3, 4, 5]);
            $this->assertNotSame('2026-12-25', $cs->test_date->format('Y-m-d'));
            if ($cs->due_date) {
                $this->assertContains((int) $cs->due_date->format('N'), [1, 2, 3, 4, 5]);
                $this->assertNotSame('2026-12-25', $cs->due_date->format('Y-m-d'));
            }
        }

        // Pindah jadwal (reschedule) ke Hari Libur Nasional 2026-12-25 ditolak
        $sampleSched = QaTestSchedule::where('qa_program_id', $thk->id)->firstOrFail();
        $this->actingAs($divHead)
            ->post(route('qa-schedule.reschedule', $sampleSched), ['to_date' => '2026-12-25'])
            ->assertSessionHasErrors('to_date');
    }

    public function test_qa_staff_can_switch_part_on_schedule_and_sync_report_while_locked_blocks_non_superadmin(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $head = User::factory()->create(['role' => Role::DepartmentHead, 'is_active' => true]);
        $superAdmin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $cg = QaColorGroup::create(['line_code' => 'PZ6', 'group_name' => 'Blue', 'is_active' => true, 'sort_order' => 1]);

        $schedule = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'qa_color_group_id' => $cg->id,
            'part_id' => '9553',
            'part_name' => 'BRACKET 11057-2926A',
            'test_date' => '2026-12-17',
            'status' => 'scheduled',
        ]);

        // Halaman detail menampilkan tombol Ganti Part sesuai line & warna serta kolom popup nama part pada form SST
        $this->actingAs($staff)
            ->get(route('qa-schedule.show', $schedule))
            ->assertOk()
            ->assertSee('Ganti Part (PZ6 · Blue)')
            ->assertSee('sst-part-name-input', false)
            ->assertSee('qa-part-floating-popup', false);

        // Mulai isi form SST (In Progress) dengan selected_part_id dari popup -> part_id jadwal tersimpan sesuai ERP
        $this->actingAs($staff)
            ->post(route('qa-schedule.result.store', $schedule), [
                'is_sst_report_form' => '1',
                'selected_part_id' => '9553',
                'part_name' => 'BRACKET 11057-2926A',
                'part_no' => '11057-2926A',
                'final_judgement' => '',
            ])
            ->assertRedirect();
        $this->assertSame('9553', $schedule->fresh()->part_id);

        $this->actingAs($staff)
            ->patch(route('qa-schedule.part.update', $schedule), [
                'part_id' => '9601',
                'part_name' => 'STAY COMP REAR',
                'part_no' => '50120-K59-A700',
                'customer_name' => 'PT AHM',
                'plating_spec' => 'Ep/Fe/Zn8 / Blue',
                'mikron' => 8,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $schedule->fresh(['result']);
        $this->assertSame('9601', $fresh->part_id);
        $this->assertSame('STAY COMP REAR', $fresh->part_name);
        $this->assertSame('STAY COMP REAR', $fresh->result?->report_data['part_name'] ?? null);
        $this->assertSame('PT AHM', $fresh->result?->report_data['customer_name'] ?? null);
        $this->assertSame('50120-K59-A700', $fresh->result?->report_data['part_no'] ?? null);

        // Setelah di-approve & dikunci, Staff dilarang ganti part, SuperAdmin tetap boleh
        $this->actingAs($head)->post(route('qa-schedule.approve', $schedule))->assertRedirect();
        $this->actingAs($staff)
            ->patch(route('qa-schedule.part.update', $schedule), [
                'part_id' => '9700',
                'part_name' => 'PART BARU',
            ])
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->patch(route('qa-schedule.part.update', $schedule), [
                'part_id' => '9700',
                'part_name' => 'PART BARU',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('9700', $schedule->fresh()->part_id);
    }

    public function test_division_head_can_delete_monthly_master_schedule_while_protecting_realized_and_approved_docs(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $divHead = User::factory()->create(['role' => Role::DivisionHead, 'is_active' => true]);

        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);
        $thk = QaProgram::create(['code' => 'thickness', 'name' => 'Thickness', 'frequency' => 'harian', 'is_active' => true]);

        $sScheduled = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Scheduled',
            'test_date' => '2026-12-10',
            'status' => 'scheduled',
        ]);
        $sInProgress = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part In Progress',
            'test_date' => '2026-12-11',
            'status' => 'in_progress',
        ]);
        $sApproved = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Approved',
            'test_date' => '2026-12-14',
            'status' => 'done',
            'approval_status' => 'approved',
            'is_locked' => true,
        ]);
        $sOtherMonth = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Bulan Lain',
            'test_date' => '2026-11-10',
            'status' => 'scheduled',
        ]);
        $sThickness = QaTestSchedule::create([
            'qa_program_id' => $thk->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Thickness',
            'test_date' => '2026-12-10',
            'status' => 'scheduled',
        ]);

        // Tombol Hapus Master Schedule muncul untuk Kepala Divisi bila bulan sudah ada jadwal
        $this->actingAs($divHead)
            ->get(route('qa-schedule.index', ['tab' => 'sst', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Hapus Master Schedule');

        // Staff dilarang menghapus master schedule bulanan
        $this->actingAs($staff)
            ->delete(route('qa-schedule.destroy-month'), [
                'year' => 2026,
                'month' => 12,
                'scope' => 'sst',
            ])
            ->assertForbidden();

        // Mode aman (include_in_progress = 0) pada scope SST: hapus scheduled saja, lindungi in_progress, approved, thickness, dan bulan lain
        $this->actingAs($divHead)
            ->delete(route('qa-schedule.destroy-month'), [
                'year' => 2026,
                'month' => 12,
                'scope' => 'sst',
                'include_in_progress' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('qa_test_schedules', ['id' => $sScheduled->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sInProgress->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sApproved->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sThickness->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sOtherMonth->id]);

        // Mode Reset Semua Draft (include_in_progress = 1) pada scope ALL: hapus in_progress & thickness, tetap lindungi Approved & bulan lain
        $this->actingAs($divHead)
            ->delete(route('qa-schedule.destroy-month'), [
                'year' => 2026,
                'month' => 12,
                'scope' => 'all',
                'include_in_progress' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('qa_test_schedules', ['id' => $sInProgress->id]);
        $this->assertDatabaseMissing('qa_test_schedules', ['id' => $sThickness->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sApproved->id]);
        $this->assertDatabaseHas('qa_test_schedules', ['id' => $sOtherMonth->id]);
    }

    public function test_analisa_larutan_monthly_master_schedule_follows_solution_analysis_rules_and_shows_status_circles(): void
    {
        $divHead = User::factory()->create(['role' => Role::DivisionHead, 'is_active' => true]);

        // Aturan Analisa Larutan: Tue/Thu dengan OO (2x) untuk PZ6, dan Mon/Wed/Fri dengan O untuk PBR
        $pz6Sched = SolutionAnalysisSchedule::create([
            'line_code' => 'PZ6',
            'process_group' => 'V. ALKALINE ZINC RACK 6',
            'process_name' => 'Blue Trivalent',
            'check_point' => 'Cr3+ / Zn2+',
            'frequency_code' => 'OO',
            'frequency_label' => '2x (Tue/Thu)',
            'schedule_days' => ['Tue' => 'OO', 'Thu' => 'OO'],
            'min_value' => 10,
            'max_value' => 20,
            'unit' => 'g/L',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $pbrSched = SolutionAnalysisSchedule::create([
            'line_code' => 'PBR',
            'process_group' => 'I. ALKALINE ZINC BARREL',
            'process_name' => 'Degreasing',
            'check_point' => 'S-102',
            'frequency_code' => 'O',
            'frequency_label' => 'Harian (Mon/Wed/Fri)',
            'schedule_days' => ['Mon' => 'O', 'Wed' => 'O', 'Fri' => 'O'],
            'min_value' => 40,
            'max_value' => 60,
            'unit' => 'g/L',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        // Generate bulan Desember 2026 (2026-12-25 Jumat = Natal = Libur Nasional OFF)
        $this->actingAs($divHead)
            ->post(route('qa-schedule.generate-month'), ['year' => 2026, 'month' => 12])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Pastikan PZ6 (Tue/Thu) hanya dibuat pada hari Selasa & Kamis, dan PBR (Mon/Wed/Fri) tidak dibuat pada 2026-12-25 (Natal)
        $pz6Items = SolutionAnalysisItem::where('solution_analysis_schedule_id', $pz6Sched->id)->get();
        $this->assertGreaterThan(0, $pz6Items->count());
        foreach ($pz6Items as $it) {
            $this->assertContains($it->test_date->format('D'), ['Tue', 'Thu']);
        }

        $pbrItems = SolutionAnalysisItem::where('solution_analysis_schedule_id', $pbrSched->id)->get();
        $this->assertGreaterThan(0, $pbrItems->count());
        foreach ($pbrItems as $it) {
            $this->assertContains($it->test_date->format('D'), ['Mon', 'Wed', 'Fri']);
            $this->assertNotSame('2026-12-25', $it->test_date->format('Y-m-d'));
        }

        // Isi hasil PASS pada semua item PZ6 tgl 2026-12-01 (Selasa) dan FAIL pada PBR tgl 2026-12-02 (Rabu)
        SolutionAnalysisItem::where('solution_analysis_schedule_id', $pz6Sched->id)
            ->whereDate('test_date', '2026-12-01')
            ->update(['status' => 'done', 'actual_value' => 15, 'verdict' => 'pass']);

        SolutionAnalysisItem::where('solution_analysis_schedule_id', $pbrSched->id)
            ->whereDate('test_date', '2026-12-02')
            ->update(['status' => 'done', 'actual_value' => 99, 'verdict' => 'fail']);

        // Master Schedule Analisa Larutan bulanan tampil seperti Master Schedule SST dengan kode OO/O & warna status
        $this->actingAs($divHead)
            ->get(route('qa-schedule.index', ['tab' => 'analisa', 'sub' => 'schedule', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Rangkuman Master Schedule ANALISA LARUTAN')
            ->assertSee('Blue Trivalent — Cr3+ / Zn2+')
            ->assertSee('Degreasing — S-102')
            ->assertSee('bg-green-500', false)
            ->assertSee('bg-rose-600', false)
            ->assertSee('LIBUR');
    }

    public function test_manager_portal_quality_folder_has_button_to_quality_schedule_module(): void
    {
        $manager = User::factory()->create(['role' => Role::Management, 'is_active' => true]);

        $portal = app(\App\Services\ManagerPortalService::class)->build(2026, 12);
        $qualityModule = collect($portal['all_modules'])->firstWhere('id', 'quality');

        $this->assertNotNull($qualityModule);
        $this->assertSame(
            route('qa-schedule.index', ['month' => 12, 'year' => 2026]),
            $qualityModule['secondary_url'] ?? null
        );
        $this->assertSame('Buka Modul Quality Schedule', $qualityModule['secondary_label'] ?? null);

        $this->actingAs($manager)
            ->get(route('manager.home-spv', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('pm-secondary-link', false)
            ->assertSee('Buka Modul Quality Schedule');
    }

    public function test_qa_schedule_show_title_interpolates_id_and_blocks_viewer_edit(): void
    {
        $viewer = User::factory()->create(['role' => Role::Viewer, 'is_active' => true]);
        $staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);
        $sst = QaProgram::create(['code' => 'sst', 'name' => 'SST', 'frequency' => 'harian', 'is_active' => true]);

        $schedule = QaTestSchedule::create([
            'qa_program_id' => $sst->id,
            'line_code' => 'PZ6',
            'part_name' => 'Part Uji Title',
            'test_date' => '2026-12-16',
            'status' => 'scheduled',
        ]);

        // Viewer dilarang edit meski dokumen belum dikunci; Staff diperbolehkan
        $this->assertFalse($schedule->canBeEditedBy($viewer));
        $this->assertTrue($schedule->canBeEditedBy($staff));

        // Judul tab browser harus menampilkan #ID asli, bukan literal #{{ $schedule->id }}
        $this->actingAs($viewer)
            ->get(route('qa-schedule.show', $schedule))
            ->assertOk()
            ->assertSee("Detail Jadwal Uji QA #{$schedule->id}", false)
            ->assertDontSee('#{{ $schedule->id }}', false);
    }
}
