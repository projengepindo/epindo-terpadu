<?php

namespace Tests\Feature;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Enums\Polarity;
use App\Models\Department;
use App\Models\Division;
use App\Models\ErpMetricMapping;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\ProductionLine;
use App\Services\EpindoTableApiService;
use App\Services\ErpQueryService;
use App\Services\ErpSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ErpSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'erp.enabled' => true,
            'erp.driver' => 'database',
            'erp.connection' => 'erp',
            'erp.allowlist' => [
                'erp_metrics' => ['id', 'tgl', 'value', 'ng', 'line', 'created_at'],
            ],
            'database.connections.erp' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);

        Schema::connection('erp')->create('erp_metrics', function ($table) {
            $table->id();
            $table->date('tgl')->nullable();
            $table->decimal('value', 15, 2)->default(0);
            $table->decimal('ng', 15, 2)->default(0);
            $table->string('line')->nullable();
            $table->timestamps();
        });
    }

    public function test_sync_calculates_percentage_from_erp_and_stores_actual(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-01');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-01',
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'ng',
                'aggregation' => 'sum',
            ],
            'denominator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'percent',
            'is_active' => true,
        ]);

        $this->insertMetrics([
            ['tgl' => '2026-12-02', 'value' => 100, 'ng' => 5],
            ['tgl' => '2026-12-09', 'value' => 300, 'ng' => 10],
        ]);

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['processed']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['failed']);

        $actual = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();

        $this->assertNotNull($actual);
        $this->assertEqualsWithDelta(3.75, (float) $actual->actual_value, 0.0001);
        $this->assertSame('erp', $actual->source);
        $this->assertSame(ActualStatus::Submitted, $actual->status);
        $this->assertDatabaseHas('integration_logs', ['direction' => 'pull', 'status' => 'success']);
    }

    public function test_sync_preserves_approved_manual_actual_unless_forced(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-02');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-02',
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->insertMetrics([['tgl' => '2026-12-02', 'value' => 120]]);

        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 88,
            'source' => 'manual',
            'status' => ActualStatus::Approved,
        ]);

        $sync = app(ErpSyncService::class);

        $first = $sync->syncPeriod($period);
        $this->assertSame(1, $first['skipped']);
        $this->assertEquals(88, (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));

        $second = $sync->syncPeriod($period, ['force' => true]);
        $this->assertSame(1, $second['updated']);
        $this->assertEquals(120, (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));
    }

    public function test_sync_preserves_approved_erp_actual_unless_forced(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-06');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-06',
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->insertMetrics([['tgl' => '2026-12-02', 'value' => 120]]);

        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 88,
            'source' => 'erp',
            'status' => ActualStatus::Approved,
        ]);

        $sync = app(ErpSyncService::class);

        $first = $sync->syncPeriod($period);
        $this->assertSame(1, $first['skipped']);
        $this->assertEquals(88, (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));
        $this->assertSame(ActualStatus::Approved, KpiActual::where('kpi_id', $kpi->id)->first()->status);

        $second = $sync->syncPeriod($period, ['force' => true]);
        $this->assertSame(1, $second['updated']);
        $this->assertEquals(120, (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));
    }

    public function test_sync_is_blocked_for_locked_period(): void
    {
        [$department, $period] = $this->makeOrg(PeriodStatus::Locked);
        $kpi = $this->makeKpi($department, 'ERP-03');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-03',
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->insertMetrics([['tgl' => '2026-12-02', 'value' => 10]]);

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(0, $result['updated']);
        $this->assertNotEmpty($result['errors']);
        $this->assertSame(0, KpiActual::count());
    }

    public function test_sync_can_filter_by_production_line(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-04');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-04',
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->insertMetrics([
            ['tgl' => '2026-12-02', 'value' => 10, 'line' => 'PZ6'],
            ['tgl' => '2026-12-02', 'value' => 25, 'line' => 'PZIR'],
        ]);

        app(ErpSyncService::class)->syncPeriod($period, ['line' => 'PZ6']);

        $this->assertEquals(10, (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));
    }

    public function test_line_specific_mappings_are_limited_to_requested_line(): void
    {
        [$department, $period] = $this->makeOrg();

        $pz6 = ProductionLine::create([
            'code' => 'PZ6',
            'name' => 'Line PZ6',
            'department_id' => $department->id,
        ]);
        $pzir = ProductionLine::create([
            'code' => 'PZIR',
            'name' => 'Line PZIR',
            'department_id' => $department->id,
        ]);

        $kpiPz6 = $this->makeKpi($department, 'ERP-PZ6');
        $kpiPz6->update(['production_line_id' => $pz6->id]);

        $kpiPzir = $this->makeKpi($department, 'ERP-PZIR');
        $kpiPzir->update(['production_line_id' => $pzir->id]);

        foreach ([['kpi' => $kpiPz6, 'line' => 'PZ6'], ['kpi' => $kpiPzir, 'line' => 'PZIR']] as $row) {
            ErpMetricMapping::create([
                'kpi_id' => $row['kpi']->id,
                'code' => 'ERP-'.$row['kpi']->code,
                'numerator' => [
                    'table' => 'erp_metrics',
                    'date_column' => 'tgl',
                    'value_column' => 'value',
                    'aggregation' => 'sum',
                    'filters' => [
                        ['column' => 'line', 'operator' => '=', 'value' => $row['line']],
                    ],
                ],
                'result_type' => 'value',
                'is_active' => true,
            ]);
        }

        $this->insertMetrics([
            ['tgl' => '2026-12-02', 'value' => 10, 'line' => 'PZ6'],
            ['tgl' => '2026-12-02', 'value' => 25, 'line' => 'PZIR'],
        ]);

        $result = app(ErpSyncService::class)->syncPeriod($period, ['line' => 'PZ6']);

        $this->assertSame(1, $result['processed']);
        $this->assertSame(1, $result['updated']);
        $this->assertDatabaseHas('kpi_actuals', ['kpi_id' => $kpiPz6->id, 'actual_value' => 10]);
        $this->assertDatabaseMissing('kpi_actuals', ['kpi_id' => $kpiPzir->id]);
    }

    public function test_mapping_outside_allowlist_is_rejected(): void
    {
        [$department] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-05');

        $mapping = new ErpMetricMapping([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-ERP-05',
            'numerator' => [
                'table' => 'tabel_terlarang',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'value',
        ]);

        $errors = app(ErpQueryService::class)->validateMapping($mapping);

        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('allowlist', implode(' ', $errors));
    }

    public function test_api_sync_reads_summary_field_and_stores_actual(): void
    {
        $this->configureApi();

        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'API-01');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'source_type' => 'api',
            'code' => 'ERP-API-01',
            'numerator' => ['type' => 'api'],
            'api_endpoint' => 'production-capacity',
            'api_scope' => 'summary',
            'api_field' => 'avg_efficiency_pct',
            'result_type' => 'value',
            'is_active' => true,
        ]);

        // Data ERP kini dibaca langsung dari service lokal, bukan HTTP.
        $this->mock(EpindoTableApiService::class, function ($mock) {
            $mock->shouldReceive('productionCapacity')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'summary' => ['avg_efficiency_pct' => 94.2],
                ]);
        });

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['processed']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['failed']);

        $actual = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();

        $this->assertNotNull($actual);
        $this->assertEqualsWithDelta(94.2, (float) $actual->actual_value, 0.0001);
        $this->assertSame('erp', $actual->source);
    }

    public function test_api_sync_reads_line_specific_record(): void
    {
        $this->configureApi();

        [$department, $period] = $this->makeOrg();
        $line = ProductionLine::create([
            'code' => 'PZ6',
            'name' => 'Line PZ6',
            'department_id' => $department->id,
        ]);
        $kpi = $this->makeKpi($department, 'API-PZ6');
        $kpi->update(['production_line_id' => $line->id]);

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'source_type' => 'api',
            'code' => 'ERP-API-PZ6',
            'numerator' => ['type' => 'api'],
            'api_endpoint' => 'production-capacity',
            'api_scope' => 'record',
            'api_line' => 'PZ6',
            'api_field' => 'opac_prod_actual',
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->mock(EpindoTableApiService::class, function ($mock) {
            $mock->shouldReceive('productionCapacity')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'records' => [
                        ['line' => 'PZ6', 'opac_prod_actual' => 410],
                        ['line' => 'PZIR', 'opac_prod_actual' => 148],
                    ],
                ]);
        });

        $result = app(ErpSyncService::class)->syncPeriod($period, ['line' => 'PZ6']);

        $this->assertSame(1, $result['updated']);
        $this->assertEquals(
            410,
            (float) KpiActual::where('kpi_id', $kpi->id)->value('actual_value'),
        );
    }

    public function test_api_sync_records_failure_when_field_is_missing(): void
    {
        $this->configureApi();

        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'API-02');

        $mapping = ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'source_type' => 'api',
            'code' => 'ERP-API-02',
            'numerator' => ['type' => 'api'],
            'api_endpoint' => 'quality-ng',
            'api_scope' => 'summary',
            'api_field' => 'field_tidak_ada',
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->mock(EpindoTableApiService::class, function ($mock) {
            $mock->shouldReceive('qualityNg')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'summary' => ['avg_ng_actual_pct' => 0.87],
                ]);
        });

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['failed']);
        $this->assertSame(0, KpiActual::count());
        $this->assertNotNull($mapping->fresh()->last_error);
    }

    public function test_api_sync_rejects_endpoint_outside_allowlist(): void
    {
        $this->configureApi();
        config(['erp.api.endpoints' => ['catalog']]);

        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'API-03');

        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'source_type' => 'api',
            'code' => 'ERP-API-03',
            'numerator' => ['type' => 'api'],
            'api_endpoint' => 'endpoint-rahasia',
            'api_scope' => 'summary',
            'api_field' => 'value',
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['failed']);
        $this->assertStringContainsString('allowlist', implode(' ', $result['errors']));
    }

    public function test_unchanged_erp_value_keeps_review_status_and_note(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-UNCHANGED');
        $this->makeErpPercentMapping($kpi);
        $this->insertMetrics([
            ['tgl' => '2026-12-02', 'value' => 100, 'ng' => 5],
            ['tgl' => '2026-12-09', 'value' => 300, 'ng' => 10],
        ]);

        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 3.75,
            'source' => 'erp',
            'status' => ActualStatus::Rejected,
            'review_note' => 'Data perlu dicek ulang',
        ]);
        $logCount = DB::table('integration_logs')->count();

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $result['updated']);

        $actual = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();
        $this->assertSame(ActualStatus::Rejected, $actual->status);
        $this->assertSame('Data perlu dicek ulang', $actual->review_note);
        $this->assertSame($logCount, DB::table('integration_logs')->count());
    }

    public function test_changed_erp_value_updates_actual_and_resets_review(): void
    {
        [$department, $period] = $this->makeOrg();
        $kpi = $this->makeKpi($department, 'ERP-CHANGED');
        $this->makeErpPercentMapping($kpi);
        $this->insertMetrics([
            ['tgl' => '2026-12-02', 'value' => 100, 'ng' => 5],
            ['tgl' => '2026-12-09', 'value' => 300, 'ng' => 10],
        ]);

        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 1.00,
            'source' => 'erp',
            'status' => ActualStatus::Rejected,
            'review_note' => 'Data lama',
        ]);

        $result = app(ErpSyncService::class)->syncPeriod($period);

        $this->assertSame(1, $result['updated']);

        $actual = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();
        $this->assertEqualsWithDelta(3.75, (float) $actual->actual_value, 0.0001);
        $this->assertSame(ActualStatus::Submitted, $actual->status);
        $this->assertNull($actual->review_note);
    }

    private function makeErpPercentMapping(Kpi $kpi): void
    {
        ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-'.$kpi->code,
            'numerator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'ng',
                'aggregation' => 'sum',
            ],
            'denominator' => [
                'table' => 'erp_metrics',
                'date_column' => 'tgl',
                'value_column' => 'value',
                'aggregation' => 'sum',
            ],
            'result_type' => 'percent',
            'is_active' => true,
        ]);
    }

    private function configureApi(): void
    {
        config([
            'erp.driver' => 'api',
            'erp.api.base_url' => 'http://erp.test/api/v1/epindo',
            'erp.api.api_key' => 'test-api-key',
            'erp.api.timeout' => 5,
            'erp.api.verify' => false,
            'erp.api.endpoints' => [
                'catalog', 'production-capacity', 'quality-ng', 'oee-analytics',
            ],
            'erp.api.scopes' => ['summary', 'record', 'overall'],
            'erp.api.aggregates' => ['first', 'avg', 'sum', 'min', 'max', 'count'],
        ]);
    }

    /**
     * @return array{Department, KpiPeriod}
     */
    private function makeOrg(PeriodStatus $status = PeriodStatus::Open): array
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'PRD',
            'name' => 'Produksi Plating',
        ]);

        $period = KpiPeriod::create([
            'year' => 2026,
            'month' => 12,
            'status' => $status,
        ]);

        return [$department, $period];
    }

    private function makeKpi(Department $department, string $code): Kpi
    {
        return Kpi::create([
            'department_id' => $department->id,
            'code' => $code,
            'name' => 'KPI ERP '.$code,
            'unit' => '%',
            'polarity' => Polarity::Min,
            'weight' => 100,
            'default_target' => 5,
            'cap_percent' => 120,
            'data_source' => 'erp',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertMetrics(array $rows): void
    {
        foreach ($rows as $row) {
            DB::connection('erp')->table('erp_metrics')->insert([
                'tgl' => $row['tgl'],
                'value' => $row['value'],
                'ng' => $row['ng'] ?? 0,
                'line' => $row['line'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
