<?php

namespace Tests\Feature;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Enums\Polarity;
use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\InvoiceRevenueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DivisionPerformanceRevenueTest extends TestCase
{
    use RefreshDatabase;

    public function test_revenue_is_the_invoice_total_split_by_department_dm2_share(): void
    {
        [$period, $departmentA, $departmentB] = $this->makeDepartments();
        $this->makeShipment($departmentA, 300, 'SJ-A');
        $this->makeShipment($departmentB, 100, 'SJ-B');
        $this->app->instance(InvoiceRevenueService::class, new FakeInvoiceRevenueService(4_000_000.0));

        $performance = $this->viewPerformance($period);

        $this->assertEqualsWithDelta(3_000_000.0, $this->revenueOf($performance, $departmentA), 0.01);
        $this->assertEqualsWithDelta(1_000_000.0, $this->revenueOf($performance, $departmentB), 0.01);
    }

    public function test_part_returns_reduce_the_department_share(): void
    {
        [$period, $departmentA, $departmentB] = $this->makeDepartments();
        $shipmentA = $this->makeShipment($departmentA, 300, 'SJ-A2');
        $this->makeShipment($departmentB, 100, 'SJ-B2');
        $this->makeReturn($shipmentA, $departmentA, 100);
        $this->app->instance(InvoiceRevenueService::class, new FakeInvoiceRevenueService(4_000_000.0));

        $performance = $this->viewPerformance($period);

        // Net dm²: A = 200, B = 100 → porsi 2/3 dan 1/3 dari invoice.
        $this->assertEqualsWithDelta(4_000_000.0 * 2 / 3, $this->revenueOf($performance, $departmentA), 0.01);
        $this->assertEqualsWithDelta(4_000_000.0 / 3, $this->revenueOf($performance, $departmentB), 0.01);
    }

    public function test_revenue_is_zero_when_the_erp_invoice_replica_cannot_be_read(): void
    {
        [$period, $departmentA] = $this->makeDepartments();
        $this->makeShipment($departmentA, 300, 'SJ-A3');
        $this->app->instance(InvoiceRevenueService::class, new FakeInvoiceRevenueService(null));

        $response = $this->viewPerformanceResponse($period);

        $response->assertViewHas('invoiceAvailable', false);
        $this->assertSame(0.0, $this->revenueOf($response->viewData('divisionPerformance'), $departmentA));
    }

    public function test_per_area_kpi_is_an_indicator_and_not_converted_to_rupiah(): void
    {
        [$period, $departmentA] = $this->makeDepartments();
        $this->makeShipment($departmentA, 300, 'SJ-KIM');
        $this->app->instance(InvoiceRevenueService::class, new FakeInvoiceRevenueService(4_000_000.0));

        $kpi = Kpi::create([
            'department_id' => $departmentA->id,
            'code' => 'PRD-06',
            'name' => 'Konsumsi Kimia per m²',
            'unit' => 'kg/m²',
            'perspective' => 'financial',
            'polarity' => Polarity::Min,
            'weight' => 7,
            'default_target' => 0.85,
            'cap_percent' => 120,
            'data_source' => 'manual',
            'is_active' => true,
        ]);
        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 0.85,
            'source' => 'manual',
            'status' => ActualStatus::Approved,
        ]);

        $row = $this->rowOf($this->viewPerformance($period), $departmentA);

        $this->assertSame(0.0, (float) $row['cost']);
        $this->assertFalse($row['cost_details'][0]['is_monetary']);
    }

    /**
     * @return array{0: KpiPeriod, 1: Department, 2: Department}
     */
    private function makeDepartments(): array
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $departmentA = Department::create(['division_id' => $division->id, 'code' => 'PLT-A', 'name' => 'Plating A']);
        $departmentB = Department::create(['division_id' => $division->id, 'code' => 'PLT-B', 'name' => 'Plating B']);

        $period = KpiPeriod::create(['year' => 2026, 'month' => 12, 'status' => PeriodStatus::Open]);

        return [$period, $departmentA, $departmentB];
    }

    private function makeShipment(Department $department, float $dm2, string $number): SuratJalan
    {
        $creator = $this->makeUser($department);
        $part = Part::create(['code' => 'PT-'.$number, 'name' => 'Part '.$number, 'dm2_per_unit' => 1]);

        return SuratJalan::create([
            'number' => $number,
            'date' => '2026-12-05',
            'part_id' => $part->id,
            'quantity_dm2' => $dm2,
            'quantity_units' => 1,
            'barcode' => 'BC-'.$number,
            'status' => 'sent',
            'created_by' => $creator->id,
        ]);
    }

    private function makeReturn(SuratJalan $suratJalan, Department $department, float $dm2): void
    {
        $receiver = $this->makeUser($department);

        PartReturn::create([
            'surat_jalan_id' => $suratJalan->id,
            'part_id' => $suratJalan->part_id,
            'return_date' => '2026-12-06',
            'quantity_dm2' => $dm2,
            'quantity_units' => 1,
            'status' => 'received',
            'barcode' => 'BC-RET-'.$department->id,
            'received_by' => $receiver->id,
        ]);
    }

    private function makeUser(Department $department): User
    {
        return User::factory()->create([
            'department_id' => $department->id,
            'role' => Role::Staff,
            'level' => UserLevel::Requester,
            'is_active' => true,
        ]);
    }

    private function viewPerformanceResponse(KpiPeriod $period)
    {
        $admin = User::factory()->create([
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
            'is_active' => true,
        ]);

        return $this->actingAs($admin)->get(route('division-performance', ['period' => $period->id]))
            ->assertOk();
    }

    private function viewPerformance(KpiPeriod $period): array
    {
        return $this->viewPerformanceResponse($period)->viewData('divisionPerformance');
    }

    /**
     * @param  array<int, array<string, mixed>>  $performance
     */
    private function revenueOf(array $performance, Department $department): float
    {
        return (float) $this->rowOf($performance, $department)['revenue'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $performance
     * @return array<string, mixed>
     */
    private function rowOf(array $performance, Department $department): array
    {
        foreach ($performance as $division) {
            foreach ($division['departments'] as $row) {
                if ($row['department']->id === $department->id) {
                    return $row;
                }
            }
        }

        $this->fail("Departemen {$department->code} tidak ada di hasil.");
    }
}

class FakeInvoiceRevenueService extends InvoiceRevenueService
{
    public function __construct(private readonly ?float $dpp) {}

    public function dppForMonth(int $year, int $month): ?float
    {
        return $this->dpp;
    }
}
