<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Struktur organisasi & katalog KPI PT. Elektroplating Superindo.
 *
 * Sumber:
 * - Struktur Organisasi EPINDO (FES-AHR-0-030, revisi 27 / 02 Jan 2025)
 * - Matrik Activity Plan Departemen 2027 (A–K)
 *
 * Setiap departemen memiliki bobot KPI total 100%.
 */
class KpiMasterSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach ($this->divisions() as $divisionData) {
                $division = Division::updateOrCreate(
                    ['code' => $divisionData['code']],
                    [
                        'name' => $divisionData['name'],
                        'head_name' => $divisionData['head'],
                        'description' => $divisionData['description'] ?? null,
                        'sort_order' => $divisionData['sort'] ?? 0,
                        'is_active' => true,
                    ],
                );

                foreach ($divisionData['departments'] as $index => $departmentData) {
                    Department::updateOrCreate(
                        ['code' => $departmentData['code']],
                        [
                            'division_id' => $division->id,
                            'name' => $departmentData['name'],
                            'head_name' => $departmentData['head'],
                            'description' => $departmentData['description'] ?? null,
                            'sort_order' => $index + 1,
                            'is_active' => true,
                            'sales_target_annual' => $departmentData['sales_target_annual'] ?? null,
                        ],
                    );
                }
            }

            $this->productionLines();
            $this->kpis();

            // Akun demo dengan password tetap hanya untuk lingkungan non-production.
            if (! app()->isProduction()) {
                $this->users();
            }
        });
    }

    private function productionLines(): void
    {
        $department = Department::where('code', 'PRD')->first();

        // Sumber tunggal pemetaan line ada di config/epindo.php agar kode ERP
        // (termasuk PHC1 untuk line PHC) konsisten dengan database induk.
        $index = 0;

        foreach (config('epindo.lines', []) as $code => $line) {
            ProductionLine::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $line['name'],
                    'erp_code' => $line['erp_code'] ?? $code,
                    'erp_aliases' => $line['aliases'] ?? [$code],
                    'description' => 'Line plating '.$code,
                    'department_id' => $department?->id,
                    'sort_order' => ++$index,
                    'is_active' => true,
                ],
            );
        }
    }

    private function kpis(): void
    {
        $departmentIds = Department::pluck('id', 'code');
        $lineIds = ProductionLine::pluck('id', 'code');

        foreach ($this->kpiCatalog() as $departmentCode => $kpis) {
            $departmentId = $departmentIds[$departmentCode] ?? null;

            if ($departmentId === null) {
                continue;
            }

            foreach ($kpis as $index => $kpi) {
                Kpi::updateOrCreate(
                    ['department_id' => $departmentId, 'code' => $kpi['code']],
                    [
                        'production_line_id' => isset($kpi['line']) ? ($lineIds[$kpi['line']] ?? null) : null,
                        'name' => $kpi['name'],
                        'description' => $kpi['desc'] ?? null,
                        'perspective' => $kpi['perspective'] ?? 'internal',
                        'unit' => $kpi['unit'],
                        'polarity' => $kpi['polarity'] ?? 'max',
                        'weight' => $kpi['weight'],
                        'default_target' => $kpi['target'],
                        'cap_percent' => 120,
                        'frequency' => 'monthly',
                        'data_source' => $kpi['source'] ?? 'manual',
                        'formula_note' => $kpi['formula'] ?? null,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    private function users(): void
    {
        $map = [
            // email, nama, role, kode divisi, kode departemen, jabatan
            ['admin@kpi.test', 'Administrator Sistem', Role::SuperAdmin, null, null, 'KPI Administrator'],
            ['direktur@kpi.test', 'Sugiono Djojo Sutikno', Role::Management, null, null, 'Direktur'],

            ['kadiv.mkt@kpi.test', 'M. Zulham', Role::DivisionHead, 'MKT-CSO', null, 'Kepala Divisi MKT & CSO'],
            ['kadiv.produksi@kpi.test', 'Sudadi', Role::DivisionHead, 'PROD', null, 'Kepala Divisi Produksi'],
            ['kadiv.msqa@kpi.test', 'Dian Kurniata', Role::DivisionHead, 'MSQA', null, 'Kepala Divisi MS-QA-QC'],
            ['kadiv.adm@kpi.test', 'Sugiyarti', Role::DivisionHead, 'ADM', null, 'Kepala Divisi Administrasi'],
            ['kadiv.hrga@kpi.test', 'Ketut', Role::DivisionHead, 'HRGA', null, 'Kepala Divisi HRD-GA (Sementara)'],
            ['kadiv.mnt@kpi.test', 'Kasmin Gurning', Role::DivisionHead, 'MNT', null, 'Kepala Divisi Maintenance'],

            ['kadep.marketing@kpi.test', 'Alvin A', Role::DepartmentHead, 'MKT-CSO', 'MKT', 'Kepala Sales & Marketing'],
            ['kadep.cso@kpi.test', 'I Ketut S', Role::DepartmentHead, 'MKT-CSO', 'CSO', 'Kepala CSO & PPIC'],
            ['kadep.plating@kpi.test', 'Joko Santoso', Role::DepartmentHead, 'PROD', 'PRD', 'Kepala Produksi Plating'],
            ['kadep.engineering@kpi.test', 'Jumari', Role::DepartmentHead, 'PROD', 'ENG', 'Kepala Engineering & Utility'],
            ['kadep.mnt@kpi.test', 'Kasmin Gurning', Role::DepartmentHead, 'MNT', 'MNT', 'Kepala Maintenance (Mesin & Jig)'],
            ['kadep.ifd@kpi.test', 'Kasmin Gurning', Role::DepartmentHead, 'MNT', 'IFD', 'Kepala Incoming, FG & Delivery'],
            ['kadep.qa@kpi.test', 'Yudik M', Role::DepartmentHead, 'MSQA', 'QA', 'Kepala QA/QC'],
            ['kadep.purchasing@kpi.test', 'Ilham', Role::DepartmentHead, 'ADM', 'PUR', 'Kepala Purchasing'],
            ['kadep.finance@kpi.test', 'Fajar SB', Role::DepartmentHead, 'ADM', 'FIN', 'Kepala Finance & Accounting'],
            ['kadep.it@kpi.test', 'Adam S', Role::DepartmentHead, 'ADM', 'IT', 'Kepala IT & Software Development'],
            ['kadep.hr@kpi.test', 'Arfi Alexa', Role::DepartmentHead, 'HRGA', 'HRD', 'Kepala HR & GA'],
            ['kadep.she@kpi.test', 'Tegar KS', Role::DepartmentHead, 'HRGA', 'SHE', 'Kepala SHE / Safety'],

            ['staff.marketing@kpi.test', 'Feri Irawan', Role::Staff, 'MKT-CSO', 'MKT', 'Account Executive'],
            ['staff.cso@kpi.test', 'Hendra S', Role::Staff, 'MKT-CSO', 'CSO', 'Staf CSO / PPIC'],
            ['staff.plating@kpi.test', 'Andi Saputra', Role::Staff, 'PROD', 'PRD', 'Supervisor Plating'],
            ['staff.engineering@kpi.test', 'Neji N', Role::Staff, 'PROD', 'ENG', 'Engineer Line & Utility'],
            ['staff.mnt@kpi.test', 'Renaldi', Role::Staff, 'MNT', 'MNT', 'Teknisi Maintenance'],
            ['staff.qa@kpi.test', 'Putri Handayani', Role::Staff, 'MSQA', 'QA', 'Inspector QA/QC'],
            ['staff.ifd@kpi.test', 'Adi Saputra', Role::Staff, 'MNT', 'IFD', 'Staf Incoming / FG / Delivery'],
            ['staff.purchasing@kpi.test', 'Defika', Role::Staff, 'ADM', 'PUR', 'Buyer'],
            ['staff.finance@kpi.test', 'Denix Ahmad', Role::Staff, 'ADM', 'FIN', 'Staf Finance'],
            ['staff.it@kpi.test', 'Adam S', Role::Staff, 'ADM', 'IT', 'Software Developer'],
            ['staff.hr@kpi.test', 'Melati Kusuma', Role::Staff, 'HRGA', 'HRD', 'Staf HR'],
            ['staff.she@kpi.test', 'Sunarso', Role::Staff, 'HRGA', 'SHE', 'Petugas SHE'],

            ['viewer@kpi.test', 'Auditor Internal', Role::Viewer, null, null, 'Internal Auditor'],
        ];

        $divisionIds = Division::pluck('id', 'code');
        $departmentIds = Department::pluck('id', 'code');

        $levelByRole = [
            Role::SuperAdmin->value => UserLevel::AdminIso,
            Role::Management->value => UserLevel::ReceiverSpk,
            Role::DivisionHead->value => UserLevel::Examiner,
            Role::DepartmentHead->value => UserLevel::Examiner,
            Role::Staff->value => UserLevel::Requester,
            Role::Viewer->value => UserLevel::Requester,
        ];
        $departments = Department::pluck('name', 'id');

        foreach ($map as [$email, $name, $role, $divisionCode, $departmentCode, $jobTitle]) {
            $departmentId = $departmentCode ? ($departmentIds[$departmentCode] ?? null) : null;

            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'role' => $role,
                    'job_title' => $jobTitle,
                    'division_id' => $divisionCode ? ($divisionIds[$divisionCode] ?? null) : null,
                    'department_id' => $departmentId,
                    'department_label' => $departmentId ? ($departments[$departmentId] ?? $jobTitle) : $jobTitle,
                    'role_title' => $jobTitle,
                    'level' => $levelByRole[$role->value] ?? UserLevel::Requester,
                    'is_active' => true,
                    'password' => Hash::make('password'),
                ],
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function divisions(): array
    {
        return [
            [
                'code' => 'MKT-CSO', 'name' => 'Divisi Marketing & CSO', 'head' => 'M. Zulham', 'sort' => 1,
                'description' => 'Pertumbuhan bisnis, penjualan, perencanaan produksi, dan layanan pelanggan.',
                'departments' => [
                    ['code' => 'MKT', 'name' => 'Sales & Marketing', 'head' => 'Alvin A', 'description' => 'Business growth & profitability.', 'sales_target_annual' => 56000000000],
                    ['code' => 'CSO', 'name' => 'CSO & PPIC', 'head' => 'I Ketut S', 'description' => 'Delivery, resource efficiency & inventory control.'],
                ],
            ],
            [
                'code' => 'PROD', 'name' => 'Divisi Produksi', 'head' => 'Sudadi', 'sort' => 2,
                'description' => 'Operational excellence, quality, safety & 5S pada 6 line produksi.',
                'departments' => [
                    ['code' => 'PRD', 'name' => 'Produksi Plating', 'head' => 'Joko Santoso', 'description' => 'PZ6, PZIR, PN1, PBR, PHC, PEN.'],
                    ['code' => 'ENG', 'name' => 'Engineering & Utility (WWTP)', 'head' => 'Jumari', 'description' => 'Reliable process, otomasi, energi, air, dan pengelolaan limbah.'],
                ],
            ],
            [
                'code' => 'MSQA', 'name' => 'Divisi MS-QA-QC', 'head' => 'Dian Kurniata', 'sort' => 3,
                'description' => 'Quality excellence, customer satisfaction, incoming & finished goods.',
                'departments' => [
                    ['code' => 'QA', 'name' => 'QA / QC', 'head' => 'Yudik M', 'description' => 'Quality assurance, inspeksi, laboratorium, dan sistem mutu.'],
                ],
            ],
            [
                'code' => 'ADM', 'name' => 'Divisi Administrasi', 'head' => 'Sugiyarti', 'sort' => 4,
                'description' => 'Purchasing, finance & accounting, invoice, dan IT.',
                'departments' => [
                    ['code' => 'PUR', 'name' => 'Purchasing / Procurement', 'head' => 'Ilham', 'description' => 'Cost reduction, supply chain stability & risk management.'],
                    ['code' => 'FIN', 'name' => 'Finance & Accounting', 'head' => 'Fajar SB', 'description' => 'Financial control, profitability & risk management.'],
                    ['code' => 'IT', 'name' => 'IT & Software Development', 'head' => 'Adam S', 'description' => 'Digitalisasi, integrasi data, dan keandalan sistem.'],
                ],
            ],
            [
                'code' => 'HRGA', 'name' => 'Divisi HRD & GA', 'head' => 'Ketut', 'sort' => 5,
                'description' => 'People development, culture building, safety & workplace management.',
                'departments' => [
                    ['code' => 'HRD', 'name' => 'HR & GA', 'head' => 'Arfi Alexa', 'description' => 'Training, appraisal, engagement, dan fasilitas umum.'],
                    ['code' => 'SHE', 'name' => 'SHE / Safety', 'head' => 'Tegar KS', 'description' => 'Safety foundation & risk prevention.'],
                ],
            ],
            [
                'code' => 'MNT', 'name' => 'Divisi Maintenance', 'head' => 'Kasmin Gurning', 'sort' => 6,
                'description' => 'Keandalan mesin, jig, dan pengelolaan incoming, finished goods, serta delivery.',
                'departments' => [
                    ['code' => 'MNT', 'name' => 'Maintenance (Mesin & Jig)', 'head' => 'Kasmin Gurning', 'description' => 'Perawatan mesin, jig, dan utilitas produksi.'],
                    ['code' => 'IFD', 'name' => 'Incoming, FG & Delivery', 'head' => 'Kasmin Gurning', 'description' => 'Penerimaan barang customer, trial produksi, pengiriman, dan retur.'],
                ],
            ],
        ];
    }

    /**
     * Katalog KPI per departemen. Bobot setiap departemen = 100%.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function kpiCatalog(): array
    {
        $lineKpis = [];
        $lineTargets = [
            'PZ6' => 475,
            'PZIR' => 118,
            'PN1' => 165,
            'PBR' => 1000,
            'PHC' => 25,
            'PEN' => 144,
        ];

        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $code) {
            $lineKpis[] = [
                'code' => 'PRD-'.$code,
                'name' => 'Produktivitas Line '.$code,
                'unit' => 'dm²/man-hour',
                'polarity' => 'max',
                'weight' => 5.5,
                'target' => $lineTargets[$code],
                'perspective' => 'internal',
                'source' => 'erp',
                'line' => $code,
                'formula' => 'Produktivitas OPAC line '.$code.' (aktual vs target DM²/MH)',
            ];
        }

        return [
            'MKT' => [
                ['code' => 'MKT-01', 'name' => 'Pertumbuhan Penjualan vs Target', 'unit' => '%', 'weight' => 20, 'target' => 100, 'perspective' => 'financial', 'source' => 'erp', 'formula' => 'Nilai invoice / target sales periode x 100'],
                ['code' => 'MKT-02', 'name' => 'Perolehan Customer Baru', 'unit' => 'customer', 'weight' => 15, 'target' => 4, 'perspective' => 'customer', 'formula' => 'Jumlah customer baru aktif tahun berjalan'],
                ['code' => 'MKT-03', 'name' => 'Akurasi Sales Forecast', 'unit' => '%', 'weight' => 15, 'target' => 90, 'perspective' => 'customer', 'formula' => '1 - |forecast - aktual| / aktual x 100'],
                ['code' => 'MKT-04', 'name' => 'Konversi Quotation', 'unit' => '%', 'weight' => 15, 'target' => 35, 'perspective' => 'customer', 'formula' => 'Quotation menjadi PO / total quotation x 100'],
                ['code' => 'MKT-05', 'name' => 'Review Profitabilitas Customer/Part', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Customer/part dengan margin rendah yang direview / total x 100'],
                ['code' => 'MKT-06', 'name' => 'Realisasi Customer Visit', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'customer', 'formula' => 'Visit terlaksana / rencana visit x 100'],
                ['code' => 'MKT-07', 'name' => 'Customer Satisfaction Index (CSI)', 'unit' => '%', 'weight' => 10, 'target' => 90, 'perspective' => 'customer', 'formula' => 'Skor kepuasan pelanggan hasil survei'],
                ['code' => 'MKT-08', 'name' => 'Keselarasan Sales Plan vs Kapasitas', 'unit' => '%', 'weight' => 5, 'target' => 95, 'perspective' => 'internal', 'formula' => 'Sales plan yang sesuai kapasitas / total sales plan x 100'],
            ],

            'CSO' => [
                ['code' => 'CSO-01', 'name' => 'On-Time Delivery (OTD)', 'unit' => '%', 'weight' => 20, 'target' => 98, 'perspective' => 'customer', 'source' => 'erp', 'formula' => 'Rata-rata persentase delivery CSO periode'],
                ['code' => 'CSO-02', 'name' => 'Planning Compliance', 'unit' => '%', 'weight' => 15, 'target' => 95, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Rata-rata pencapaian plan produksi CSO'],
                ['code' => 'CSO-03', 'name' => 'Inventory Accuracy', 'unit' => '%', 'weight' => 15, 'target' => 98, 'perspective' => 'internal', 'formula' => 'Selisih stock opname / total stok x 100'],
                ['code' => 'CSO-04', 'name' => 'WIP Level vs Target', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Nilai WIP / target WIP x 100'],
                ['code' => 'CSO-05', 'name' => 'Slow Moving & Obsolete Inventory', 'unit' => '%', 'weight' => 10, 'target' => 2, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Nilai slow moving / total inventory x 100'],
                ['code' => 'CSO-06', 'name' => 'Line Stoppage karena Material', 'unit' => 'kejadian', 'weight' => 10, 'target' => 0, 'polarity' => 'min', 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Jumlah line stop yang dapat dicegah'],
                ['code' => 'CSO-07', 'name' => 'Schedule Stability (Plan Changes)', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Perubahan jadwal / total job x 100'],
                ['code' => 'CSO-08', 'name' => 'Monitoring Backlog & Shortage', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Laporan backlog/shortage tepat waktu / total laporan x 100'],
            ],

            'PRD' => [
                ['code' => 'PRD-01', 'name' => 'Overall Equipment Effectiveness (OEE)', 'unit' => '%', 'weight' => 8, 'target' => 85, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Availability x Performance x Quality'],
                ['code' => 'PRD-02', 'name' => 'Efisiensi Loading & Utilisasi Mesin', 'unit' => '%', 'weight' => 7, 'target' => 85, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'DMH realisasi / DMH line x 100'],
                ['code' => 'PRD-03', 'name' => 'Internal Reject Rate', 'unit' => 'dm²', 'weight' => 9, 'target' => 7262, 'polarity' => 'min', 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Total NG internal seluruh line (dm²) dari inspeksi ERP'],
                ['code' => 'PRD-04', 'name' => 'Customer Claim', 'unit' => 'ppm', 'weight' => 7, 'target' => 2000, 'polarity' => 'min', 'perspective' => 'customer', 'source' => 'erp', 'formula' => 'Akumulasi Customer Claim dari laporan QC ERP (project_epindo)'],
                ['code' => 'PRD-05', 'name' => 'Kepatuhan Parameter Proses & SOP', 'unit' => '%', 'weight' => 7, 'target' => 100, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Proses kritis sesuai parameter / total proses kritis x 100'],
                ['code' => 'PRD-06', 'name' => 'Konsumsi Kimia per m²', 'unit' => 'kg/m²', 'weight' => 7, 'target' => 0.85, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Pemakaian chemical / luas permukaan diproses'],
                ['code' => 'PRD-07', 'name' => 'Pencapaian Produktivitas OPAC', 'unit' => '%', 'weight' => 7, 'target' => 100, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Rata-rata (aktual / target produktivitas OPAC) seluruh line x 100'],
                ['code' => 'PRD-08', 'name' => 'Skor 5S Area Produksi', 'unit' => 'skor', 'weight' => 5, 'target' => 90, 'perspective' => 'learning', 'formula' => 'Audit 5S area produksi'],
                ['code' => 'PRD-09', 'name' => 'Safety Talk & Closure Unsafe Condition', 'unit' => '%', 'weight' => 5, 'target' => 95, 'perspective' => 'learning', 'formula' => 'Temuan unsafe yang ditutup / total temuan x 100'],
                ['code' => 'PRD-10', 'name' => 'Aktivitas QCC per Area', 'unit' => 'aktivitas', 'weight' => 5, 'target' => 1, 'perspective' => 'learning', 'formula' => 'Jumlah improvement/QCC aktif'],
                ...$lineKpis,
            ],

            'ENG' => [
                ['code' => 'ENG-01', 'name' => 'Equipment & Facility Readiness', 'unit' => '%', 'weight' => 15, 'target' => 100, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Equipment siap pakai / total equipment x 100'],
                ['code' => 'ENG-02', 'name' => 'Konsumsi Air Proses', 'unit' => 'm³', 'weight' => 15, 'target' => 4000, 'polarity' => 'min', 'perspective' => 'financial', 'source' => 'erp', 'formula' => 'Total pemakaian air periode (ERP)'],
                ['code' => 'ENG-03', 'name' => 'Konsumsi Listrik Proses', 'unit' => 'kWh', 'weight' => 10, 'target' => 120000, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Pemakaian listrik produksi per periode'],
                ['code' => 'ENG-04', 'name' => 'Efisiensi Konsumsi Kimia', 'unit' => '%', 'weight' => 10, 'target' => 10, 'perspective' => 'financial', 'formula' => 'Penurunan usage per unit output vs baseline x 100'],
                ['code' => 'ENG-05', 'name' => 'Kepatuhan Baku Mutu Limbah Cair', 'unit' => '%', 'weight' => 15, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Parameter memenuhi baku mutu / total parameter x 100'],
                ['code' => 'ENG-06', 'name' => 'Kepatuhan Pengelolaan Limbah B3', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Manifest & penyimpanan B3 sesuai regulasi'],
                ['code' => 'ENG-07', 'name' => 'PM Compliance WWTP', 'unit' => '%', 'weight' => 10, 'target' => 95, 'perspective' => 'internal', 'formula' => 'PM terlaksana / PM terjadwal x 100'],
                ['code' => 'ENG-08', 'name' => 'Environmental Audit Sesuai Jadwal', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Audit terlaksana / audit terjadwal x 100'],
                ['code' => 'ENG-09', 'name' => 'Environmental Awareness Training', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'learning', 'formula' => 'Training terlaksana / rencana x 100'],
                ['code' => 'ENG-10', 'name' => 'Reuse/Recovery Feasibility Study', 'unit' => 'studi', 'weight' => 5, 'target' => 1, 'perspective' => 'learning', 'formula' => 'Jumlah studi kelayakan reuse/recovery'],
            ],

            'MNT' => [
                ['code' => 'MNT-01', 'name' => 'Preventive Maintenance Completion', 'unit' => '%', 'weight' => 20, 'target' => 95, 'perspective' => 'internal', 'formula' => 'PM selesai / PM terjadwal x 100'],
                ['code' => 'MNT-02', 'name' => 'Breakdown Hours Reduction', 'unit' => 'jam', 'weight' => 15, 'target' => 20, 'polarity' => 'min', 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Penurunan breakdown hour vs baseline'],
                ['code' => 'MNT-03', 'name' => 'MTTR Mesin Kritis', 'unit' => 'jam', 'weight' => 15, 'target' => 4, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Total downtime / jumlah breakdown'],
                ['code' => 'MNT-04', 'name' => 'MTBF Mesin Kritis', 'unit' => 'jam', 'weight' => 15, 'target' => 320, 'perspective' => 'internal', 'formula' => 'Total operating time / jumlah breakdown'],
                ['code' => 'MNT-05', 'name' => 'Identifikasi Critical Equipment', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Critical machine teridentifikasi / total mesin x 100'],
                ['code' => 'MNT-06', 'name' => 'Ketersediaan Critical Spare Part', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Critical spare tersedia / total critical spare x 100'],
                ['code' => 'MNT-07', 'name' => 'Maintenance Cost vs Budget', 'unit' => '%', 'weight' => 10, 'target' => 100, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Realisasi biaya maintenance / budget x 100'],
                ['code' => 'MNT-08', 'name' => 'Energy Saving Improvement', 'unit' => 'kWh/unit', 'weight' => 5, 'target' => 0.9, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Konsumsi energi per unit output'],
            ],

            'QA' => [
                ['code' => 'QA-01', 'name' => 'Reduksi Quality Outflow', 'unit' => '%', 'weight' => 20, 'target' => 50, 'perspective' => 'customer', 'formula' => 'Penurunan defect lolos ke customer vs baseline x 100'],
                ['code' => 'QA-02', 'name' => 'Internal Reject & Rework Rate', 'unit' => '%', 'weight' => 15, 'target' => 2, 'polarity' => 'min', 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Part reject + rework / total inspeksi x 100'],
                ['code' => 'QA-03', 'name' => 'CTQ Monitoring Compliance', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'CTQ termonitor / total CTQ x 100'],
                ['code' => 'QA-04', 'name' => 'Layered Process Audit Compliance', 'unit' => '%', 'weight' => 10, 'target' => 95, 'perspective' => 'internal', 'formula' => 'Audit terlaksana / jadwal audit x 100'],
                ['code' => 'QA-05', 'name' => 'RCA & Corrective Action Closure', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'RCA/CA selesai / total defect berulang x 100'],
                ['code' => 'QA-06', 'name' => 'Effectiveness Verification', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Corrective action terverifikasi efektif / total CA x 100'],
                ['code' => 'QA-07', 'name' => 'Customer Complaint (PPM)', 'unit' => 'PPM', 'weight' => 10, 'target' => 5000, 'polarity' => 'min', 'perspective' => 'customer', 'source' => 'erp', 'formula' => 'Rata-rata claim PPM periode (ERP QC)'],
                ['code' => 'QA-08', 'name' => 'ISO 9001 Major Nonconformity', 'unit' => 'temuan', 'weight' => 5, 'target' => 0, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Jumlah temuan major audit internal/eksternal'],
                ['code' => 'QA-09', 'name' => 'Customer Satisfaction Index (CSI)', 'unit' => '%', 'weight' => 5, 'target' => 90, 'perspective' => 'customer', 'formula' => 'Skor kepuasan pelanggan hasil survei'],
                ['code' => 'QA-10', 'name' => 'Aktivitas QCC & Problem Solving', 'unit' => 'aktivitas', 'weight' => 5, 'target' => 2, 'perspective' => 'learning', 'formula' => 'Jumlah QCC aktif / problem solving selesai'],
            ],

            'IFD' => [
                ['code' => 'IFD-01', 'name' => 'On-Time Delivery (OTD)', 'unit' => '%', 'weight' => 25, 'target' => 98, 'perspective' => 'customer', 'source' => 'erp', 'formula' => 'Rata-rata persentase delivery ke customer tepat waktu'],
                ['code' => 'IFD-02', 'name' => 'Akurasi Penerimaan Raw Material', 'unit' => '%', 'weight' => 20, 'target' => 99, 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Penerimaan sesuai dokumen / total penerimaan x 100'],
                ['code' => 'IFD-03', 'name' => 'Part Return Handling', 'unit' => '%', 'weight' => 20, 'target' => 2, 'polarity' => 'min', 'perspective' => 'customer', 'formula' => 'Jumlah part return dari customer / total part dikirim x 100'],
                ['code' => 'IFD-04', 'name' => 'Inventory Accuracy', 'unit' => '%', 'weight' => 15, 'target' => 98, 'perspective' => 'internal', 'formula' => 'Selisih stock opname / total stok x 100'],
                ['code' => 'IFD-05', 'name' => 'WIP Level vs Target', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Nilai WIP / target WIP x 100'],
                ['code' => 'IFD-06', 'name' => 'Line Stoppage karena Material', 'unit' => 'kejadian', 'weight' => 10, 'target' => 0, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Jumlah line stop yang dapat dicegah'],
            ],

            'PUR' => [
                ['code' => 'PUR-01', 'name' => 'Chemical Cost Saving', 'unit' => 'Rp juta', 'weight' => 20, 'target' => 120, 'perspective' => 'financial', 'formula' => 'Realisasi saving pembelian chemical'],
                ['code' => 'PUR-02', 'name' => 'On-Time Delivery Supplier', 'unit' => '%', 'weight' => 15, 'target' => 95, 'perspective' => 'internal', 'formula' => 'PO datang tepat waktu / total PO x 100'],
                ['code' => 'PUR-03', 'name' => 'Evaluasi Supplier Utama', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Supplier dievaluasi / total supplier utama x 100'],
                ['code' => 'PUR-04', 'name' => 'Supplier Defect Rate', 'unit' => '%', 'weight' => 10, 'target' => 2, 'polarity' => 'min', 'perspective' => 'internal', 'source' => 'erp', 'formula' => 'Jumlah NG incoming subcon / qty diterima x 100'],
                ['code' => 'PUR-05', 'name' => 'Alternative Supplier Chemical Kritis', 'unit' => 'supplier', 'weight' => 10, 'target' => 2, 'perspective' => 'internal', 'formula' => 'Jumlah supplier alternatif untuk material kritis'],
                ['code' => 'PUR-06', 'name' => 'Monitoring Harga Material & FX', 'unit' => 'kali', 'weight' => 10, 'target' => 12, 'perspective' => 'financial', 'formula' => 'Frekuensi review harga material impor/FX per tahun'],
                ['code' => 'PUR-07', 'name' => 'Reduksi Excess Inventory', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Nilai excess inventory / total inventory x 100'],
                ['code' => 'PUR-08', 'name' => 'Supplier Audit Sesuai Jadwal', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Audit terlaksana / audit terjadwal x 100'],
                ['code' => 'PUR-09', 'name' => 'Cost Analysis per Chemical', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Chemical dianalisis cost/usage / total chemical x 100'],
            ],

            'FIN' => [
                ['code' => 'FIN-01', 'name' => 'Budget vs Actual Variance', 'unit' => '%', 'weight' => 20, 'target' => 3, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => '|Aktual - budget| / budget x 100'],
                ['code' => 'FIN-02', 'name' => 'Days Sales Outstanding (DSO)', 'unit' => 'hari', 'weight' => 15, 'target' => 45, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'Piutang / penjualan x jumlah hari'],
                ['code' => 'FIN-03', 'name' => 'Overdue AR', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'financial', 'formula' => 'AR jatuh tempo > 90 hari / total AR x 100'],
                ['code' => 'FIN-04', 'name' => 'Cash Flow Forecast Accuracy', 'unit' => '%', 'weight' => 10, 'target' => 90, 'perspective' => 'financial', 'formula' => '1 - |forecast - aktual| / aktual x 100'],
                ['code' => 'FIN-05', 'name' => 'Analisis Struktur Biaya Bulanan', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Laporan struktur biaya selesai / jadwal x 100'],
                ['code' => 'FIN-06', 'name' => 'Profitability Analysis Customer/Part', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Customer/part dianalisis / total x 100'],
                ['code' => 'FIN-07', 'name' => 'Monthly Financial Report On-Time', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Laporan selesai sesuai jadwal / total laporan x 100'],
                ['code' => 'FIN-08', 'name' => 'Verifikasi Cost Reduction', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Saving terverifikasi Finance / total klaim saving x 100'],
                ['code' => 'FIN-09', 'name' => 'Review ROI/Payback Capex', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'financial', 'formula' => 'Capex melalui analisis ROI/payback / total capex x 100'],
            ],

            'IT' => [
                ['code' => 'IT-01', 'name' => 'System Uptime', 'unit' => '%', 'weight' => 25, 'target' => 99.5, 'perspective' => 'internal', 'formula' => 'Waktu sistem tersedia / total waktu x 100'],
                ['code' => 'IT-02', 'name' => 'Digitalization Project Delivery', 'unit' => '%', 'weight' => 20, 'target' => 90, 'perspective' => 'internal', 'formula' => 'Proyek selesai tepat waktu / total proyek x 100'],
                ['code' => 'IT-03', 'name' => 'Akurasi Data & Sinkronisasi Integrasi', 'unit' => '%', 'weight' => 20, 'target' => 99, 'perspective' => 'internal', 'formula' => 'Sinkronisasi sukses / total sinkronisasi x 100'],
                ['code' => 'IT-04', 'name' => 'Insiden Keamanan Siber', 'unit' => 'kejadian', 'weight' => 15, 'target' => 0, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Jumlah insiden keamanan yang terdeteksi'],
                ['code' => 'IT-05', 'name' => 'User Support SLA', 'unit' => '%', 'weight' => 10, 'target' => 95, 'perspective' => 'internal', 'formula' => 'Tiket selesai sesuai SLA / total tiket x 100'],
                ['code' => 'IT-06', 'name' => 'Process Automation Implemented', 'unit' => 'proyek', 'weight' => 10, 'target' => 2, 'perspective' => 'learning', 'formula' => 'Jumlah otomasi proses yang diimplementasikan'],
            ],

            'HRD' => [
                ['code' => 'HRD-01', 'name' => 'Realisasi Annual Training Program', 'unit' => '%', 'weight' => 15, 'target' => 95, 'perspective' => 'learning', 'formula' => 'Training terlaksana / rencana training x 100'],
                ['code' => 'HRD-02', 'name' => 'Penyusunan TNA per Departemen', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'learning', 'formula' => 'Departemen dengan TNA / total departemen x 100'],
                ['code' => 'HRD-03', 'name' => 'Skill Matrix Coverage', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'learning', 'formula' => 'Operator/leader memiliki skill matrix / total x 100'],
                ['code' => 'HRD-04', 'name' => 'Employee Appraisal Completion', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Karyawan dinilai / total karyawan x 100'],
                ['code' => 'HRD-05', 'name' => 'Absenteeism', 'unit' => '%', 'weight' => 15, 'target' => 3, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Hari tidak hadir / total hari kerja x 100'],
                ['code' => 'HRD-06', 'name' => 'Employee Turnover', 'unit' => '%', 'weight' => 10, 'target' => 5, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Karyawan keluar / rata-rata karyawan x 100'],
                ['code' => 'HRD-07', 'name' => 'Employee Engagement Score', 'unit' => 'skor', 'weight' => 10, 'target' => 85, 'perspective' => 'learning', 'formula' => 'Skor survei engagement karyawan'],
                ['code' => 'HRD-08', 'name' => 'Hiring Lead Time', 'unit' => 'hari', 'weight' => 10, 'target' => 30, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Rata-rata waktu pengisian posisi kosong'],
                ['code' => 'HRD-09', 'name' => '5S Culture Score', 'unit' => 'skor', 'weight' => 5, 'target' => 90, 'perspective' => 'learning', 'formula' => 'Audit 5S area umum & kantor'],
                ['code' => 'HRD-10', 'name' => 'Perbaikan Fasilitas Kesejahteraan', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Fasilitas prioritas selesai / total prioritas x 100'],
            ],

            'SHE' => [
                ['code' => 'SHE-01', 'name' => 'LTIFR', 'unit' => 'kasus/1jt jam', 'weight' => 20, 'target' => 0.5, 'polarity' => 'min', 'perspective' => 'internal', 'formula' => 'Lost time injury x 1.000.000 / total jam kerja'],
                ['code' => 'SHE-02', 'name' => 'Safety Patrol Compliance', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Patroli terlaksana / jadwal x 100'],
                ['code' => 'SHE-03', 'name' => 'HIRADC Update Coverage', 'unit' => '%', 'weight' => 15, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Area/aktivitas berisiko memiliki HIRADC / total x 100'],
                ['code' => 'SHE-04', 'name' => 'Kepatuhan Penggunaan APD', 'unit' => '%', 'weight' => 15, 'target' => 98, 'perspective' => 'internal', 'formula' => 'Kepatuhan APD hasil observasi'],
                ['code' => 'SHE-05', 'name' => 'Closure Unsafe Condition/Action', 'unit' => '%', 'weight' => 15, 'target' => 95, 'perspective' => 'internal', 'formula' => 'Temuan ditutup / total temuan x 100'],
                ['code' => 'SHE-06', 'name' => 'Emergency Drill', 'unit' => 'kali', 'weight' => 5, 'target' => 2, 'perspective' => 'internal', 'formula' => 'Jumlah drill darurat per tahun'],
                ['code' => 'SHE-07', 'name' => 'Incident Investigation', 'unit' => '%', 'weight' => 10, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Insiden diinvestigasi / total insiden x 100'],
                ['code' => 'SHE-08', 'name' => 'Near Miss Reporting', 'unit' => 'laporan', 'weight' => 5, 'target' => 12, 'perspective' => 'learning', 'formula' => 'Jumlah laporan near miss'],
                ['code' => 'SHE-09', 'name' => 'Chemical Handling Safety Review', 'unit' => '%', 'weight' => 5, 'target' => 100, 'perspective' => 'internal', 'formula' => 'Chemical kritis direview / total chemical kritis x 100'],
            ],
        ];
    }
}
