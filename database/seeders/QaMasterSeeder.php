<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class QaMasterSeeder extends Seeder
{
    /**
     * Data grup warna per line sesuai penetapan final rencana penjadwalan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function colorGroups(): array
    {
        return [
            // Line => [grup warna => jumlah sample/hari]
            'PZ6' => [
                'Blue' => 3,
                'Yellow' => 1,
                'Black' => 1,
            ],
            'PZIR' => [
                'Blue' => 1,
                'Black' => 1,
                'Black Iron' => 1,
                'Yellow Iron' => 1,
            ],
            'PBR' => [
                'Yellow' => 1,
                'Blue' => 1,
                'Black' => 1,
                'No Chrome' => 1,
            ],
            'PEN' => [
                'Nimuden' => 1,
                'Hessonic' => 1,
                'Tanpa Warna' => 1,
            ],
        ];
    }

    public function run(): void
    {
        $now = Carbon::now();

        // ------------------------------------------------------------------
        // 1. QA Programs
        // ------------------------------------------------------------------
        $programs = [
            [
                'code' => 'sst',
                'name' => 'Salt Spray Test (SST)',
                'frequency' => 'harian',
                'rule_generate' => '1 sample per grup warna aktif per line, rotasi part round-robin dari part_all aktif (partstatus = Continue) per color1.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'cass',
                'name' => 'Cyclic Accelerated Salt Spray (CASS)',
                'frequency' => 'bulanan',
                'rule_generate' => 'Dijadwalkan pada minggu terakhir bulan; due_date = hari kerja terakhir bulan (item_hari_kerja_hrd); boleh dieksekusi lebih awal dalam minggu itu.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'thickness',
                'name' => 'Thickness Test',
                'frequency' => 'harian',
                'rule_generate' => '1 uji per line per hari kerja (awal shift).',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'kalibrasi_internal',
                'name' => 'Kalibrasi Internal',
                'frequency' => '3_6_bulan',
                'rule_generate' => 'Dari calibration_interval_months (3 atau 6 bulan) + ad-hoc abnormal.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'kalibrasi_eksternal',
                'name' => 'Kalibrasi Eksternal',
                'frequency' => 'sesuai_interval',
                'rule_generate' => 'Sertifikat lab + next_due_date.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($programs as $program) {
            DB::table('qa_programs')->insertOrIgnore($program);
        }

        $programMap = DB::table('qa_programs')->pluck('id', 'code');

        // ------------------------------------------------------------------
        // 2. QA Program Lines (assignment program ke line)
        // ------------------------------------------------------------------
        $programLines = [];

        // SST: PZ6, PZIR, PBR, PEN (PN1 & PHC hanya CASS bulanan)
        foreach (['PZ6', 'PZIR', 'PBR', 'PEN'] as $lineCode) {
            $programLines[] = [
                'qa_program_id' => $programMap['sst'],
                'line_code' => $lineCode,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // CASS: PN1, PHC (PHC1 dinormalisasi menjadi PHC)
        foreach (['PN1', 'PHC'] as $lineCode) {
            $programLines[] = [
                'qa_program_id' => $programMap['cass'],
                'line_code' => $lineCode,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Thickness: semua 6 line
        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $lineCode) {
            $programLines[] = [
                'qa_program_id' => $programMap['thickness'],
                'line_code' => $lineCode,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Kalibrasi: semua line (alat kalibrasi bisa dipakai di semua line)
        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $lineCode) {
            $programLines[] = [
                'qa_program_id' => $programMap['kalibrasi_internal'],
                'line_code' => $lineCode,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $programLines[] = [
                'qa_program_id' => $programMap['kalibrasi_eksternal'],
                'line_code' => $lineCode,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($programLines as $pl) {
            DB::table('qa_program_lines')->insertOrIgnore($pl);
        }

        // ------------------------------------------------------------------
        // 3. QA Color Groups (grup warna per line untuk SST)
        // ------------------------------------------------------------------
        $sortOrder = 0;
        foreach ($this->colorGroups() as $lineCode => $groups) {
            foreach (array_keys($groups) as $groupName) {
                DB::table('qa_color_groups')->insertOrIgnore([
                    'line_code' => $lineCode,
                    'group_name' => $groupName,
                    'is_active' => true,
                    'sort_order' => ++$sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $colorGroupMap = DB::table('qa_color_groups')
            ->get(['id', 'line_code', 'group_name'])
            ->mapWithKeys(fn ($row) => [($row->line_code ?? '') . '|' . ($row->group_name ?? '') => $row->id]);

        // ------------------------------------------------------------------
        // 4. QA Rotation Pointers (satu per program + grup warna)
        // ------------------------------------------------------------------
        $pointers = [];
        foreach ($colorGroupMap as $key => $colorGroupId) {
            [$lineCode, $groupName] = explode('|', $key, 2);

            // SST rotasi berlaku untuk program sst
            if ($lineCode !== null && $groupName !== null) {
                $pointers[] = [
                    'qa_program_id' => $programMap['sst'],
                    'qa_color_group_id' => $colorGroupId,
                    'rotation_index' => 0,
                    'last_rotated_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach ($pointers as $pointer) {
            DB::table('qa_rotation_pointers')->insertOrIgnore($pointer);
        }

        // ------------------------------------------------------------------
        // 5. QA Spec Criteria (contoh data spesifikasi per part)
        // ------------------------------------------------------------------
        // Catatan: part_id dirujuk dari part_all (DB induk ERP). Berikut adalah
        // contoh data pendamping; diisi sebenarnya oleh sinkronisasi part_all.
        DB::table('qa_spec_criteria')->insertOrIgnore([
            'part_id' => 'PART-DEMO-001',
            'sst_hours' => 96,
            'cass_hours' => null,
            'min_mikron' => 5.00,
            'max_mikron' => 15.00,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('qa_spec_criteria')->insertOrIgnore([
            'part_id' => 'PART-DEMO-002',
            'sst_hours' => 48,
            'cass_hours' => 24,
            'min_mikron' => 8.00,
            'max_mikron' => 20.00,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ------------------------------------------------------------------
        // 6. QA Calibration Tools (contoh alat kalibrasi)
        // ------------------------------------------------------------------
        $calibrationTools = [
            [
                'tool_code' => 'CAL-INT-001',
                'tool_name' => 'Salinometer SST',
                'tool_type' => 'Alat ukur konsistensi larutan asam',
                'calibration_type' => 'internal',
                'calibration_interval_months' => 3,
                'tolerance' => 0.50,
                'last_calibrated_at' => $now->copy()->subMonths(2),
                'next_due_date' => $now->copy()->addMonth(1),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'tool_code' => 'CAL-INT-002',
                'tool_name' => 'Micrometer Ketebalan',
                'tool_type' => 'Alat ukur ketebalan lapisan',
                'calibration_type' => 'internal',
                'calibration_interval_months' => 6,
                'tolerance' => 0.01,
                'last_calibrated_at' => $now->copy()->subMonths(4),
                'next_due_date' => $now->copy()->addMonths(2),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'tool_code' => 'CAL-EXT-001',
                'tool_name' => 'Oven SST Lab Eksternal',
                'tool_type' => 'Oven uji korosi',
                'calibration_type' => 'external',
                'calibration_interval_months' => 12,
                'tolerance' => 1.00,
                'last_calibrated_at' => $now->copy()->subMonths(8),
                'next_due_date' => $now->copy()->addMonths(4),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($calibrationTools as $tool) {
            DB::table('qa_calibration_tools')->insertOrIgnore($tool);
        }

        // ------------------------------------------------------------------
        // 7. QA Test Schedules & Results - Data Dummy Trial SST
        // ------------------------------------------------------------------
        $sstProgramId = $programMap['sst'] ?? null;
        $pz6BlueGroupId = $colorGroupMap['PZ6|Blue'] ?? null;
        $pz6BlackGroupId = $colorGroupMap['PZ6|Black'] ?? null;

        if ($sstProgramId) {
            $sstSchedules = [
                [
                    'qa_program_id' => $sstProgramId,
                    'line_code' => 'PZ6',
                    'qa_color_group_id' => $pz6BlueGroupId,
                    'part_id' => '45157-KOJG-N600',
                    'part_name' => 'Clamper B Brake Hose',
                    'test_date' => '2026-12-10',
                    'due_date' => '2026-12-10',
                    'status' => 'done',
                    'executed_at' => '2026-12-10 10:00:00',
                    'executed_by' => 1,
                    'notes' => 'Trial SST - Data dari form fisik SST Report',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ];

            foreach ($sstSchedules as $s) {
                $scheduleId = DB::table('qa_test_schedules')->insertGetId($s);

                // Hasil uji SST sesuai form fisik
                DB::table('qa_test_results')->insert([
                    'qa_test_schedule_id' => $scheduleId,
                    'verdict' => 'pass',
                    'white_rust_before' => false,
                    'red_rust_before' => false,
                    'actual_hours' => 240,
                    'measured_mikron' => null,
                    'min_required_mikron' => null,
                    'notes' => 'Standar 72 Hrs No White Rust, 240 Hrs No Red Rust. Final Judgement: PASSED.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
