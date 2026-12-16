<?php

namespace Tests\Feature;

use App\Enums\Polarity;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiTarget;
use App\Models\User;
use App\Services\KpiTargetExcelImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class KpiTargetExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Department $dept;

    private Kpi $kpi;

    protected function setUp(): void
    {
        parent::setUp();

        $div = Division::create(['code' => 'PROD', 'name' => 'Divisi Produksi', 'sort_order' => 1, 'is_active' => true]);
        $this->dept = Department::create([
            'division_id' => $div->id,
            'code' => 'PRD',
            'name' => 'Produksi Plating',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->kpi = Kpi::create([
            'department_id' => $this->dept->id,
            'code' => 'PRD-01',
            'name' => 'Produktivitas PZ6',
            'perspective' => 'internal',
            'unit' => 'DM2/MH',
            'polarity' => Polarity::Max,
            'weight' => 100,
            'default_target' => 475,
            'cap_percent' => 120,
            'frequency' => 'monthly',
            'data_source' => 'erp',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);
    }

    private function saveTempXlsx(Spreadsheet $spreadsheet, string $name = 'target.xlsx'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'kpi_tgt_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return new UploadedFile($tmp, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_can_import_target_from_template_excel(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(KpiTargetExcelImportService::REQUIRED_HEADERS, null, 'A1');
        $sheet->fromArray(['PRD', 'PRD-01', 'Produktivitas PZ6', 'DM2/MH', 500, 500, 500, 500, 500, 500, 510, 510, 510, 520, 520, 520], null, 'A2');

        $file = $this->saveTempXlsx($spreadsheet);

        $this->actingAs($this->admin)
            ->post(route('kpi-target.import'), ['year' => 2027, 'file' => $file])
            ->assertRedirect();

        $this->assertSame(12, KpiTarget::where('kpi_id', $this->kpi->id)->count());
        $this->assertDatabaseHas('kpi_targets', ['kpi_id' => $this->kpi->id, 'target_value' => 520]);
    }

    public function test_can_import_target_from_opac_excel_with_formula(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('B5', 'THEME (ITEM KPI)');
        $sheet->setCellValue('F5', 'Target / Aktual');
        $sheet->setCellValue('G5', 'SCHEDULE (MONTH)');
        for ($m = 1; $m <= 12; $m++) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(6 + $m);
            $sheet->setCellValue("{$col}6", $m);
            $sheet->setCellValue("{$col}7", '=E7');
        }
        $sheet->setCellValue('B7', "1. Produktivitas PZ6\n[PRD-01] Satuan: DM2/MH");
        $sheet->setCellValue('E7', 490);
        $sheet->setCellValue('F7', 'Target');
        $sheet->setCellValue('F8', 'Aktual');

        $file = $this->saveTempXlsx($spreadsheet, 'OPAC_2027.xlsx');

        $this->actingAs($this->admin)
            ->post(route('kpi-target.import'), ['year' => 2027, 'file' => $file])
            ->assertRedirect();

        $this->assertSame(12, KpiTarget::where('kpi_id', $this->kpi->id)->count());
        $this->assertDatabaseHas('kpi_targets', ['kpi_id' => $this->kpi->id, 'target_value' => 490]);
    }

    public function test_invalid_header_or_non_numeric_value_rejects_entire_import(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(KpiTargetExcelImportService::REQUIRED_HEADERS, null, 'A1');
        $sheet->fromArray(['PRD', 'PRD-01', 'Produktivitas PZ6', 'DM2/MH', 500, 'BUKAN_ANGKA', 500, 500, 500, 500, 500, 500, 500, 500, 500, 500], null, 'A2');

        $file = $this->saveTempXlsx($spreadsheet);

        $this->actingAs($this->admin)
            ->post(route('kpi-target.import'), ['year' => 2027, 'file' => $file])
            ->assertSessionHas('kpi_target_import_errors');

        $this->assertSame(0, KpiTarget::count());
    }
}
