<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\KpiExcelImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class KpiExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private Department $dept;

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

        ProductionLine::create([
            'code' => 'PZ6',
            'name' => 'Line PZ6',
            'erp_code' => 'PZ6',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $this->staff = User::create([
            'name' => 'Staf',
            'email' => 'staff@kpi.test',
            'password' => 'password',
            'role' => Role::Staff,
            'department_id' => $this->dept->id,
            'is_active' => true,
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    private function makeExcelUpload(array $headers, array $rows, string $name = 'kpi.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('KPI');
        $sheet->fromArray($headers, null, 'A1');
        $r = 2;
        foreach ($rows as $row) {
            $sheet->fromArray($row, null, "A{$r}");
            $r++;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'kpi_test_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return new UploadedFile($tmp, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_super_admin_can_download_template_and_import_valid_excel(): void
    {
        $this->actingAs($this->admin)
            ->get(route('kpis.import.template'))
            ->assertOk();

        $file = $this->makeExcelUpload(KpiExcelImportService::REQUIRED_HEADERS, [
            ['PRD', 'PZ6', 'PRD-01', 'Produktivitas PZ6', 'internal', 'DM2/MH', 'max', 60, 475, 120, 'monthly', 'erp', 'DM2/MH', 1],
            ['PRD', '', 'PRD-02', 'Reject Internal', 'internal', '%', 'min', 40, 1.5, 120, 'monthly', 'manual', '', 1],
        ]);

        $this->actingAs($this->admin)
            ->post(route('kpis.import'), ['file' => $file])
            ->assertRedirect(route('kpis.index'));

        $this->assertDatabaseCount('kpis', 2);
        $this->assertDatabaseHas('kpis', [
            'department_id' => $this->dept->id,
            'code' => 'PRD-01',
            'name' => 'Produktivitas PZ6',
            'weight' => 60,
        ]);
    }

    public function test_invalid_header_format_is_rejected_with_zero_inserts(): void
    {
        $file = $this->makeExcelUpload(['kode', 'nama', 'bobot'], [
            ['PRD-01', 'Salah Format', 50],
        ]);

        $this->actingAs($this->admin)
            ->post(route('kpis.import'), ['file' => $file])
            ->assertSessionHas('kpi_import_errors');

        $this->assertDatabaseCount('kpis', 0);
    }

    public function test_invalid_row_rejects_entire_file_atomically(): void
    {
        $file = $this->makeExcelUpload(KpiExcelImportService::REQUIRED_HEADERS, [
            ['PRD', 'PZ6', 'PRD-01', 'Baris Valid', 'internal', '%', 'max', 50, 95, 120, 'monthly', 'manual', '', 1],
            ['UNKNOWN_DEPT', 'PZ6', 'PRD-02', 'Baris Salah', 'internal', '%', 'invalid_pol', 150, 95, 120, 'monthly', 'manual', '', 1],
        ]);

        $this->actingAs($this->admin)
            ->post(route('kpis.import'), ['file' => $file])
            ->assertSessionHas('kpi_import_errors');

        // Karena baris 2 tidak valid, baris 1 pun tidak boleh masuk database.
        $this->assertDatabaseCount('kpis', 0);
    }

    public function test_staff_cannot_import_kpi_excel(): void
    {
        $file = $this->makeExcelUpload(KpiExcelImportService::REQUIRED_HEADERS, [
            ['PRD', 'PZ6', 'PRD-01', 'Produktivitas', 'internal', '%', 'max', 100, 95, 120, 'monthly', 'manual', '', 1],
        ]);

        $this->actingAs($this->staff)
            ->post(route('kpis.import'), ['file' => $file])
            ->assertForbidden();

        $this->assertDatabaseCount('kpis', 0);
    }
}
