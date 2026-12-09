<?php

namespace Tests\Feature;

use App\Enums\ActualStatus;
use App\Enums\Polarity;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\IntegrationSource;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\User;
use App\Services\KpiScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class KpiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_save_submit_and_head_can_approve(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $this->actingAs($staff)
            ->post(route('actuals.save'), [
                'period_id' => $period->id,
                'department_id' => $department->id,
                'rows' => [
                    ['kpi_id' => $kpiMax->id, 'actual_value' => 90, 'note' => 'ok'],
                    ['kpi_id' => $kpiMin->id, 'actual_value' => 2.5],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('kpi_actuals', [
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'status' => ActualStatus::Draft->value,
        ]);

        $this->actingAs($staff)
            ->post(route('actuals.submit'), [
                'period_id' => $period->id,
                'department_id' => $department->id,
            ])
            ->assertRedirect();

        $this->assertSame(
            2,
            KpiActual::where('kpi_period_id', $period->id)->where('status', ActualStatus::Submitted)->count(),
        );

        $this->actingAs($head)
            ->get(route('approvals.index', ['period' => $period->id]))
            ->assertOk()
            ->assertSee($kpiMax->name);

        foreach (KpiActual::where('kpi_period_id', $period->id)->get() as $actual) {
            $this->actingAs($head)
                ->post(route('approvals.approve', $actual))
                ->assertRedirect();
        }

        $this->assertSame(
            2,
            KpiActual::where('kpi_period_id', $period->id)->where('status', ActualStatus::Approved)->count(),
        );

        $summary = app(KpiScoringService::class)->departmentSummary($department, $period);

        // max: 90/100 x 60 = 54 ; min: 2/2.5 x 40 = 32
        $this->assertEqualsWithDelta(86.0, $summary['score'], 0.01);
        $this->assertSame('C', $summary['grade']['label']);
    }

    public function test_staff_from_other_department_cannot_input(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $outsider = User::create([
            'name' => 'Outsider',
            'email' => 'outsider@test.local',
            'password' => 'password',
            'role' => Role::Staff,
            'department_id' => Department::create([
                'division_id' => $division->id,
                'code' => 'OTHER',
                'name' => 'Lain',
            ])->id,
        ]);

        $this->actingAs($outsider)
            ->post(route('actuals.save'), [
                'period_id' => $period->id,
                'department_id' => $department->id,
                'rows' => [['kpi_id' => $kpiMax->id, 'actual_value' => 10]],
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('approvals.approve', KpiActual::create([
                'kpi_id' => $kpiMax->id,
                'kpi_period_id' => $period->id,
                'actual_value' => 90,
                'status' => ActualStatus::Submitted,
                'submitted_by' => $staff->id,
            ])))
            ->assertForbidden();
    }

    public function test_head_cannot_approve_own_submission(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $actual = KpiActual::create([
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 90,
            'status' => ActualStatus::Submitted,
            'submitted_by' => $head->id,
        ]);

        $this->actingAs($head)
            ->post(route('approvals.approve', $actual))
            ->assertForbidden();
    }

    public function test_ingest_endpoint_accepts_token_and_rejects_invalid_token(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $source = IntegrationSource::create([
            'name' => 'MES',
            'type' => 'machine',
            'is_active' => true,
        ]);
        $token = $source->issueToken();

        $payload = [
            'period' => $period->year.'-'.str_pad((string) $period->month, 2, '0', STR_PAD_LEFT),
            'items' => [
                ['kpi_code' => $kpiMax->code, 'department_code' => $department->code, 'actual_value' => 97],
            ],
        ];

        $this->postJson(route('api.ingest', $source), $payload, ['Authorization' => 'Bearer invalid'])
            ->assertUnauthorized();

        $this->postJson(route('api.ingest', $source), $payload, ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJson(['processed' => 1, 'skipped' => 0]);

        $this->assertDatabaseHas('kpi_actuals', [
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 97,
            'source' => 'machine',
            'status' => ActualStatus::Draft->value,
        ]);
    }

    public function test_approved_actual_is_not_overwritten_by_ingest(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        KpiActual::create([
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 88,
            'status' => ActualStatus::Approved,
        ]);

        $source = IntegrationSource::create(['name' => 'ERP', 'type' => 'erp', 'is_active' => true]);
        $token = $source->issueToken();

        $this->postJson(route('api.ingest', $source), [
            'period' => $period->year.'-'.str_pad((string) $period->month, 2, '0', STR_PAD_LEFT),
            'items' => [['kpi_code' => $kpiMax->code, 'actual_value' => 1]],
        ], ['Authorization' => 'Bearer '.$token])->assertOk();

        $this->assertDatabaseHas('kpi_actuals', [
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 88,
        ]);
    }

    public function test_report_export_returns_csv(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        KpiActual::create([
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 95,
            'status' => ActualStatus::Approved,
        ]);

        $response = $this->actingAs($head)->get(route('reports.export', ['period' => $period->id]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString($kpiMax->code, $response->streamedContent());
        $this->assertStringContainsString('Sumber', $response->streamedContent());
        $this->assertStringContainsString('Line Produksi', $response->streamedContent());
    }

    public function test_csv_template_and_import_create_draft_actuals(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $template = $this->actingAs($staff)->get(route('actuals.template', [
            'period' => $period->id,
            'department' => $department->id,
        ]));

        $template->assertOk();
        $this->assertStringContainsString($kpiMax->code, $template->streamedContent());

        $csv = "kpi_code;kpi_name;unit;actual_value;note\n"
            ."{$kpiMax->code};{$kpiMax->name};%;91,5;dari file\n"
            ."{$kpiMin->code};{$kpiMin->name};%;2,1;\n";

        $this->actingAs($staff)
            ->post(route('actuals.import'), [
                'period_id' => $period->id,
                'department_id' => $department->id,
                'file' => UploadedFile::fake()->createWithContent('realisasi.csv', $csv),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('kpi_actuals', [
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 91.5,
            'source' => 'import',
            'status' => ActualStatus::Draft->value,
        ]);
    }

    public function test_integrations_page_is_restricted_to_super_admin(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin)->get(route('integrations.index'))->assertOk();
        $this->actingAs($head)->get(route('integrations.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('integrations.index'))->assertForbidden();
    }

    public function test_report_export_returns_pdf(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        KpiActual::create([
            'kpi_id' => $kpiMax->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 95,
            'status' => ActualStatus::Approved,
        ]);

        $response = $this->actingAs($head)
            ->get(route('reports.exportPdf', ['period' => $period->id, 'department' => $department->id]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_dashboard_is_visible_for_each_role(): void
    {
        [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period] = $this->makeOrg();

        foreach ([$staff, $head] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertOk();
        }
    }

    /**
     * @return array{Division, Department, Kpi, Kpi, User, User, KpiPeriod}
     */
    private function makeOrg(): array
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'PLT',
            'name' => 'Plating',
        ]);

        $kpiMax = Kpi::create([
            'department_id' => $department->id,
            'code' => 'PLT-01',
            'name' => 'First Pass Yield',
            'unit' => '%',
            'polarity' => Polarity::Max,
            'weight' => 60,
            'default_target' => 100,
            'cap_percent' => 120,
        ]);

        $kpiMin = Kpi::create([
            'department_id' => $department->id,
            'code' => 'PLT-02',
            'name' => 'Reject Rate',
            'unit' => '%',
            'polarity' => Polarity::Min,
            'weight' => 40,
            'default_target' => 2,
            'cap_percent' => 120,
        ]);

        $staff = User::create([
            'name' => 'Staff Plating',
            'email' => 'staff@test.local',
            'password' => 'password',
            'role' => Role::Staff,
            'division_id' => $division->id,
            'department_id' => $department->id,
        ]);

        $head = User::create([
            'name' => 'Head Plating',
            'email' => 'head@test.local',
            'password' => 'password',
            'role' => Role::DepartmentHead,
            'division_id' => $division->id,
            'department_id' => $department->id,
        ]);

        $period = KpiPeriod::create([
            'year' => 2026,
            'month' => 12,
            'status' => 'open',
        ]);

        return [$division, $department, $kpiMax, $kpiMin, $staff, $head, $period];
    }
}
