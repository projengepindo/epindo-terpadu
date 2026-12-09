<?php

namespace Tests\Feature;

use App\Enums\Polarity;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\ErpMetricMapping;
use App\Models\Kpi;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\EpindoErpCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErpCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_uses_phc1_and_existing_erp_tables(): void
    {
        foreach (config('epindo.lines') as $code => $line) {
            ProductionLine::create([
                'code' => $code,
                'name' => $line['name'],
                'erp_code' => $line['erp_code'],
                'erp_aliases' => $line['aliases'],
            ]);
        }

        $catalog = collect(app(EpindoErpCatalogService::class)->lineCatalog())->keyBy('code');

        $this->assertSame('PHC1', $catalog['PHC']['erp_code']);
        $this->assertContains('PHC1', $catalog['PHC']['aliases']);
        $this->assertSame('inspeksi_phc', $catalog['PHC']['tables']['inspeksi']);
        $this->assertSame('ng_inspeksi_pz6', $catalog['PZ6']['tables']['ng_inspeksi']);
        $this->assertSame('loading_barrel', $catalog['PBR']['tables']['loading']);
    }

    public function test_mapping_source_tables_are_extracted_for_documentation(): void
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'CSO',
            'name' => 'CSO & PPIC',
        ]);

        $kpi = Kpi::create([
            'department_id' => $department->id,
            'code' => 'CSO-01',
            'name' => 'OTD',
            'unit' => '%',
            'polarity' => Polarity::Max,
            'weight' => 100,
            'default_target' => 95,
            'cap_percent' => 120,
        ]);

        $mapping = ErpMetricMapping::create([
            'kpi_id' => $kpi->id,
            'code' => 'ERP-CSO-01',
            'numerator' => [
                'table' => 'item_laporan_cso',
                'date_column' => 'laporan_spv.tgl_start',
                'value_column' => 'item_laporan_cso.nilai_delivery_persentase',
                'aggregation' => 'avg',
                'joins' => [
                    ['table' => 'laporan_spv', 'first' => 'item_laporan_cso.id_laporan', 'second' => 'laporan_spv.id', 'type' => 'inner'],
                ],
            ],
            'result_type' => 'value',
            'is_active' => true,
        ]);

        $this->assertSame(['item_laporan_cso', 'laporan_spv'], $mapping->sourceTables());
    }

    public function test_integration_page_shows_erp_catalog_for_super_admin(): void
    {
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Kamus Data ERP')
            ->assertSee('inspeksi_phc')
            ->assertSee('PHC1')
            ->assertSee('mstcustomer');
    }
}
