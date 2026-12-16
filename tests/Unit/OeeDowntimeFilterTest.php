<?php

namespace Tests\Unit;

use App\Enums\RepairStatus;
use App\Models\RepairOrder;
use App\Services\OeeCalculatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OeeDowntimeFilterTest extends TestCase
{
    use RefreshDatabase;
    public function test_repair_type_orders_are_excluded_from_oee_downtime_while_stop_line_orders_are_counted(): void
    {
        $stopOrder = new RepairOrder([
            'nomor' => 'ERP-MTC-1001',
            'dari_line' => 'PBR',
            'tanggal_request' => Carbon::parse('2026-12-08'),
            'status' => RepairStatus::Completed,
            'tipe' => 'Stop Line',
            'repair_hours' => 3.5,
            'downtime_hours' => 3.5,
        ]);

        $repairOrder = new RepairOrder([
            'nomor' => 'ERP-MTC-1002',
            'dari_line' => 'PBR',
            'tanggal_request' => Carbon::parse('2026-12-08'),
            'status' => RepairStatus::Completed,
            'tipe' => 'Repair',
            'repair_hours' => 5.0,
            'downtime_hours' => 5.0,
        ]);

        $manualOrder = new RepairOrder([
            'nomor' => 'SPP-MANUAL-001',
            'dari_line' => 'PBR',
            'tanggal_request' => Carbon::parse('2026-12-08'),
            'status' => RepairStatus::Completed,
            'tipe' => null,
            'repair_hours' => 1.5,
            'downtime_hours' => 1.5,
        ]);

        $this->assertTrue($stopOrder->isStopDowntime());
        $this->assertSame(3.5, $stopOrder->effectiveOeeDowntimeHours());

        $this->assertFalse($repairOrder->isStopDowntime());
        $this->assertSame(0.0, $repairOrder->effectiveOeeDowntimeHours());

        // SPP tanpa tipe tidak dihitung sebagai downtime OEE.
        $this->assertFalse($manualOrder->isStopDowntime());
        $this->assertSame(0.0, $manualOrder->effectiveOeeDowntimeHours());

        $result = app(OeeCalculatorService::class)->calculate(
            year: 2026,
            month: 12,
            orders: collect([$stopOrder, $repairOrder, $manualOrder]),
            lineFilter: 'PBR',
            dateFrom: '2026-12-01',
            dateTo: '2026-12-08',
            referenceDate: Carbon::parse('2026-12-08')
        );

        $pbr = collect($result['lines'])->firstWhere('line', 'PBR');
        $this->assertNotNull($pbr);
        $this->assertSame(3.5, $pbr['spp_downtime_hours']);
    }
}
