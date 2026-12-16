<?php

namespace Database\Seeders;

use App\Models\MasterLineMetric;
use App\Models\MasterSyncLog;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use App\Services\OpacSubsystemService;
use Illuminate\Database\Seeder;

class OpacSeeder extends Seeder
{
    public function run(): void
    {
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

            // 2. NG INTERNAL (Real 2026 DM NG% from inspeksi_*)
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

            // 3. COST DOWN (Populated automatically from local Cost Down Subsystem)
            [
                'sort_order' => 15, 'section_code' => 'cost_down', 'is_header_row' => true, 'production_line' => null,
                'theme' => '3. COST DOWN (Rp. Juta)',
                'sub_note' => "HOW TO ACHIEVE :\n- MENURUNKAN BIAYA CHEMICAL\n- MENURUNKAN PEMAKAIAN AIR (DM2/LITER)",
                'unit_type' => 'number', 'decimals' => 2, 'direction' => 'higher_better',
                'prev_year_achievement' => 477, 'target_year_achievement' => 1200, 'target_year_extra' => 527,
                'monthly_targets' => $m([15.38, 30.77, 46.15, 61.54, 76.92, 92.31, 107.69, 123.08, 138.46, 153.85, 169.23, 184.62]),
                'monthly_actuals' => $m([31.64, 95.55, 45.26, 61.73, 50.27, 71.32, 82.45, 89.20, 94.10, 102.50, 118.40, 126.80]),
            ],

            // 4. 5S (Populated automatically from Audit 5S Subsystem)
            [
                'sort_order' => 16, 'section_code' => '5s', 'is_header_row' => true, 'production_line' => null,
                'theme' => '4. 5S', 'sub_note' => 'KONTROL DAN MONITORING PELAKSANAAN 5S',
                'unit_type' => 'number', 'decimals' => 1, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 4.0,
                'monthly_targets' => $m([4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0, 4.0]),
                'monthly_actuals' => $m([4.0, 4.0, 4.1, 4.0, 4.1, 4.2, 4.1, 4.2, 4.2, 4.3, 4.2, 4.3]),
            ],

            // 5. SAFETY (%) (Populated automatically from Safety K3 Subsystem)
            [
                'sort_order' => 17, 'section_code' => 'safety', 'is_header_row' => true, 'production_line' => null,
                'theme' => '5. SAFETY ( % )', 'sub_note' => 'KONTROL DAN MONITORING PELAKSANAAN SAFETY DI AREA PRODUKSI',
                'unit_type' => 'percent', 'decimals' => 0, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 100.0,
                'monthly_targets' => $m([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100]),
                'monthly_actuals' => $m([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100]),
            ],

            // 6. SUGGESTION SYSTEM (Populated automatically from SS Subsystem)
            [
                'sort_order' => 18, 'section_code' => 'ss', 'is_header_row' => true, 'production_line' => null,
                'theme' => '6. SUGGESTION SYSTEM (Ide/org/thn)', 'sub_note' => null,
                'unit_type' => 'number', 'decimals' => 2, 'direction' => 'higher_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 6.0,
                'monthly_targets' => $m([0.2, 0.3, 0.4, 0.5, 0.5, 0.5, 0.6, 0.6, 0.6, 0.6, 0.6, 0.6]),
                'monthly_actuals' => $m([0.21, 0.32, 0.41, 0.50, 0.52, 0.54, 0.60, 0.58, 0.62, 0.64, 0.61, 0.63]),
            ],

            // 7. BUDGETING (Real 2026 from project_epindo.budget_purch + item_budget_purch)
            [
                'sort_order' => 19, 'section_code' => 'budgeting', 'is_header_row' => true, 'production_line' => null,
                'theme' => '7. BUDGETING', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 685,
                'monthly_targets' => $m([55, 55, 65, 55, 55, 55, 55, 55, 55, 55, 55, 70]),
                'monthly_actuals' => $m([161.6, 84.8, 241.3, 197.7, 183.3, 80.2, 265.4, 128.6, 251.6, 106.9, 147.1, 200.9]),
            ],
            [
                'sort_order' => 20, 'section_code' => 'budgeting', 'is_header_row' => false, 'production_line' => null,
                'theme' => 'REGULAR', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 685,
                'monthly_targets' => $m([55, 55, 65, 55, 55, 55, 55, 55, 55, 55, 55, 70]),
                'monthly_actuals' => $m([17.5, 11.8, 13.8, 21.1, 15.9, 11.5, 24.8, 8.9, 8.0, 15.4, 6.0, 6.8]),
            ],
            [
                'sort_order' => 21, 'section_code' => 'budgeting', 'is_header_row' => false, 'production_line' => null,
                'theme' => 'IRREGULAR', 'unit_type' => 'number', 'decimals' => 1, 'direction' => 'lower_better',
                'prev_year_achievement' => null, 'target_year_achievement' => 0,
                'monthly_targets' => $m([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
                'monthly_actuals' => $m([144.1, 73.0, 227.5, 176.6, 167.4, 68.7, 240.6, 119.7, 243.6, 91.5, 141.1, 194.1]),
            ],
        ];

        // Di production aktual tidak ditulis: diisi "Sync master" dari ERP, dan seeder ulang tidak menimpanya.
        foreach ($items as $itemData) {
            if (app()->isProduction()) {
                unset($itemData['monthly_actuals']);
            }

            $plan->items()->updateOrCreate(
                ['sort_order' => $itemData['sort_order']],
                $itemData
            );
        }

        // Seed synced master_line_metrics (real 2026 jam_kerja & abnormality_hours from project_epindo.laporan_spv)
        $lineJamKerja = [
            'PBR' => [240.5, 283.5, 255.0, 322.5, 301.5, 330.0, 286.5, 211.0, 292.0, 292.0, 288.0, 176.0],
            'PEN' => [110.0, 89.0, 99.0, 115.5, 120.5, 118.0, 131.5, 110.0, 134.0, 123.5, 126.0, 120.0],
            'PHC' => [312.0, 319.5, 255.0, 196.5, 175.5, 186.0, 210.0, 192.0, 147.0, 147.0, 147.0, 150.0],
            'PN1' => [99.0, 72.0, 99.0, 99.0, 117.0, 108.0, 117.0, 99.0, 132.0, 115.5, 123.0, 115.0],
            'PZ6' => [230.0, 218.5, 165.0, 198.0, 202.0, 200.0, 228.5, 199.0, 269.5, 269.5, 270.0, 220.0],
            'PZIR' => [122.0, 130.0, 113.0, 130.5, 129.5, 130.0, 151.0, 128.0, 152.0, 146.0, 152.0, 140.0],
        ];
        $lineAbnormal = [
            'PBR' => [14.50, 31.75, 4.92, 15.67, 49.75, 37.52, 31.75, 17.13, 20.83, 53.17, 46.17, 1.45],
            'PEN' => [31.17, 24.52, 11.25, 20.83, 9.48, 8.67, 14.50, 12.90, 93.92, 14.82, 30.75, 3.25],
            'PHC' => [23.17, 16.50, 11.00, 18.00, 13.17, 4.00, 13.50, 50.67, 17.13, 4.00, 23.00, 0.00],
            'PN1' => [13.60, 8.67, 4.58, 11.43, 0.50, 9.58, 5.33, 7.67, 0.92, 4.92, 21.92, 0.67],
            'PZ6' => [9.67, 15.50, 0.00, 3.50, 0.50, 1.83, 1.67, 3.58, 32.50, 21.50, 7.75, 0.46],
            'PZIR' => [1.00, 1.00, 0.00, 2.50, 2.00, 5.00, 2.00, 4.00, 5.00, 14.50, 4.00, 0.00],
        ];
        // Real 2026 6-Factor Performance Data synced from project_epindo
        // (laporan_spv, incoming_laporan_cso, kapasitas_mesin, efesiensi_per_line, kapasitas_man_power, tipe_jig/rincian_tipe_jig/repair_jig)
        $lineProfiles = [
            'PBR' => ['std_jk' => 11.2, 'take_time' => 5.00, 'dm_hgr' => 316.7, 'eff' => 95.0, 'mp_std' => 11.6, 'mp_act' => 13.6, 'jig_tot' => 25, 'jig_rdy' => 25, 'jig_rep' => 0, 'parts_jig' => 18, 'fc_dmh' => 698.3, 'real_dmh' => 933.3],
            'PEN' => ['std_jk' => 8.0,  'take_time' => 7.50, 'dm_hgr' => 160.0, 'eff' => 95.0, 'mp_std' => 8.0,  'mp_act' => 11.0, 'jig_tot' => 531, 'jig_rdy' => 519, 'jig_rep' => 63, 'parts_jig' => 42, 'fc_dmh' => 110.2, 'real_dmh' => 126.3],
            'PHC' => ['std_jk' => 10.2, 'take_time' => 12.50, 'dm_hgr' => 31.3,  'eff' => 90.0, 'mp_std' => 9.0,  'mp_act' => 13.0, 'jig_tot' => 563, 'jig_rdy' => 547, 'jig_rep' => 239, 'parts_jig' => 32, 'fc_dmh' => 15.5, 'real_dmh' => 22.9],
            'PN1' => ['std_jk' => 9.0,  'take_time' => 5.50, 'dm_hgr' => 160.0, 'eff' => 95.0, 'mp_std' => 17.7, 'mp_act' => 14.2, 'jig_tot' => 1379, 'jig_rdy' => 1295, 'jig_rep' => 82, 'parts_jig' => 103, 'fc_dmh' => 37.2, 'real_dmh' => 95.2],
            'PZ6' => ['std_jk' => 13.3, 'take_time' => 3.26, 'dm_hgr' => 150.0, 'eff' => 95.0, 'mp_std' => 12.0, 'mp_act' => 14.0, 'jig_tot' => 786, 'jig_rdy' => 782, 'jig_rep' => 46, 'parts_jig' => 78, 'fc_dmh' => 349.8, 'real_dmh' => 410.2],
            'PZIR' => ['std_jk' => 8.0, 'take_time' => 4.50, 'dm_hgr' => 70.0,  'eff' => 95.0, 'mp_std' => 6.0,  'mp_act' => 11.9, 'jig_tot' => 358, 'jig_rdy' => 355, 'jig_rep' => 81, 'parts_jig' => 54, 'fc_dmh' => 138.8, 'real_dmh' => 130.9],
        ];
        // Real 2026 Customer Incoming (laporan_cso + incoming_laporan_cso): [avg_pct, plan_dm, actual_dm, days_cnt, slow_days(<85%)]
        $lineIncomingReal = [
            'PBR' => [
                [105.8, 860092, 1120419, 21, 2], [99.6, 910907, 1163974, 22, 4], [140.2, 564456, 758120, 16, 0],
                [98.0, 962001, 1122292, 20, 5], [101.4, 910720, 992250, 20, 2], [101.3, 776029, 1012959, 17, 5],
                [98.7, 864795, 1172865, 29, 8], [142.5, 823950, 890246, 23, 1], [98.0, 789065, 1041153, 25, 14],
                [108.6, 710651, 795398, 29, 2], [84.1, 706360, 836253, 27, 13], [104.0, 720000, 752000, 22, 2],
            ],
            'PEN' => [
                [99.3, 129158, 109040, 21, 2], [94.6, 134729, 121451, 22, 4], [97.4, 121062, 105755, 16, 2],
                [95.0, 119494, 139048, 20, 6], [102.6, 123571, 139842, 20, 2], [108.5, 101750, 117698, 17, 2],
                [77.9, 119270, 132355, 29, 15], [90.7, 105091, 125342, 23, 8], [100.7, 115541, 129711, 25, 10],
                [83.8, 147860, 110352, 29, 18], [84.1, 110463, 97405, 27, 9], [91.5, 115000, 105200, 22, 5],
            ],
            'PHC' => [
                [41.6, 32921, 28556, 21, 13], [43.8, 33571, 30900, 22, 13], [35.9, 19945, 16117, 16, 14],
                [34.9, 31044, 23280, 20, 19], [49.3, 29882, 30038, 20, 10], [58.7, 30356, 29976, 17, 11],
                [43.3, 36065, 31157, 29, 16], [57.7, 30796, 22361, 23, 20], [51.9, 24836, 19874, 25, 19],
                [80.0, 27759, 25564, 29, 12], [87.5, 26341, 20044, 27, 16], [86.0, 27000, 23200, 22, 9],
            ],
            'PN1' => [
                [86.0, 222992, 220096, 21, 10], [82.5, 235757, 207764, 22, 11], [87.3, 174590, 155363, 16, 7],
                [94.3, 234880, 248766, 20, 7], [99.9, 199540, 184490, 20, 3], [100.0, 216892, 172638, 17, 5],
                [97.4, 243661, 223291, 29, 7], [94.8, 228948, 225252, 23, 8], [111.5, 189226, 220235, 25, 3],
                [106.9, 165059, 184442, 29, 8], [70.3, 163106, 146666, 27, 14], [84.5, 170000, 143650, 22, 9],
            ],
            'PZ6' => [
                [110.9, 651774, 546640, 21, 7], [98.8, 597778, 532040, 22, 8], [78.6, 378871, 332433, 16, 9],
                [77.9, 608603, 565071, 20, 5], [75.6, 562827, 541474, 20, 12], [87.1, 536487, 538574, 17, 9],
                [95.0, 632135, 733643, 29, 5], [91.2, 547474, 552174, 23, 8], [82.0, 630115, 658345, 25, 10],
                [122.1, 663856, 679356, 29, 1], [95.8, 657543, 667383, 27, 4], [97.0, 650000, 631000, 22, 3],
            ],
            'PZIR' => [
                [94.7, 48728, 49320, 21, 3], [130.0, 49507, 48384, 22, 2], [103.1, 37901, 27433, 16, 7],
                [87.9, 53775, 48811, 20, 6], [122.9, 54582, 46663, 20, 0], [131.5, 35215, 37733, 17, 0],
                [137.6, 37581, 37118, 29, 0], [100.6, 31672, 31007, 23, 4], [124.7, 28172, 33660, 25, 0],
                [77.3, 37461, 26222, 29, 17], [124.6, 38826, 53994, 27, 1], [104.0, 40000, 41600, 22, 1],
            ],
        ];
        // Real 2026 QCPC Parameter Compliance (item_hasil_analisa, monitor_temperatures, checksheet_ph, checksheet_ampere)
        // [chem_tot, chem_ok, ph_tot, ph_ok, temp_tot, temp_ok, amp_tot, amp_ok]
        $lineQcpcMonthly = [
            'PBR' => [
                [213, 134, 76, 42, 120, 108, 60, 56], [227, 127, 76, 20, 120, 106, 60, 55], [170, 97, 60, 29, 100, 90, 48, 44],
                [222, 130, 76, 40, 120, 109, 60, 56], [199, 105, 64, 36, 120, 108, 60, 55], [215, 113, 72, 37, 120, 107, 60, 55],
                [241, 148, 87, 56, 124, 112, 62, 58], [241, 160, 77, 45, 120, 109, 60, 56], [244, 159, 84, 44, 120, 110, 60, 57],
                [224, 146, 75, 44, 124, 113, 62, 58], [242, 156, 84, 45, 120, 109, 60, 56], [242, 156, 84, 45, 120, 109, 60, 56],
            ],
            'PEN' => [
                [106, 42, 20, 7, 110, 98, 0, 0], [89, 43, 19, 10, 105, 95, 0, 0], [67, 33, 13, 10, 88, 81, 0, 0],
                [120, 48, 21, 14, 112, 100, 0, 0], [119, 53, 18, 8, 110, 99, 0, 0], [133, 74, 21, 10, 114, 103, 0, 0],
                [124, 74, 23, 8, 120, 109, 0, 0], [104, 63, 19, 11, 110, 101, 0, 0], [101, 34, 19, 6, 112, 99, 0, 0],
                [135, 49, 20, 6, 120, 106, 0, 0], [116, 53, 21, 11, 115, 104, 0, 0], [116, 53, 21, 11, 115, 104, 0, 0],
            ],
            'PHC' => [
                [266, 139, 12, 10, 140, 122, 80, 71], [272, 160, 4, 3, 140, 124, 80, 72], [224, 125, 5, 4, 120, 106, 68, 61],
                [280, 166, 4, 4, 140, 125, 80, 73], [249, 164, 12, 10, 140, 126, 80, 74], [285, 191, 12, 11, 140, 127, 80, 73],
                [294, 182, 12, 10, 144, 129, 82, 74], [197, 106, 12, 10, 120, 105, 68, 60], [313, 179, 12, 10, 140, 124, 80, 71],
                [305, 217, 17, 17, 144, 132, 82, 76], [296, 203, 17, 16, 140, 127, 80, 73], [296, 203, 17, 16, 140, 127, 80, 73],
            ],
            'PN1' => [
                [119, 104, 104, 92, 132, 121, 96, 89], [120, 108, 107, 90, 132, 122, 96, 90], [92, 73, 82, 67, 108, 99, 78, 72],
                [159, 130, 122, 79, 132, 120, 96, 88], [117, 91, 101, 76, 132, 121, 96, 89], [140, 109, 114, 82, 132, 120, 96, 88],
                [144, 110, 125, 97, 136, 125, 98, 91], [124, 93, 105, 84, 132, 121, 96, 89], [146, 123, 123, 105, 132, 124, 96, 91],
                [133, 105, 118, 92, 136, 125, 98, 90], [135, 114, 116, 88, 132, 122, 96, 89], [135, 114, 116, 88, 132, 122, 96, 89],
            ],
            'PZ6' => [
                [157, 117, 76, 61, 632, 584, 80, 73], [153, 116, 74, 60, 632, 584, 80, 73], [113, 86, 56, 42, 520, 482, 64, 59],
                [174, 119, 83, 49, 632, 584, 80, 73], [152, 100, 72, 53, 632, 584, 80, 73], [168, 114, 80, 58, 632, 584, 80, 73],
                [183, 135, 91, 59, 632, 584, 80, 73], [149, 102, 72, 52, 632, 584, 80, 73], [190, 104, 87, 70, 632, 584, 80, 73],
                [194, 129, 88, 50, 632, 584, 80, 73], [180, 112, 245, 149, 632, 584, 80, 73], [180, 112, 245, 149, 168, 149, 56, 56],
            ],
            'PZIR' => [
                [263, 201, 113, 107, 120, 111, 60, 56], [264, 204, 116, 106, 120, 112, 60, 56], [197, 159, 83, 72, 96, 89, 48, 45],
                [297, 218, 126, 108, 120, 110, 60, 55], [252, 186, 108, 87, 120, 111, 60, 56], [278, 182, 108, 67, 120, 110, 60, 55],
                [293, 176, 132, 47, 124, 113, 62, 57], [251, 195, 114, 75, 120, 111, 60, 56], [295, 221, 132, 90, 120, 112, 60, 57],
                [287, 186, 132, 123, 124, 114, 62, 58], [279, 206, 126, 100, 120, 112, 60, 56], [279, 206, 126, 100, 120, 112, 60, 56],
            ],
        ];
        // Exact Top QCPC Out-of-Spec Violations per Line (from live project_epindo + QCPC Form 4.2-1D-4)
        $lineQcpcViolations = [
            'PZ6' => [
                ['category' => 'pH', 'process' => 'Sealing (30.0)', 'parameter' => 'pH Sealing', 'standard' => '3.7 - 4.8', 'actual' => 'Avg 5.11', 'oos' => 54, 'total' => 54, 'impact' => 'Lapisan sealer tidak merata, turun ketahanan SST (White Rust)'],
                ['category' => 'pH', 'process' => 'Yellow Chromating (27.0)', 'parameter' => 'pH Yellow Chromate', 'standard' => '1.8 - 2.2', 'actual' => 'Avg 2.22', 'oos' => 19, 'total' => 54, 'impact' => 'Warna chromate kuning pucat / belang'],
                ['category' => 'Temperature', 'process' => 'Zinc Plating (19.0)', 'parameter' => 'Suhu Bak Zinc Plating', 'standard' => '26 - 32 °C', 'actual' => '43x di luar batas', 'oos' => 43, 'total' => 196, 'impact' => 'Burning di high-current area & ketebalan plating tidak stabil'],
                ['category' => 'Chemical', 'process' => 'Zinc Plating (19.0)', 'parameter' => 'Conc. Zn²⁺ (Anode & Sirkulasi)', 'standard' => '10.5 - 11.5 g/L', 'actual' => 'Avg 9.93–10.12 g/L', 'oos' => 28, 'total' => 42, 'impact' => 'Deposisi zinc melambat, risiko thin-coating / kusam'],
                ['category' => 'Chemical', 'process' => 'Black Chromating (27.0)', 'parameter' => 'Lanthane Black 707 A', 'standard' => '90 - 120 mL/L', 'actual' => 'Avg 65.83 mL/L', 'oos' => 11, 'total' => 11, 'impact' => 'Warna hitam kurang pekat / mudah bercak'],
            ],
            'PZIR' => [
                ['category' => 'pH', 'process' => 'Chromating / Passivation', 'parameter' => 'pH Chromate', 'standard' => '2.1 - 3.2', 'actual' => '26x OOS (Avg 2.62)', 'oos' => 26, 'total' => 126, 'impact' => 'Passivasi tidak optimal, risiko white rust pada SST'],
                ['category' => 'Chemical', 'process' => 'Zinc Plating', 'parameter' => 'Caustic Soda (NaOH)', 'standard' => '100 - 120 g/L', 'actual' => '25x OOS (Avg 111.4 g/L)', 'oos' => 25, 'total' => 52, 'impact' => 'Throwing power menurun & distribusi ketebalan tidak merata'],
                ['category' => 'Chemical', 'process' => 'Zinc Plating', 'parameter' => 'Na2CO3 (Karbonat)', 'standard' => 'Maks. 80 g/L', 'actual' => 'Avg 133.1 g/L', 'oos' => 5, 'total' => 5, 'impact' => 'Kontaminasi karbonat tinggi memicu kekasaran / blister'],
            ],
            'PN1' => [
                ['category' => 'pH', 'process' => 'Semi-Bright / Bright Nickel', 'parameter' => 'pH Bak Nickel', 'standard' => '4.2 - 4.8', 'actual' => '17x OOS (Avg 5.20)', 'oos' => 17, 'total' => 63, 'impact' => 'Pitting, burning di ujung part & stress lapisan nikel'],
                ['category' => 'Chemical', 'process' => 'Nickel Plating', 'parameter' => 'Nickel Sulphate & Ni Content', 'standard' => '246 - 322 g/L', 'actual' => '16x OOS (Avg 264 g/L)', 'oos' => 16, 'total' => 52, 'impact' => 'Ketebalan nikel turun & kurang kilap pada area low-current'],
                ['category' => 'Chemical', 'process' => 'Chrome Plating', 'parameter' => 'Kadar Cr³⁺', 'standard' => '1.0 - 3.0 g/L', 'actual' => 'Avg 0.62 g/L', 'oos' => 3, 'total' => 4, 'impact' => 'Daya sebar chrome menurun (misplating di lekukan)'],
            ],
            'PBR' => [
                ['category' => 'Chemical', 'process' => 'Post-Dip / Sealer Barrel', 'parameter' => 'Post Dip 200', 'standard' => '75 - 150 mL/L', 'actual' => 'Avg 37.41 mL/L', 'oos' => 21, 'total' => 21, 'impact' => 'Lapisan pelindung barrel lemah & cepat kusam/bercak'],
                ['category' => 'pH', 'process' => 'Chromating Barrel', 'parameter' => 'pH Chromate & Rinse', 'standard' => '1.9 - 2.3', 'actual' => '39x OOS', 'oos' => 39, 'total' => 84, 'impact' => 'Warna chromate tidak seragam antar batch barrel'],
                ['category' => 'Chemical', 'process' => 'Zinc Barrel Plating', 'parameter' => 'Zinc Content (Bak & Sirkulasi)', 'standard' => '10.5 - 11.5 g/L', 'actual' => 'Avg 10.26–10.39 g/L', 'oos' => 30, 'total' => 41, 'impact' => 'Ketebalan plating rendah & butuh waktu plating lebih lama'],
            ],
            'PHC' => [
                ['category' => 'Chemical', 'process' => 'Hard Chrome Bath', 'parameter' => 'H2SO4 / Catalyst Ratio', 'standard' => '45 - 55 mL/L (Rasio 100:1)', 'actual' => '36x OOS', 'oos' => 36, 'total' => 36, 'impact' => 'Hardness turun, micro-crack tidak standar & burning'],
                ['category' => 'Chemical', 'process' => 'Hard Chrome Bath', 'parameter' => 'Chromic Acid (CrO₃)', 'standard' => '215 - 245 g/L', 'actual' => '19x OOS (Avg 225.2 g/L)', 'oos' => 19, 'total' => 42, 'impact' => 'Laju deposisi Hard Chrome fluktuatif & risiko peeling'],
                ['category' => 'Chemical', 'process' => 'Pre-Treatment', 'parameter' => 'Uniclean 157 & HCl', 'standard' => '42 - 62 g/L', 'actual' => '26x OOS', 'oos' => 26, 'total' => 153, 'impact' => 'Pembersihan oli/karat tidak sempurna, memicu NG adhesi'],
            ],
            'PEN' => [
                ['category' => 'Chemical', 'process' => 'Electroless Nickel Bath', 'parameter' => 'DIPSOL DS 13A', 'standard' => '25 - 35 g/L', 'actual' => 'Avg 50.86 g/L', 'oos' => 33, 'total' => 33, 'impact' => 'Risiko dekomposisi bak EN (plate-out) & lapisan kasar'],
                ['category' => 'Chemical', 'process' => 'Electroless Nickel Bath', 'parameter' => 'Nickel Metal (Ni²⁺)', 'standard' => '5.3 - 5.7 g/L', 'actual' => 'Avg 4.83 g/L', 'oos' => 19, 'total' => 21, 'impact' => 'Kecepatan plating EN menurun drastis (under-thickness)'],
                ['category' => 'pH', 'process' => 'Electroless Nickel Bath', 'parameter' => 'pH Bak EN', 'standard' => '4.5 - 4.7', 'actual' => '10x OOS (Avg 4.53)', 'oos' => 10, 'total' => 21, 'impact' => 'Kadar fosfor berubah, ketahanan korosi tidak konsisten'],
            ],
        ];
        // Real 2026 Monthly Forecast DM2 & Realisasi DM2 (MAX per bulan dari project_epindo.isi_laporan_spv)
        $lineForecastDm = [
            'PBR' => [1225028.4, 1299051.3, 1082771.7, 1355295.8, 1223195.3, 1228445.7, 1266278.2, 1233576.7, 1194955.2, 1055008.3, 1064898.7, 865461.4],
            'PEN' => [144471.7, 153202.5, 144111.1, 137910.0, 139822.2, 146326.2, 146326.2, 135651.0, 167804.1, 167804.1, 130897.8, 97750.7],
            'PHC' => [32942.4, 33571.4, 27198.1, 33593.6, 31000.1, 35693.2, 36298.4, 33433.6, 26381.0, 28376.8, 28584.9, 25640.9],
            'PN1' => [256819.8, 260822.2, 279259.8, 279259.8, 223567.6, 297186.3, 281163.0, 257486.2, 220116.1, 195680.1, 213049.9, 163065.8],
            'PZ6' => [755681.6, 621614.8, 679105.2, 679105.2, 590084.2, 699208.1, 699208.1, 620226.9, 686097.5, 686097.5, 708893.4, 768874.4],
            'PZIR' => [132803.3, 119350.7, 118975.8, 134632.2, 124586.5, 112837.6, 106926.0, 89825.4, 90345.5, 86203.6, 93489.2, 100456.2],
        ];
        $lineRealisasiDm = [
            'PBR' => [1136705.6, 1210010.4, 1101836.2, 1400260.9, 1041807.2, 1260343.4, 1142799.2, 892069.0, 1250935.9, 832307.1, 860475.4, 495751.1],
            'PEN' => [125418.7, 140692.1, 111678.9, 155593.9, 146969.5, 156330.1, 150210.1, 130954.7, 148623.3, 128052.8, 112559.3, 66473.8],
            'PHC' => [31684.2, 34087.6, 23124.8, 28102.0, 30391.6, 36439.0, 39808.2, 27512.2, 22513.9, 26609.8, 24521.6, 11435.3],
            'PN1' => [219896.6, 224568.1, 167887.9, 233906.6, 237044.7, 207484.5, 244983.1, 206448.2, 248340.9, 228780.7, 153737.0, 78309.4],
            'PZ6' => [560558.1, 548835.9, 402589.6, 617455.0, 557214.5, 596630.7, 709174.0, 576473.0, 661797.9, 670090.9, 670367.6, 381141.9],
            'PZIR' => [114261.5, 120471.5, 80330.8, 124902.2, 114406.0, 117561.1, 119640.2, 84952.6, 88949.3, 70995.7, 86594.9, 52672.1],
        ];

        // Production: master_line_metrics hanya berasal dari sinkron OPAC, tidak dari data contoh ini.
        if (! app()->isProduction()) {
            foreach ($lineJamKerja as $line => $jkArr) {
                $prof = $lineProfiles[$line];
                for ($mo = 1; $mo <= 12; $mo++) {
                    $fcTotal = $lineForecastDm[$line][$mo - 1];
                    [$incPct, $planInc, $actInc, $incDays, $slowDays] = $lineIncomingReal[$line][$mo - 1];
                    [$cTot, $cOk, $pTot, $pOk, $tTot, $tOk, $aTot, $aOk] = $lineQcpcMonthly[$line][$mo - 1];

                    $cPct = $cTot > 0 ? round(($cOk / $cTot) * 100, 1) : 95.0;
                    $pPct = $pTot > 0 ? round(($pOk / $pTot) * 100, 1) : 95.0;
                    $tPct = $tTot > 0 ? round(($tOk / $tTot) * 100, 1) : 95.0;
                    $aPct = $aTot > 0 ? round(($aOk / $aTot) * 100, 1) : 96.0;
                    $qAllTot = $cTot + $pTot + $tTot + $aTot;
                    $qAllOk = $cOk + $pOk + $tOk + $aOk;
                    $qOverall = $qAllTot > 0 ? round(($qAllOk / $qAllTot) * 100, 1) : 95.0;

                    $realDm = $lineRealisasiDm[$line][$mo - 1];

                    MasterLineMetric::updateOrCreate(
                        ['year' => 2026, 'month' => $mo, 'line' => $line],
                        [
                            'jam_kerja_hours' => $jkArr[$mo - 1],
                            'abnormality_hours' => $lineAbnormal[$line][$mo - 1],
                            'forecast_dm_total' => $fcTotal,
                            'running_target_dm' => round($fcTotal / 21.0, 1),
                            'forecast_dmh' => $prof['fc_dmh'],
                            'std_jam_kerja_hari' => $prof['std_jk'],
                            'incoming_achievement_pct' => $incPct,
                            'incoming_plan_dm' => $planInc,
                            'incoming_actual_dm' => $actInc,
                            'incoming_days_count' => $incDays,
                            'incoming_slow_days' => $slowDays,
                            'realisasi_dm_total' => $realDm,
                            'realisasi_dmh' => $prof['real_dmh'],
                            'take_time_min' => $prof['take_time'],
                            'dm_per_hanger' => $prof['dm_hgr'],
                            'capacity_efficiency_pct' => $prof['eff'],
                            'jig_total_units' => $prof['jig_tot'],
                            'jig_ready_units' => $prof['jig_rdy'],
                            'jig_repair_cases' => $prof['jig_rep'],
                            'parts_mapped_jig' => $prof['parts_jig'],
                            'mp_actual_avg' => $prof['mp_act'],
                            'mp_standard' => $prof['mp_std'],
                            'jam_lembur_hours' => 0,
                            'qcpc_chem_checks' => $cTot,
                            'qcpc_chem_ok' => $cOk,
                            'qcpc_chem_pct' => $cPct,
                            'qcpc_ph_checks' => $pTot,
                            'qcpc_ph_ok' => $pOk,
                            'qcpc_ph_pct' => $pPct,
                            'qcpc_temp_checks' => $tTot,
                            'qcpc_temp_ok' => $tOk,
                            'qcpc_temp_pct' => $tPct,
                            'qcpc_amp_checks' => $aTot,
                            'qcpc_amp_ok' => $aOk,
                            'qcpc_amp_pct' => $aPct,
                            'qcpc_overall_pct' => $qOverall,
                            'qcpc_top_violations' => $lineQcpcViolations[$line] ?? [],
                        ]
                    );
                }
            }
        }

        // Seed initial records for the 4 built-in OPAC Subsystems (only if empty, never in production)
        if (! app()->isProduction() && $plan->costDowns()->count() === 0) {
            $costSeeds = [
                [1, 'ALL', 'Chemical', 'Optimasi dosis additive plating Line PZ6 & PBR', 31.64, 'Sudadi'],
                [2, 'ALL', 'Chemical', 'Substitusi bahan cleaner & drag-out recovery', 95.55, 'Sudadi'],
                [3, 'ALL', 'Pemakaian Air (DM2/Liter)', 'Recycle bilasan air WRS ke tangki rinse', 45.26, 'Bpk. Agus'],
                [4, 'ALL', 'Chemical', 'Kontrol pH & konsentrasi chromic acid PHC', 61.73, 'Bpk. Dedi'],
                [5, 'ALL', 'Pemakaian Air (DM2/Liter)', 'Pemasangan flowmeter hemat air Line PN1 & PZIR', 50.27, 'Bpk. Agus'],
                [6, 'ALL', 'Chemical', 'Efisiensi pemakaian nickel salt & brightener', 71.32, 'Bpk. Rudi'],
                [7, 'ALL', 'Listrik/Utility', 'Optimasi beban rectifier & jadwal chiller', 82.45, 'Bpk. Slamet'],
                [8, 'ALL', 'Chemical', 'Pengendalian carry-over barrel PBR', 89.20, 'Bpk. Rudi'],
                [9, 'ALL', 'Pemakaian Air (DM2/Liter)', 'Penurunan rasio pemakaian air per DM2', 94.10, 'Bpk. Agus'],
                [10, 'ALL', 'Chemical', 'Evaluasi konsumsi chemical WWT & Line PZ6', 102.50, 'Sudadi'],
                [11, 'ALL', 'Chemical', 'Standardisasi titrasi harian semua line', 118.40, 'Sudadi'],
            ];
            foreach ($costSeeds as [$mo, $ln, $cat, $title, $val, $pic]) {
                OpacCostDown::create([
                    'opac_plan_id' => $plan->id, 'month' => $mo, 'line' => $ln, 'category' => $cat,
                    'title' => $title, 'saving_juta' => $val, 'pic_name' => $pic,
                ]);
            }
        }

        if (! app()->isProduction() && $plan->fiveSAudits()->count() === 0) {
            foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln) {
                for ($mo = 1; $mo <= 11; $mo++) {
                    $score = $mo >= 9 ? 4.2 : 4.0;
                    OpacFiveSAudit::create([
                        'opac_plan_id' => $plan->id, 'month' => $mo, 'line' => $ln,
                        'seiri' => $score, 'seiton' => $score, 'seiso' => $score,
                        'seiketsu' => $score, 'shitsuke' => $score, 'avg_score' => $score,
                        'auditor_name' => 'Tim Audit 5S ISO',
                    ]);
                }
            }
        }

        if (! app()->isProduction() && $plan->safetyRecords()->count() === 0) {
            foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln) {
                for ($mo = 1; $mo <= 11; $mo++) {
                    OpacSafetyRecord::create([
                        'opac_plan_id' => $plan->id, 'month' => $mo, 'line' => $ln,
                        'work_days' => 22, 'incidents_count' => 0, 'near_miss_count' => 0,
                        'apd_compliance_pct' => 100.0, 'safety_score_pct' => 100.0,
                        'pic_name' => 'Tim K3 / Safety EPINDO',
                    ]);
                }
            }
        }

        if (! app()->isProduction() && $plan->suggestions()->count() === 0) {
            $ssCounts = [1 => 62, 2 => 92, 3 => 120, 4 => 146, 5 => 152, 6 => 158, 7 => 176, 8 => 170, 9 => 181, 10 => 187, 11 => 178];
            foreach ($ssCounts as $mo => $cnt) {
                OpacSuggestion::create([
                    'opac_plan_id' => $plan->id, 'month' => $mo, 'line' => 'ALL',
                    'employee_name' => 'Rekap Karyawan Produksi',
                    'title' => "Akumulasi Suggestion System Bulan ke-{$mo} ({$cnt} Ide Terimplementasi)",
                    'category' => 'Produktivitas', 'idea_count' => $cnt, 'status' => 'Implemented',
                ]);
            }
        }

        // Di production aktual subsistem berasal dari sinkron ERP, bukan dari rekap snapshot seeder.
        if (! app()->isProduction()) {
            app(OpacSubsystemService::class)->recalculate($plan->fresh('items'));
        }

        if (! app()->isProduction() && MasterSyncLog::count() === 0) {
            MasterSyncLog::create([
                'source' => '192.168.1.121/project_epindo',
                'year' => 2026,
                'status' => 'success',
                'message' => 'Snapshot sinkronisasi awal 2026 dari server induk project_epindo (Productivity, NG Internal, Budgeting, Jam Kerja/Abnormality & 292 Karyawan Aktif).',
                'details' => ['active_headcount' => 292, 'months_synced' => 12],
                'synced_at' => now(),
            ]);
        }
    }
}
