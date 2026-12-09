<?php

namespace Database\Seeders;

use App\Models\MasterSyncLog;
use App\Models\OpacPlan;
use App\Models\OpacItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OpacDummyTargetSeeder extends Seeder
{
    public function run(): void
    {
        // Get or create OPAC plan for 2026
        $plan = OpacPlan::updateOrCreate(
            ['year' => 2026],
            [
                'form_code' => 'Form 5.6-1D',
                'revision' => '0',
                'period_label' => 'Januari s.d. Desember 2026',
                'division' => 'Produksi',
                'page_label' => '1/1',
                'vision' => 'MENINGKATKAN KWALITAS DENGAN BIAYA YANG EFISIEN',
                'diketahui_name' => 'Sugiono Djojo Sutikno',
                'diketahui_title' => 'Direktur Utama',
                'disetujui_name' => 'Dian Kurniata',
                'disetujui_title' => 'MR',
                'diperiksa_name' => 'I Ketut Suastawa',
                'diperiksa_title' => 'Plant Manager',
                'dibuat_name' => 'Sudadi',
                'dibuat_title' => 'Kadiv Prod',
                'policy_text' => "BERPRODUKSI DENGAN\n\n1. MATERIAL STANDARD\n2. PROSES DAN TOOLS STANDARD\n3. METODE STANDARD.\n4. REVIEW AKURASI PROSES STANDARD, CHEMICAL, UTILITY.",
                'current_condition_text' => "1. MASIH DITEMUKAN RAW MATERIAL TIDAK LAYAK DI PROSES DI LINE\n2. AWAL PRODUKSI BERJALAN TANPA RECORD PARAMETER\n3. TIDAK SEMUA WI MENCAKUP WAKTU DAN KRITICAL POIN PADA LANGKAH KERJA\n4. REVIEW PROSES STANDARD DAN CHEMICAL BELUM RUTIN DIJALANKAN",
                'challenge_text' => "1. HANYA MEMPROSES RAW MATERIAL YANG LAYAK PROSES DI LINE\n2. MENJALANKAN PRODUKSI DENGAN STANDARD PROSES\n3. MENYEDIAKAN WI MENCAKUP WAKTU DAN KRITICAL POIN PADA LANGKAH KERJA\n4. REVIEW PROSES STANDARD DAN CHEMICAL DIJALANKAN PERIODIK",
                'planned_hours_per_month' => 176.00,
                'active_headcount' => 292,
                'last_synced_at' => now(),
            ]
        );

        $m = function (array $vals): array {
            $out = [];
            for ($i = 1; $i <= 12; $i++) {
                $out[(string) $i] = $vals[$i - 1] ?? null;
            }

            return $out;
        };

        // Real 2026 Monthly Actuals synced from master database `project_epindo` (192.168.1.121)
        // Productivity: laporan_spv + isi_laporan_spv | NG: inspeksi_* | Budgeting: budget_purch + item_budget_purch
        $items = [
            // Productivity items (sort_order 1-7)
            [
                'sort_order' => 1, 'section_code' => 'productivity', 'is_header_row' => true, 'production_line' => null,
                'theme' => '1. PRODUCTIVITY (DM2/MH)', 'unit_type' => 'number', 'decimals' => 2, 'direction' => 'higher_better',
                'prev_year_achievement' => 284.0, 'target_year_achievement' => 312.4,
                'monthly_targets' => $m([288.37, 292.74, 297.11, 301.48, 305.85, 310.22, 314.58, 318.95, 323.32, 327.69, 332.06, 336.43]),
                'monthly_actuals' => $m([274.50, 283.33, 325.17, 286.50, 293.50, 309.33, 296.67, 287.83, 288.17, 260.67, 270.83, 271.00]),
            ],
            [
                'sort_order' => 2, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PZ6',
                'theme' => 'PRODUCTIVITY PZ6', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 413, 'target_year_achievement' => 455,
                'monthly_targets' => $m([425, 435, 440, 445, 450, 455, 460, 465, 465, 470, 475, 475]),
                'monthly_actuals' => $m([391, 400, 406, 403, 400, 404, 428, 412, 458, 397, 411, 410]),
            ],
            [
                'sort_order' => 3, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PZIR',
                'theme' => 'PRODUCTIVITY PZIR', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 107, 'target_year_achievement' => 118,
                'monthly_targets' => $m([118, 118, 118, 118, 118, 118, 118, 118, 118, 118, 118, 118]),
                'monthly_actuals' => $m([144, 156, 171, 147, 151, 166, 162, 159, 137, 113, 131, 148]),
            ],
            [
                'sort_order' => 4, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PN1',
                'theme' => 'PRODUCTIVITY PN1', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 145, 'target_year_achievement' => 159,
                'monthly_targets' => $m([149, 149, 149, 159, 159, 159, 159, 165, 165, 165, 165, 165]),
                'monthly_actuals' => $m([126, 124, 120, 135, 130, 122, 119, 125, 135, 116, 95, 95]),
            ],
            [
                'sort_order' => 5, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PBR',
                'theme' => 'PRODUCTIVITY PBR', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 886, 'target_year_achievement' => 974,
                'monthly_targets' => $m([920, 930, 944, 950, 964, 970, 980, 990, 1000, 1050, 1050, 1000]),
                'monthly_actuals' => $m([934, 953, 982, 967, 1003, 1082, 1016, 967, 927, 893, 1051, 930]),
            ],
            [
                'sort_order' => 6, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PHC',
                'theme' => 'PRODUCTIVITY PHC', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 20, 'target_year_achievement' => 22,
                'monthly_targets' => $m([20, 20, 21, 22, 23, 24, 25, 25, 25, 25, 25, 25]),
                'monthly_actuals' => $m([21, 24, 22, 22, 28, 25, 25, 28, 23, 23, 24, 17]),
            ],
            [
                'sort_order' => 7, 'section_code' => 'productivity', 'is_header_row' => false, 'production_line' => 'PEN',
                'theme' => 'PRODUCTIVITY PEN', 'unit_type' => 'integer', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => 131, 'target_year_achievement' => 144,
                'monthly_targets' => $m([144, 144, 144, 144, 144, 144, 144, 144, 144, 144, 144, 144]),
                'monthly_actuals' => $m([131, 143, 250, 145, 149, 157, 130, 136, 149, 122, 113, 126]),
            ],

            // NG Internal items (sort_order 8-14)
            [
                'sort_order' => 8, 'section_code' => 'ng_internal', 'is_header_row' => true, 'production_line' => null,
                'theme' => '2. NG INTERNAL', 'unit_type' => 'number', 'decimals' => 3, 'direction' => 'lower_better',
                'prev_year_achievement' => 14.524, 'target_year_achievement' => 7.262,
                'monthly_targets' => $m([13.407, 12.290, 11.173, 10.056, 8.939, 7.823, 6.706, 5.589, 4.472, 3.355, 2.238, 1.121]),
                'monthly_actuals' => $m([34.555, 41.274, 28.470, 27.096, 20.599, 31.901, 24.774, 26.801, 27.347, 24.763, 16.445, 2.174]),
            ],
            [
                'sort_order' => 9, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PZ6',
                'theme' => 'NG PZ6', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 0.60, 'target_year_achievement' => 0.30,
                'monthly_targets' => $m([0.40, 0.40, 0.40, 0.40, 0.30, 0.30, 0.25, 0.20, 0.20, 0.20, 0.20, 0.20]),
                'monthly_actuals' => $m([0.28, 0.71, 0.41, 0.32, 0.49, 0.55, 0.25, 0.25, 0.22, 0.48, 0.30, 0.05]),
            ],
            [
                'sort_order' => 10, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PZIR',
                'theme' => 'NG PZIR', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 0.51, 'target_year_achievement' => 0.25,
                'monthly_targets' => $m([0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25, 0.25]),
                'monthly_actuals' => $m([2.41, 0.90, 0.87, 2.29, 1.18, 1.06, 0.10, 0.04, 0.09, 0.46, 0.77, 0.20]),
            ],
            [
                'sort_order' => 11, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PN1',
                'theme' => 'NG PN1', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 1.03, 'target_year_achievement' => 0.52,
                'monthly_targets' => $m([0.85, 0.80, 0.70, 0.70, 0.65, 0.55, 0.50, 0.45, 0.40, 0.40, 0.35, 0.35]),
                'monthly_actuals' => $m([1.68, 2.35, 1.42, 1.25, 0.81, 1.94, 1.04, 1.18, 0.87, 1.06, 1.38, 0.96]),
            ],
            [
                'sort_order' => 12, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PBR',
                'theme' => 'NG PBR', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 2.28, 'target_year_achievement' => 1.14,
                'monthly_targets' => $m([2.40, 2.20, 1.60, 1.40, 1.20, 1.00, 0.90, 0.80, 0.70, 0.60, 0.55, 0.50]),
                'monthly_actuals' => $m([2.16, 2.46, 2.06, 1.29, 1.31, 1.70, 1.53, 2.32, 1.73, 2.21, 1.14, 1.64]),
            ],
            [
                'sort_order' => 13, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PHC',
                'theme' => 'NG PHC', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 5.20, 'target_year_achievement' => 2.60,
                'monthly_targets' => $m([3.40, 3.20, 2.80, 2.70, 2.60, 2.40, 2.30, 2.20, 2.00, 2.00, 1.80, 1.80]),
                'monthly_actuals' => $m([6.39, 3.72, 3.02, 2.80, 3.21, 3.77, 4.92, 2.22, 3.50, 1.44, 2.45, 2.35]),
            ],
            [
                'sort_order' => 14, 'section_code' => 'ng_internal', 'is_header_row' => false, 'production_line' => 'PEN',
                'theme' => 'NG PEN', 'unit_type' => 'percent', 'decimals' => 2, 'direction' => 'lower_better',
                'prev_year_achievement' => 0.38, 'target_year_achievement' => 0.19,
                'monthly_targets' => $m([0.20, 0.20, 0.15, 0.15, 0.10, 0.10, 0.05, 0.05, 0.05, 0.05, 0.05, 0.05]),
                'monthly_actuals' => $m([0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.02, 0.08, 0.00, 0.36, 0.00]),
            ],

            // Cost Down item (sort_order 15)
            [
                'sort_order' => 15, 'section_code' => 'cost_down', 'is_header_row' => true, 'production_line' => null,
                'theme' => '3. COST DOWN (Rp. Juta)',
                'unit_type' => 'number', 'decimals' => 2, 'direction' => 'higher_better',
                'prev_year_achievement' => 477, 'target_year_achievement' => 1200, 'target_year_extra' => 527,
                'monthly_targets' => $m([15.38, 30.77, 46.15, 61.54, 76.92, 92.31, 107.69, 123.08, 138.46, 153.85, 169.23, 184.62]),
                'monthly_actuals' => $m([31.64, 95.55, 45.26, 61.73, 50.27, 71.32, 82.45, 89.20, 94.10, 102.50, 118.40, 126.80]),
            ],

            // 5S item (sort_order 16)
            [
                'sort_order' => 16, 'section_code' => '5s', 'is_header_row' => true,
                'theme' => '4. 5S', 'sub_note' => 'KONTROL DAN MONITORING PELAKSANAAN 5S',
                'unit_type' => 'number', 'decimals' => 1, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 4.0,
                'monthly_targets' => $m([4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0]),
                'monthly_actuals' => $m([4.0, 4.0, 4.1, 4.0, 4.1, 4.2, 4.1, 4.2, 4.2, 4.3, 4.2, 4.3]),
            ],

            // Safety item (sort_order 17)
            [
                'sort_order' => 17, 'section_code' => 'safety', 'is_header_row' => true,
                'theme' => '5. SAFETY ( % )', 'sub_note' => 'KONTROL DAN MONITORING PELAKSANAAN SAFETY DI AREA PRODUKSI',
                'unit_type' => 'percent', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 100.0,
                'monthly_targets' => $m([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100]),
                'monthly_actuals' => $m([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100]),
            ],

            // Suggestion System item (sort_order 18)
            [
                'sort_order' => 18, 'section_code' => 'ss', 'is_header_row' => true,
                'theme' => '6. SUGGESTION SYSTEM (Ide/org/thn)', 'sub_note' => null,
                'unit_type' => 'number', 'decimals' => 2, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 6.0,
                'monthly_targets' => $m([0.2, 0.3, 0.4, 0.5, 0.5, 0.5, 0.6, 0.6, 0.6, 0.6, 0.6, 0.6]),
                'monthly_actuals' => $m([0.21, 0.32, 0.41, 0.50, 0.52, 0.54, 0.60, 0.58, 0.62, 0.64, 0.61, 0.63]),
            ],

            // Budgeting items (sort_order 19-21)
            [
                'sort_order' => 19, 'section_code' => 'budgeting', 'is_header_row' => true,
                'theme' => '7. BUDGETING', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 685,
                'monthly_targets' => $m([55, 55, 65, 55, 55, 55, 55, 55, 55, 55, 55, 70]),
                'monthly_actuals' => $m([161.6, 84.8, 241.3, 197.7, 183.3, 80.2, 265.4, 128.6, 251.6, 106.9, 147.1, 200.9]),
            ],
            [
                'sort_order' => 20, 'section_code' => 'budgeting', 'is_header_row' => false,
                'theme' => 'REGULAR', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 685,
                'monthly_targets' => $m([55, 55, 65, 55, 55, 55, 55, 55, 55, 55, 55, 70]),
                'monthly_actuals' => $m([17.5, 11.8, 13.8, 21.1, 15.9, 11.5, 24.8, 8.9, 8.0, 15.4, 6.0, 6.8]),
            ],
            [
                'sort_order' => 21, 'section_code' => 'budgeting', 'is_header_row' => false,
                'theme' => 'IRREGULAR', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 0,
                'monthly_targets' => $m([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
                'monthly_actuals' => $m([144.1, 73.0, 227.5, 176.6, 167.4, 68.7, 240.6, 119.7, 243.6, 91.5, 141.1, 194.1]),
            ],

            // WI: Work Instruction Bantu Mengisi Target Tahunan OPAC per Bulan (sort_order 22)
            [
                'sort_order' => 22, 'section_code' => 'wi', 'is_header_row' => true,
                'theme' => '8. WI: Bantu Mengisi Target Tahunan',
                'unit_type' => 'text', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => null,
                'target_year_achievement' => null,
                'target_year_extra' => null,
                'monthly_targets' => [], // Bulanannya diisi manual user via form OPAC
                'monthly_actuals' => [], // Isi dari sinkronisasi ERP
                'sub_note' => "BANTUAN ISI TARGET TAHUNAN OPAC PER BULAN\n\nINSTRUCTION: Mengisi target KPI dan actual per bulan untuk tahun 2026.\n\nCara Mengisi:\n1. Buka modul OPAC pada menu dashboard\n2. Pilih divisi dan departemen yang sesuai\n3. Pilih periode (bulan) yang akan diisi target\n4. Masukkan nilai target di kolom 'Target' untuk setiap KPI\n5. Nilai actual akan otomatis terisi dari sistem ERP\n6. Simpan perubahan untuk menyinkronkan ke server induk\n\nTARGET PER BULAN (Contoh per KPI):\n- Bulan 1 (Januari): Masukkan target awal tahun\n- Bulan 2 (Februari): Adjust target berdasarkan progress Q1\n- Bulan 3 (Maret): Review target based on conditions\n- Bulan 4 (April): Set target menengah tahun\n- Bulan 5 (Mei): Fine-tune target Q2\n- Bulan 6 (Juni): Verifikasi target ke-6\n- Bulan 7 (Juli): Set target ke-7 menitengah\n- Bulan 8 (Agustus): Adjust based on Q3 progress\n- Bulan 9 (September): Review target Q3\n- Bulan 10 (Oktober): Set target akhir tahun\n- Bulan 11 (November): Fine-tune sebelum curtain\n- Bulan 12 (Desember): Target finalisasi tahunan\n\nCATATAN:\n- Target harus sesuai dengan capaian yang realistis\n- Actual diambil dari data ERP (bukan manual entry kecuali forced)\n- Jika target sudah disetujui (status Approved), tidak boleh diedit kecuali force=true\n- Setiap penyimpanan akan memicu broadcast real-time erp.data-changed\n\nSETIAP KPI ADA 12 DATA BULAN:\nSetiap KPI wajib diisi 12 bulan target dan 12 bulan actual untuk lengkapnya laporan OPAC.\nJika ada bulan yang belum diisi, sistem akan menandai dengan warn di dashboard.",
            ],
        ];

        // Upsert OPAC items cleanly so re-running seeder updates 2026 actuals from project_epindo
        // Insert semua item termasuk WI di sort_order 22
        foreach ($items as $itemData) {
            $plan->items()->updateOrCreate(
                ['sort_order' => $itemData['sort_order']],
                $itemData
            );
        }

        // Cek dan buat WI item jika belum ada (sort_order 22)
        $existingWI = OpacItem::where('opac_plan_id', $plan->id)
            ->where('sort_order', 22)
            ->first();

        if (!$existingWI) {
            OpacItem::create([
                'opac_plan_id' => $plan->id,
                'sort_order' => 22,
                'section_code' => 'wi',
                'is_header_row' => true,
                'theme' => '8. WI: Bantu Mengisi Target Tahunan',
                'unit_type' => 'text',
                'decimals' => 0,
                'direction' => 'higher_better',
                'prev_year_achievement' => null,
                'target_year_achievement' => null,
                'target_year_extra' => null,
                'monthly_targets' => [],
                'monthly_actuals' => [],
                'sub_note' => "BANTUAN ISI TARGET TAHUNAN OPAC PER BULAN\n\nINSTRUCTION: Mengisi target KPI dan actual per bulan untuk tahun 2026.\n\nCara Mengisi:\n1. Buka modul OPAC pada menu dashboard\n2. Pilih divisi dan departemen yang sesuai\n3. Pilih periode (bulan) yang akan diisi target\n4. Masukkan nilai target di kolom 'Target' untuk setiap KPI\n5. Nilai actual akan otomatis terisi dari sistem ERP\n6. Simpan perubahan untuk menyinkronkan ke server induk\n\nTARGET PER BULAN (Contoh per KPI):\n- Bulan 1 (Januari): Masukkan target awal tahun\n- Bulan 2 (Februari): Adjust target berdasarkan progress Q1\n- Bulan 3 (Maret): Review target based on conditions\n- Bulan 4 (April): Set target menengah tahun\n- Bulan 5 (Mei): Fine-tune target Q2\n- Bulan 6 (Juni): Verifikasi target ke-6\n- Bulan 7 (Juli): Set target ke-7 menitengah\n- Bulan 8 (Agustus): Adjust based on Q3 progress\n- Bulan 9 (September): Review target Q3\n- Bulan 10 (Oktober): Set target akhir tahun\n- Bulan 11 (November): Fine-tune sebelum curtain\n- Bulan 12 (Desember): Target finalisasi tahunan\n\nCATATAN:\n- Target harus sesuai dengan capaian yang realistis\n- Actual diambil dari data ERP (bukan manual entry kecuali forced)\n- Jika target sudah disetujui (status Approved), tidak boleh diedit kecuali force=true\n- Setiap penyimpanan akan memicu broadcast real-time erp.data-changed\n\nSETIAP KPI ADA 12 DATA BULAN:\nSetiap KPI wajib diisi 12 data bulan target dan 12 data bulan actual untuk lengkapnya laporan OPAC.\nJika ada bulan yang belum diisi, sistem akan menandai dengan warn di dashboard.",
            ]);
        }

        // Seed sync log if not exists
        if (!MasterSyncLog::where('source', 'dummy-opac-seeder')->exists()) {
            MasterSyncLog::create([
                'source' => 'dummy-opac-seeder',
                'year' => 2026,
                'status' => 'success',
                'message' => 'Dummy OPAC target data generated for 12 months plus WI bantu mengisi target - akan dihapus saat sync dengan ERP',
                'details' => ['months_synced' => 12, 'wi_bantu_target' => true, 'note' => 'Data dummy untuk development & testing'],
                'synced_at' => now(),
            ]);
        }

        // Recalculate local subsystems
        app(\App\Services\EpindoMasterSyncService::class)->recalculateLocalSubsystems($plan->fresh('items'));

        // Log the seeding
        \Log::info("OpacDummyTargetSeeder: Created OPAC plan {$plan->id} with {$plan->items->count()} items for 2026 (including WI bantu target)");
    }
}