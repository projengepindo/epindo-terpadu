<?php

namespace Database\Seeders;

use App\Models\LoadingItem;
use App\Models\LoadingShift;
use Illuminate\Database\Seeder;

class LoadingShiftSeeder extends Seeder
{
    public function run(): void
    {
        if (LoadingShift::count() > 0) {
            return;
        }

        // Exact PZ6 Shifts & Loading Items mirroring live project_epindo (AHMAD SARIPUDIN 01-03 Dec 2026 + Nov shifts)
        $pz6Parts = [
            ['cus' => 'YSI', 'part' => '90387-15834 COLLAR', 'warna' => 'Black', 'mikron' => 8, 'jig' => 'JG-Z6-01', 'id_jig' => 'Z6-014', 'qty' => 139, 'luas' => 40.31, 'jam' => '11:34:02', 'planned' => true],
            ['cus' => 'CNC', 'part' => 'HINGE SEAT B65-F4726-000', 'warna' => 'Blue', 'mikron' => 8, 'jig' => 'JG-Z6-04', 'id_jig' => 'Z6-082', 'qty' => 288, 'luas' => 204.48, 'jam' => '06:56:10', 'planned' => true],
            ['cus' => 'CNC', 'part' => 'HINGE SEAT B65-F4726-000', 'warna' => 'Blue', 'mikron' => 8, 'jig' => 'JG-Z6-04', 'id_jig' => 'Z6-083', 'qty' => 288, 'luas' => 204.48, 'jam' => '07:09:58', 'planned' => true],
            ['cus' => 'IMM', 'part' => 'CLAMP HOSE B74-F1823-00', 'warna' => 'Yellow', 'mikron' => 5, 'jig' => 'JG-Z6-12', 'id_jig' => 'Z6-119', 'qty' => 144, 'luas' => 87.84, 'jam' => '10:07:07', 'planned' => true],
            ['cus' => 'IMM', 'part' => 'CLAMP HOSE B74-F1823-00', 'warna' => 'Yellow', 'mikron' => 5, 'jig' => 'JG-Z6-12', 'id_jig' => 'Z6-120', 'qty' => 144, 'luas' => 87.84, 'jam' => '10:07:07', 'planned' => true],
            ['cus' => 'CNK', 'part' => 'CLAMPER COMP A BRAKE HOSE (45156-K2VG-N300) "NIC-FC231-D"', 'warna' => 'Black', 'mikron' => 8, 'jig' => 'JG-Z6-09', 'id_jig' => 'Z6-205', 'qty' => 144, 'luas' => 85.05, 'jam' => '11:51:43', 'planned' => false],
            ['cus' => 'CNK', 'part' => 'CLAMPER COMP A BRAKE HOSE (45156-K2VG-N300) "NIC-FC231-D"', 'warna' => 'Black', 'mikron' => 8, 'jig' => 'JG-Z6-09', 'id_jig' => 'Z6-206', 'qty' => 144, 'luas' => 85.05, 'jam' => '11:51:43', 'planned' => false],
            ['cus' => 'CNC', 'part' => 'BRACKET HEAT SHIELD (A-400-140-01-40)', 'warna' => 'Yellow', 'mikron' => 5, 'jig' => 'JG-Z6-15', 'id_jig' => 'Z6-310', 'qty' => 288, 'luas' => 169.69, 'jam' => '14:00:40', 'planned' => true],
            ['cus' => 'CNC', 'part' => 'HOLDER B6H-F419A-00', 'warna' => 'Yellow', 'mikron' => 8, 'jig' => 'JG-Z6-11', 'id_jig' => 'Z6-214', 'qty' => 144, 'luas' => 74.13, 'jam' => '16:38:59', 'planned' => true],
            ['cus' => 'CNC', 'part' => 'HOLDER B6H-F419A-00', 'warna' => 'Yellow', 'mikron' => 8, 'jig' => 'JG-Z6-11', 'id_jig' => 'Z6-215', 'qty' => 144, 'luas' => 74.13, 'jam' => '16:38:59', 'planned' => false],
            ['cus' => 'CNC', 'part' => 'HINGE SEAT B65-F4726-000', 'warna' => 'Blue', 'mikron' => 8, 'jig' => 'JG-Z6-04', 'id_jig' => 'Z6-084', 'qty' => 144, 'luas' => 102.24, 'jam' => '19:36:36', 'planned' => true],
            ['cus' => 'CNC', 'part' => 'STAY IGN COIL (BLS-F194U-00)', 'warna' => 'Yellow', 'mikron' => 8, 'jig' => 'JG-Z6-18', 'id_jig' => 'Z6-402', 'qty' => 49, 'luas' => 70.65, 'jam' => '07:54:31', 'planned' => true],
        ];

        $pz6Shifts = [
            [
                'shift_code' => 'SZ202612031', 'shift_date' => '2026-12-03', 'shift_time' => '06:07:41',
                'leader_name' => 'AHMAD SARIPUDIN', 'operators_list' => 'NATIM SAEPUDIN, NURYADI, SOLIHIN',
                'jam_kerja' => 8, 'jumlah_mp' => 4, 'target_hanger' => 110, 'target_dm' => 16500.00,
                'hasil_loading_hanger' => 102, 'hasil_unloading_hanger' => 98,
                'hasil_loading_dm' => 15548.92, 'hasil_unloading_dm' => 14920.40, 'loading_mikron' => 119351.31,
                'inspeksi_total_dm' => 10176.98, 'inspeksi_ok_dm' => 10160.70, 'inspeksi_ng_dm' => 16.28, 'ng_pct' => 0.16,
                'planning_match_pct' => 68.0, 'unplanned_pct' => 32.0,
                'catatan_loading' => 'Proses berjalan, masih ada 4 hanger menunggu inspeksi final.',
                'catatan_inspeksi' => 'Inspeksi sedang berlangsung (65% selesai).',
                'catatan_planning' => 'Part rush order CNC masuk shift pagi di luar planning awal.',
                'status' => 'Belum Diinspeksi',
            ],
            [
                'shift_code' => 'SZ202612021', 'shift_date' => '2026-12-02', 'shift_time' => '07:42:56',
                'leader_name' => 'AHMAD SARIPUDIN',
                'operators_list' => 'ANDRI DARMANTO, DENI ARIPIANDI, IBROHIM, MISBAKHUDIN, MUH. IRSAD, NATIM SAEPUDIN, NURYADI, ROCHMAT PUJI WALUYO, SOLIHIN, SUPRIYADI',
                'jam_kerja' => 8, 'jumlah_mp' => 11, 'target_hanger' => 218, 'target_dm' => 29409.35,
                'hasil_loading_hanger' => 242, 'hasil_unloading_hanger' => 242,
                'hasil_loading_dm' => 34725.83, 'hasil_unloading_dm' => 34627.13, 'loading_mikron' => 255220.71,
                'inspeksi_total_dm' => 34517.62, 'inspeksi_ok_dm' => 34497.37, 'inspeksi_ng_dm' => 20.25, 'ng_pct' => 0.06,
                'planning_match_pct' => 72.0, 'unplanned_pct' => 28.0,
                'catatan_loading' => null,
                'catatan_inspeksi' => null,
                'catatan_planning' => '72% part sesuai planning CSO; 28% penyesuaian prioritas delivery CNK & CNC.',
                'status' => 'Selesai',
            ],
            [
                'shift_code' => 'SZ202612011', 'shift_date' => '2026-12-01', 'shift_time' => '06:37:30',
                'leader_name' => 'AHMAD SARIPUDIN', 'operators_list' => 'NATIM SAEPUDIN, NURYADI, SOLIHIN',
                'jam_kerja' => 8, 'jumlah_mp' => 11, 'target_hanger' => 218, 'target_dm' => 29500.00,
                'hasil_loading_hanger' => 240, 'hasil_unloading_hanger' => 240,
                'hasil_loading_dm' => 34901.46, 'hasil_unloading_dm' => 34900.99, 'loading_mikron' => 259915.03,
                'inspeksi_total_dm' => 34900.99, 'inspeksi_ok_dm' => 34883.54, 'inspeksi_ng_dm' => 17.45, 'ng_pct' => 0.05,
                'planning_match_pct' => 81.0, 'unplanned_pct' => 19.0,
                'catatan_loading' => 'Target terlampaui 110%, arus rectifier & suhu bak stabil.',
                'catatan_inspeksi' => 'NG rendah 0,05%, dominan baret ringan handling.',
                'catatan_planning' => 'Aliran material customer lancar sejak pagi.',
                'status' => 'Selesai',
            ],
            [
                'shift_code' => 'SZ202611281', 'shift_date' => '2026-11-28', 'shift_time' => '06:15:10',
                'leader_name' => 'AHMAD SARIPUDIN', 'operators_list' => 'ANDRI DARMANTO, IBROHIM, NURYADI, SOLIHIN',
                'jam_kerja' => 8, 'jumlah_mp' => 12, 'target_hanger' => 218, 'target_dm' => 29409.35,
                'hasil_loading_hanger' => 232, 'hasil_unloading_hanger' => 232,
                'hasil_loading_dm' => 32840.20, 'hasil_unloading_dm' => 32790.10, 'loading_mikron' => 241920.50,
                'inspeksi_total_dm' => 32790.10, 'inspeksi_ok_dm' => 32691.73, 'inspeksi_ng_dm' => 98.37, 'ng_pct' => 0.30,
                'planning_match_pct' => 78.0, 'unplanned_pct' => 22.0,
                'catatan_loading' => 'Cek pH Sealing naik ke 5,10 — sudah dikoordinasikan ke Lab.',
                'catatan_inspeksi' => 'NG 0,30% sesuai batas OPAC November.',
                'catatan_planning' => 'Incoming customer sesuai jadwal.',
                'status' => 'Selesai',
            ],
        ];

        foreach ($pz6Shifts as $sData) {
            $shift = LoadingShift::create(array_merge(['line' => 'PZ6'], $sData));
            $this->seedItemsForShift($shift, $pz6Parts, [
                ['warna' => 'Black', 'hgr' => 85, 'qty' => 28290, 'luas' => 11603.22, 'mikron' => 92933.27],
                ['warna' => 'Blue', 'hgr' => 14, 'qty' => 5310, 'luas' => 2720.20, 'mikron' => 19506.56],
                ['warna' => 'Yellow', 'hgr' => 143, 'qty' => 24018, 'luas' => 20402.41, 'mikron' => 142780.88],
            ]);
        }

        // Seed realistic shifts & loading items for the other 5 Production Lines (PZIR, PN1, PBR, PHC, PEN)
        $otherLines = [
            'PZIR' => [
                'prefix' => 'SIR', 'leader' => 'ENT. A', 'ops' => 'DEDI S, WAHYU, RIZKY, FARHAN',
                'target_hgr' => 110, 'target_dm' => 7700, 'colors' => ['Blue', 'Yellow', 'Black'],
                'parts' => [
                    ['cus' => 'ADM', 'part' => 'BRACKET BUMPER FR RH (52115-BZ120)', 'warna' => 'Blue', 'mikron' => 8, 'jig' => 'JG-IR-02', 'id_jig' => 'IR-018', 'qty' => 120, 'luas' => 112.40, 'jam' => '07:15:10', 'planned' => true],
                    ['cus' => 'TMM', 'part' => 'STAY RADIATOR UPPER (16533-0Y010)', 'warna' => 'Yellow', 'mikron' => 8, 'jig' => 'JG-IR-05', 'id_jig' => 'IR-041', 'qty' => 96, 'luas' => 98.60, 'jam' => '08:40:22', 'planned' => true],
                    ['cus' => 'HPM', 'part' => 'PLATE LOCK DOOR (72132-T5A-003)', 'warna' => 'Black', 'mikron' => 8, 'jig' => 'JG-IR-09', 'id_jig' => 'IR-077', 'qty' => 160, 'luas' => 84.20, 'jam' => '10:22:05', 'planned' => false],
                ],
            ],
            'PN1' => [
                'prefix' => 'SN1', 'leader' => 'BPK. HENDRA', 'ops' => 'AGUNG, SLAMET, ROHMAN, BAYU, ARIF',
                'target_hgr' => 95, 'target_dm' => 15200, 'colors' => ['Bright Nickel-Chrome', 'Semi-Bright Chrome'],
                'parts' => [
                    ['cus' => 'YMM', 'part' => 'MUFFLER COVER B65-E4718-00', 'warna' => 'Bright Nickel-Chrome', 'mikron' => 15, 'jig' => 'JG-N1-03', 'id_jig' => 'N1-112', 'qty' => 48, 'luas' => 210.50, 'jam' => '07:05:11', 'planned' => true],
                    ['cus' => 'AHM', 'part' => 'PIPE COMP EXHAUST K1A-N00', 'warna' => 'Bright Nickel-Chrome', 'mikron' => 15, 'jig' => 'JG-N1-07', 'id_jig' => 'N1-208', 'qty' => 36, 'luas' => 195.80, 'jam' => '09:18:45', 'planned' => true],
                    ['cus' => 'SZK', 'part' => 'HANDLE BAR COMP 56111-23K00', 'warna' => 'Semi-Bright Chrome', 'mikron' => 12, 'jig' => 'JG-N1-14', 'id_jig' => 'N1-330', 'qty' => 40, 'luas' => 168.00, 'jam' => '11:42:19', 'planned' => false],
                ],
            ],
            'PBR' => [
                'prefix' => 'SBR', 'leader' => 'BPK. RUDI', 'ops' => 'HERI, YUSUF, BAMBANG, TONI',
                'target_hgr' => 140, 'target_dm' => 42000, 'colors' => ['Blue Barrel', 'Yellow Barrel', 'Black Barrel'],
                'parts' => [
                    ['cus' => 'IMM', 'part' => 'BOLT FLANGE M8x25 (95701-08025)', 'warna' => 'Blue Barrel', 'mikron' => 5, 'jig' => 'BRL-01', 'id_jig' => 'B-01', 'qty' => 2400, 'luas' => 318.40, 'jam' => '06:45:12', 'planned' => true],
                    ['cus' => 'YSI', 'part' => 'NUT HEX M10 (90179-10658)', 'warna' => 'Yellow Barrel', 'mikron' => 5, 'jig' => 'BRL-04', 'id_jig' => 'B-04', 'qty' => 3200, 'luas' => 296.80, 'jam' => '08:12:30', 'planned' => true],
                    ['cus' => 'CNC', 'part' => 'WASHER SPRING M8 (92907-08100)', 'warna' => 'Black Barrel', 'mikron' => 8, 'jig' => 'BRL-09', 'id_jig' => 'B-09', 'qty' => 4500, 'luas' => 264.10, 'jam' => '10:35:04', 'planned' => false],
                ],
            ],
            'PHC' => [
                'prefix' => 'SHC', 'leader' => 'BPK. DEDI', 'ops' => 'WAWAN, EKO, HIDAYAT, FAUZI',
                'target_hgr' => 42, 'target_dm' => 1350, 'colors' => ['Hard Chrome 20µm', 'Hard Chrome 30µm'],
                'parts' => [
                    ['cus' => 'KYB', 'part' => 'PISTON ROD SHOCK ABSORBER Ø12.5', 'warna' => 'Hard Chrome 20µm', 'mikron' => 20, 'jig' => 'JG-HC-01', 'id_jig' => 'HC-012', 'qty' => 32, 'luas' => 48.60, 'jam' => '07:20:00', 'planned' => true],
                    ['cus' => 'SHW', 'part' => 'FORK PIPE FRONT SUSPENSION Ø31', 'warna' => 'Hard Chrome 30µm', 'mikron' => 30, 'jig' => 'JG-HC-04', 'id_jig' => 'HC-054', 'qty' => 16, 'luas' => 62.40, 'jam' => '09:50:15', 'planned' => true],
                    ['cus' => 'KYB', 'part' => 'SHAFT HYDRAULIC CYLINDER Ø16', 'warna' => 'Hard Chrome 20µm', 'mikron' => 20, 'jig' => 'JG-HC-08', 'id_jig' => 'HC-088', 'qty' => 24, 'luas' => 51.20, 'jam' => '13:10:40', 'planned' => false],
                ],
            ],
            'PEN' => [
                'prefix' => 'SEN', 'leader' => 'BPK. SURYO', 'ops' => 'IRFAN, NURDIN, JOKO',
                'target_hgr' => 56, 'target_dm' => 8960, 'colors' => ['Electroless Nickel Mid-P', 'Electroless Nickel High-P'],
                'parts' => [
                    ['cus' => 'DNP', 'part' => 'HOUSING SENSOR FUEL PUMP', 'warna' => 'Electroless Nickel Mid-P', 'mikron' => 10, 'jig' => 'JG-EN-02', 'id_jig' => 'EN-021', 'qty' => 80, 'luas' => 145.60, 'jam' => '07:30:18', 'planned' => true],
                    ['cus' => 'AST', 'part' => 'VALVE BODY PRECISION AL-6061', 'warna' => 'Electroless Nickel High-P', 'mikron' => 12, 'jig' => 'JG-EN-05', 'id_jig' => 'EN-049', 'qty' => 64, 'luas' => 162.80, 'jam' => '10:15:44', 'planned' => true],
                    ['cus' => 'HPM', 'part' => 'GEAR PINION COMPACT', 'warna' => 'Electroless Nickel Mid-P', 'mikron' => 10, 'jig' => 'JG-EN-07', 'id_jig' => 'EN-073', 'qty' => 100, 'luas' => 128.40, 'jam' => '13:45:10', 'planned' => false],
                ],
            ],
        ];

        $dates = [
            ['2026-12-03', '06:15:00', 'Belum Diinspeksi', 0.65, 0.72],
            ['2026-12-02', '06:30:00', 'Selesai', 1.04, 0.99],
            ['2026-11-28', '06:20:00', 'Selesai', 0.96, 0.99],
        ];

        foreach ($otherLines as $ln => $cfg) {
            foreach ($dates as $idx => [$dt, $tm, $st, $loadFactor, $inspRatio]) {
                $hgr = round($cfg['target_hgr'] * $loadFactor);
                $dm = round($cfg['target_dm'] * $loadFactor, 2);
                $inspTotal = round($dm * $inspRatio, 2);
                $ngPct = match ($ln) {
                    'PHC' => 2.15, 'PN1' => 1.24, 'PBR' => 1.18, 'PZIR' => 0.42, default => 0.12
                };
                $ngDm = round($inspTotal * ($ngPct / 100), 2);
                $planPct = $idx === 0 ? 69.0 : 79.0;

                $shift = LoadingShift::create([
                    'line' => $ln,
                    'shift_code' => $cfg['prefix'].str_replace('-', '', $dt).'1',
                    'shift_date' => $dt,
                    'shift_time' => $tm,
                    'leader_name' => $cfg['leader'],
                    'operators_list' => $cfg['ops'],
                    'jam_kerja' => 8,
                    'jumlah_mp' => 10,
                    'target_hanger' => $cfg['target_hgr'],
                    'target_dm' => $cfg['target_dm'],
                    'hasil_loading_hanger' => $hgr,
                    'hasil_unloading_hanger' => $st === 'Selesai' ? $hgr : max(1, $hgr - 4),
                    'hasil_loading_dm' => $dm,
                    'hasil_unloading_dm' => $st === 'Selesai' ? round($dm * 0.995, 2) : round($dm * 0.92, 2),
                    'loading_mikron' => round($dm * 8.4, 2),
                    'inspeksi_total_dm' => $inspTotal,
                    'inspeksi_ok_dm' => round($inspTotal - $ngDm, 2),
                    'inspeksi_ng_dm' => $ngDm,
                    'ng_pct' => $ngPct,
                    'planning_match_pct' => $planPct,
                    'unplanned_pct' => round(100 - $planPct, 1),
                    'catatan_loading' => $st === 'Belum Diinspeksi' ? 'Sebagian hanger sedang dalam proses inspeksi final QC.' : null,
                    'catatan_inspeksi' => $ngPct > 1.0 ? 'Perlu perhatian parameter bak sesuai QCPC untuk menekan NG.' : null,
                    'catatan_planning' => "Kesesuaian planning CSO {$planPct}%; sisanya penyesuaian kedatangan material customer.",
                    'status' => $st,
                ]);

                $this->seedItemsForShift($shift, $cfg['parts']);
            }
        }
    }

    private function seedItemsForShift(LoadingShift $shift, array $templates, array $extraSummary = []): void
    {
        $hangerNo = 1;
        foreach ($templates as $idx => $tpl) {
            LoadingItem::create([
                'loading_shift_id' => $shift->id,
                'line' => $shift->line,
                'material_type' => 'Raw',
                'is_planned' => (bool) ($tpl['planned'] ?? true),
                'id_hanger' => $hangerNo,
                'cus_code' => $tpl['cus'],
                'nama_part' => $tpl['part'],
                'warna' => $tpl['warna'],
                'mikron' => $tpl['mikron'],
                'tipe_jig' => $tpl['jig'] ?? '-',
                'id_tipe_jig' => $tpl['id_jig'] ?? '-',
                'no_lot' => 'LOT-'.str_replace('-', '', $shift->shift_date->format('Y-m-d')).'-'.str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                'waktu_input_loading' => $tpl['jam'],
                'qty_pcs' => $tpl['qty'],
                'luas_dm' => $tpl['luas'],
                'mikron_total' => round($tpl['luas'] * $tpl['mikron'], 2),
                'subcon' => $idx % 5 === 4 ? 'Subcon Buffing' : '-',
            ]);
            if ($idx % 2 === 1) {
                $hangerNo++;
            }
        }

        // Also seed 1 Trial & 1 Replatting item so all 5 tabs (`Raw`, `Trial`, `Replatting`, `Striping`, `Striping Buffing`) have real data!
        $first = $templates[0];
        LoadingItem::create([
            'loading_shift_id' => $shift->id,
            'line' => $shift->line,
            'material_type' => 'Trial',
            'is_planned' => true,
            'id_hanger' => $hangerNo + 1,
            'cus_code' => $first['cus'],
            'nama_part' => '[TRIAL] '.$first['part'],
            'warna' => $first['warna'],
            'mikron' => $first['mikron'],
            'tipe_jig' => $first['jig'] ?? '-',
            'id_tipe_jig' => $first['id_jig'] ?? '-',
            'no_lot' => 'TRIAL-'.$shift->shift_code,
            'waktu_input_loading' => '13:20:00',
            'qty_pcs' => 24,
            'luas_dm' => round($first['luas'] * 0.25, 2),
            'mikron_total' => round($first['luas'] * 0.25 * $first['mikron'], 2),
            'subcon' => '-',
        ]);

        LoadingItem::create([
            'loading_shift_id' => $shift->id,
            'line' => $shift->line,
            'material_type' => 'Replatting',
            'is_planned' => false,
            'id_hanger' => $hangerNo + 2,
            'cus_code' => $first['cus'],
            'nama_part' => '[REPLAT] '.$first['part'],
            'warna' => $first['warna'],
            'mikron' => $first['mikron'],
            'tipe_jig' => $first['jig'] ?? '-',
            'id_tipe_jig' => $first['id_jig'] ?? '-',
            'no_lot' => 'RPL-'.$shift->shift_code,
            'waktu_input_loading' => '14:15:00',
            'qty_pcs' => 30,
            'luas_dm' => round($first['luas'] * 0.30, 2),
            'mikron_total' => round($first['luas'] * 0.30 * $first['mikron'], 2),
            'subcon' => '-',
        ]);
    }
}
