<?php

namespace Tests\Feature;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Enums\Polarity;
use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\IntegrationSource;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use App\Models\User;
use App\Services\OpacSubsystemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KpiAndOpacPhase1Test extends TestCase
{
    use RefreshDatabase;

    private function seedTwoDepartments(): array
    {
        $divA = Division::create(['code' => 'DIVA', 'name' => 'Divisi A', 'is_active' => true, 'sort_order' => 1]);
        $divB = Division::create(['code' => 'DIVB', 'name' => 'Divisi B', 'is_active' => true, 'sort_order' => 2]);

        $deptA = Department::create(['division_id' => $divA->id, 'code' => 'DEPTA', 'name' => 'Dept A', 'is_active' => true, 'sort_order' => 1]);
        $deptB = Department::create(['division_id' => $divB->id, 'code' => 'DEPTB', 'name' => 'Dept B', 'is_active' => true, 'sort_order' => 2]);

        $kpiA = Kpi::create([
            'department_id' => $deptA->id,
            'code' => 'KA-01',
            'name' => 'KPI Dept A',
            'unit' => '%',
            'weight' => 100,
            'polarity' => Polarity::Max,
            'default_target' => 100,
            'is_active' => true,
        ]);

        $kpiB = Kpi::create([
            'department_id' => $deptB->id,
            'code' => 'KB-01',
            'name' => 'KPI Dept B',
            'unit' => '%',
            'weight' => 100,
            'polarity' => Polarity::Max,
            'default_target' => 100,
            'is_active' => true,
        ]);

        return compact('divA', 'divB', 'deptA', 'deptB', 'kpiA', 'kpiB');
    }

    public function test_pending_review_includes_erp_synced_null_submitter_actuals(): void
    {
        ['deptA' => $deptA, 'kpiA' => $kpiA] = $this->seedTwoDepartments();
        $period = KpiPeriod::forDate(2026, 12);

        $deptHead = User::factory()->create([
            'role' => Role::DepartmentHead,
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);

        KpiActual::create([
            'kpi_id' => $kpiA->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 95,
            'source' => 'erp',
            'status' => ActualStatus::Submitted,
            'submitted_by' => null,
            'submitted_at' => now(),
        ]);

        $this->assertSame(1, KpiActual::pendingReviewFor($deptHead)->count());
    }

    public function test_division_and_department_dashboards_enforce_rbac_and_compute_real_score(): void
    {
        ['divA' => $divA, 'divB' => $divB, 'deptA' => $deptA, 'deptB' => $deptB, 'kpiA' => $kpiA] = $this->seedTwoDepartments();
        $period = KpiPeriod::forDate(2026, 12);

        KpiTarget::create([
            'kpi_id' => $kpiA->id,
            'kpi_period_id' => $period->id,
            'target_value' => 100,
        ]);
        KpiActual::create([
            'kpi_id' => $kpiA->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 80,
            'source' => 'manual',
            'status' => ActualStatus::Approved,
        ]);

        $staffA = User::factory()->create([
            'role' => Role::Staff,
            'division_id' => $divA->id,
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);

        // Cross-department & cross-division blocked
        $this->actingAs($staffA)->get(route('departments.dashboard', $deptB))->assertForbidden();
        $this->actingAs($staffA)->get(route('divisions.dashboard', $divB))->assertForbidden();

        // Own department succeeds and computes real weighted score (80)
        $response = $this->actingAs($staffA)->get(route('departments.dashboard', [$deptA, 'period_id' => $period->id]));
        $response->assertOk();
        $this->assertSame(80.0, (float) $response->viewData('totalScore'));
    }

    public function test_api_kpis_and_targets_work_without_500_and_scope_by_department(): void
    {
        ['deptA' => $deptA, 'kpiA' => $kpiA, 'kpiB' => $kpiB] = $this->seedTwoDepartments();
        $period = KpiPeriod::forDate(2026, 12);

        KpiTarget::create(['kpi_id' => $kpiA->id, 'kpi_period_id' => $period->id, 'target_value' => 100]);
        KpiTarget::create(['kpi_id' => $kpiB->id, 'kpi_period_id' => $period->id, 'target_value' => 100]);

        $staffA = User::factory()->create([
            'role' => Role::Staff,
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);

        $this->actingAs($staffA)
            ->getJson('/api/v1/kpi/kpis')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'KA-01');

        $this->actingAs($staffA)
            ->getJson('/api/v1/kpi/targets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kpi.code', 'KA-01');
    }

    public function test_kpi_target_store_blocks_viewer_and_cross_dept_and_respects_locked_period(): void
    {
        ['deptA' => $deptA, 'kpiA' => $kpiA, 'kpiB' => $kpiB] = $this->seedTwoDepartments();

        $viewer = User::factory()->create(['role' => Role::Viewer, 'department_id' => $deptA->id, 'is_active' => true]);
        $staffA = User::factory()->create(['role' => Role::Staff, 'department_id' => $deptA->id, 'is_active' => true]);
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $this->actingAs($viewer)
            ->post(route('kpi-target.store'), [
                'year' => 2026,
                'targets' => [$kpiA->id => [1 => 95]],
            ])
            ->assertForbidden();

        $this->actingAs($staffA)
            ->post(route('kpi-target.store'), [
                'year' => 2026,
                'targets' => [$kpiB->id => [1 => 95]],
            ])
            ->assertForbidden();

        $lockedPeriod = KpiPeriod::create(['year' => 2026, 'month' => 1, 'status' => PeriodStatus::Locked]);
        $openPeriod = KpiPeriod::create(['year' => 2026, 'month' => 2, 'status' => PeriodStatus::Open]);
        KpiTarget::create(['kpi_id' => $kpiA->id, 'kpi_period_id' => $lockedPeriod->id, 'target_value' => 88]);

        $this->actingAs($admin)
            ->post(route('kpi-target.store'), [
                'year' => 2026,
                'targets' => [$kpiA->id => [1 => 99, 2 => 92]],
            ])
            ->assertRedirect();

        // Locked period unchanged, open period updated
        $this->assertSame(88.0, (float) KpiTarget::where('kpi_id', $kpiA->id)->where('kpi_period_id', $lockedPeriod->id)->value('target_value'));
        $this->assertSame(92.0, (float) KpiTarget::where('kpi_id', $kpiA->id)->where('kpi_period_id', $openPeriod->id)->value('target_value'));
    }

    public function test_approval_reject_and_ingest_respect_locked_period_and_active_source(): void
    {
        ['deptA' => $deptA, 'kpiA' => $kpiA] = $this->seedTwoDepartments();
        $lockedPeriod = KpiPeriod::create(['year' => 2026, 'month' => 3, 'status' => PeriodStatus::Locked]);

        $deptHead = User::factory()->create(['role' => Role::DepartmentHead, 'department_id' => $deptA->id, 'is_active' => true]);
        $actual = KpiActual::create([
            'kpi_id' => $kpiA->id,
            'kpi_period_id' => $lockedPeriod->id,
            'actual_value' => 90,
            'source' => 'manual',
            'status' => ActualStatus::Submitted,
        ]);

        $this->actingAs($deptHead)
            ->post(route('approvals.reject', $actual), ['review_note' => 'Revisi'])
            ->assertSessionHasErrors('actual');
        $this->assertSame(ActualStatus::Submitted, $actual->fresh()->status);

        // Inactive IntegrationSource blocked with 403
        $plainToken = 'secret-token-123';
        $source = IntegrationSource::create([
            'name' => 'Inactive ERP',
            'slug' => 'inactive-erp',
            'type' => 'erp',
            'token_hash' => hash('sha256', $plainToken),
            'is_active' => false,
        ]);

        $this->withToken($plainToken)
            ->postJson("/api/ingest/{$source->slug}", [
                'period' => '2026-03',
                'items' => [['kpi_code' => 'KA-01', 'actual_value' => 99]],
            ])
            ->assertForbidden();

        // Active source still blocked on Locked period (422)
        $source->update(['is_active' => true]);
        $this->withToken($plainToken)
            ->postJson("/api/ingest/{$source->slug}", [
                'period' => '2026-03',
                'items' => [['kpi_code' => 'KA-01', 'actual_value' => 99]],
            ])
            ->assertStatus(422);
    }

    public function test_user_controller_does_not_log_plaintext_password_in_audit_logs(): void
    {
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Audit Safe User',
                'email' => 'auditsafe@epindo.test',
                'password' => 'SuperSecret123!',
                'password_confirmation' => 'SuperSecret123!',
                'role' => Role::Staff->value,
                'is_active' => true,
            ])
            ->assertRedirect(route('users.index'));

        $log = AuditLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertArrayNotHasKey('password', $log->new_values ?? []);
    }

    public function test_digital_signature_blocks_staff_from_executive_slots(): void
    {
        $staff = User::factory()->create([
            'role' => Role::Staff,
            'level' => UserLevel::Requester,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->postJson(route('signatures.sign'), [
                'document_type' => 'opac',
                'document_id' => '2026',
                'document_label' => 'OPAC 2026',
                'slot_key' => 'diketahui',
                'slot_label' => 'Diketahui (Presdir)',
            ])
            ->assertForbidden();
    }

    public function test_opac_subsystem_recalculate_clears_deleted_months(): void
    {
        $plan = OpacPlan::create([
            'year' => 2026,
            'document_code' => 'FES-OPAC-2026',
            'revision' => '00',
            'period_label' => 'Jan - Des 2026',
            'division' => 'Produksi',
            'page_label' => '1/1',
            'vision' => 'Zero Defect',
            'diketahui_name' => 'Presdir',
            'diketahui_title' => 'Presiden Direktur',
            'disetujui_name' => 'MR',
            'disetujui_title' => 'MR',
            'diperiksa_name' => 'Mgr',
            'diperiksa_title' => 'Manager',
            'dibuat_name' => 'SPV',
            'dibuat_title' => 'Supervisor',
            'active_headcount' => 100,
            'planned_hours_per_month' => 440,
        ]);

        $costItem = OpacItem::create(['opac_plan_id' => $plan->id, 'sort_order' => 1, 'section_code' => 'cost_down', 'item_name' => 'Cost Down', 'unit' => 'Juta']);
        $fiveSItem = OpacItem::create(['opac_plan_id' => $plan->id, 'sort_order' => 2, 'section_code' => '5s', 'item_name' => '5S', 'unit' => 'Poin']);
        $safetyItem = OpacItem::create(['opac_plan_id' => $plan->id, 'sort_order' => 3, 'section_code' => 'safety', 'item_name' => 'Safety', 'unit' => '%']);
        $ssItem = OpacItem::create(['opac_plan_id' => $plan->id, 'sort_order' => 4, 'section_code' => 'ss', 'item_name' => 'SS', 'unit' => 'Ide/Org']);

        $cd = OpacCostDown::create(['opac_plan_id' => $plan->id, 'month' => 3, 'line' => 'PZ6', 'title' => 'Hemat Chem', 'category' => 'Chemical', 'saving_juta' => 12.5]);
        $fs = OpacFiveSAudit::create(['opac_plan_id' => $plan->id, 'month' => 3, 'line' => 'PZ6', 'seiri' => 90, 'seiton' => 90, 'seiso' => 90, 'seiketsu' => 90, 'shitsuke' => 90, 'avg_score' => 90]);
        $sf = OpacSafetyRecord::create(['opac_plan_id' => $plan->id, 'month' => 3, 'line' => 'PZ6', 'work_days' => 22, 'incidents_count' => 0, 'near_miss_count' => 0, 'apd_compliance_pct' => 98, 'safety_score_pct' => 98]);
        $sg = OpacSuggestion::create(['opac_plan_id' => $plan->id, 'month' => 3, 'line' => 'PZ6', 'submitter_name' => 'Budi', 'title' => 'Jig Baru', 'idea_count' => 50, 'status' => 'Implemented']);

        $svc = app(OpacSubsystemService::class);
        $svc->recalculate($plan);

        $this->assertSame(12.5, (float) $costItem->fresh()->monthly_actuals['3']);
        $this->assertSame(90.0, (float) $fiveSItem->fresh()->monthly_actuals['3']);
        $this->assertSame(98.0, (float) $safetyItem->fresh()->monthly_actuals['3']);
        $this->assertSame(0.5, (float) $ssItem->fresh()->monthly_actuals['3']);

        // Hapus seluruh record bulan 3 -> nilai bulan 3 harus bersih (null)
        $cd->delete();
        $fs->delete();
        $sf->delete();
        $sg->delete();

        $svc->recalculate($plan);

        $this->assertNull($costItem->fresh()->monthly_actuals['3']);
        $this->assertNull($fiveSItem->fresh()->monthly_actuals['3']);
        $this->assertNull($safetyItem->fresh()->monthly_actuals['3']);
        $this->assertNull($ssItem->fresh()->monthly_actuals['3']);
    }

    public function test_opac_save_actuals_blocks_non_superadmin_weights_and_locked_periods(): void
    {
        ['deptA' => $deptA, 'kpiA' => $kpiA] = $this->seedTwoDepartments();
        $lockedPeriod = KpiPeriod::create(['year' => 2026, 'month' => 1, 'status' => PeriodStatus::Locked]);
        $openPeriod = KpiPeriod::create(['year' => 2026, 'month' => 2, 'status' => PeriodStatus::Open]);

        $deptHead = User::factory()->create([
            'role' => Role::DepartmentHead,
            'level' => UserLevel::Examiner,
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);

        $this->actingAs($deptHead)
            ->post(route('opac.actuals.save'), [
                'year' => 2026,
                'data_source' => 'manual',
                'weights' => [$kpiA->id => 50],
                'actuals' => [$kpiA->id => [1 => 77, 2 => 88]],
            ])
            ->assertRedirect();

        // Non-SuperAdmin tidak boleh mengubah bobot KPI
        $this->assertSame(100.0, (float) $kpiA->fresh()->weight);
        // Periode locked tidak tersimpan, periode open tersimpan
        $this->assertDatabaseMissing('kpi_actuals', ['kpi_id' => $kpiA->id, 'kpi_period_id' => $lockedPeriod->id]);
        $this->assertDatabaseHas('kpi_actuals', ['kpi_id' => $kpiA->id, 'kpi_period_id' => $openPeriod->id, 'actual_value' => 88]);
    }
}
