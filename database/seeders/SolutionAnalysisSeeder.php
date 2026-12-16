<?php

namespace Database\Seeders;

use App\Models\SolutionAnalysisErpMapping;
use App\Models\SolutionAnalysisSchedule;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Seeder jadwal analisa larutan harian (FES-PLB-0-002) untuk semua line.
 *
 * Data diambil dari "Jadwal analisa harian.xlsx" (Sheet: New 2026):
 *  - I.   ALKALINE ZINC BARREL  -> PBR
 *  - II.  ELECTROLESS NICKEL    -> PEN
 *  - III. NICKEL CHROME 1       -> PN1
 *  - IV.  HARD CHROME 1         -> PHC
 *  - V.   ALKALINE ZINC RACK 6  -> PZ6
 *  - VI.  ZINC IRON-ALKALI      -> PZIR
 *
 * Kode hari: Mon=Senin, Tue=Selasa, Wed=Rabu, Thu=Kamis, Fri=Jumat, Sat=Sabtu.
 * Nilai "O" / "OO" / "OOO" / "OOOO" = jumlah parameter yang diuji pada hari itu.
 */
class SolutionAnalysisSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $schedules = $this->schedules();

        foreach ($schedules as $index => $row) {
            SolutionAnalysisSchedule::updateOrCreate(
                [
                    'line_code' => $row['line_code'],
                    'process_group' => $row['process_group'],
                    'process_name' => $row['process_name'],
                    'check_point' => $row['check_point'],
                ],
                [
                    'frequency_code' => $row['frequency_code'] ?? null,
                    'frequency_label' => $row['frequency_label'] ?? null,
                    'schedule_days' => $row['schedule_days'] ?? [],
                    'standard_ref' => $row['standard_ref'] ?? null,
                    'method' => $row['method'] ?? null,
                    'min_value' => $row['min_value'] ?? null,
                    'max_value' => $row['max_value'] ?? null,
                    'unit' => $row['unit'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        $this->seedErpMappings();
    }

    /**
     * Daftarkan pemetaan check point ke kolom tabel ERP project_epindo.
     *
     * - `item_hasil_analisa.chemical` menjadi sumber utama (is_primary = true).
     * - Check point pH juga dipetakan ke `checksheet_ph.pH`.
     */
    private function seedErpMappings(): void
    {
        $schedules = SolutionAnalysisSchedule::query()->get();

        foreach ($schedules as $schedule) {
            $checkPoint = (string) $schedule->check_point;
            $primary = $this->primaryChemical($checkPoint);
            $manual = $this->isManualCheckPoint($checkPoint);

            SolutionAnalysisErpMapping::updateOrCreate(
                [
                    'solution_analysis_schedule_id' => $schedule->id,
                    'erp_table' => 'item_hasil_analisa',
                    'erp_column' => $primary,
                ],
                [
                    'erp_line_code' => $schedule->line_code,
                    'transform_type' => 'direct',
                    'is_primary' => ! $manual,
                    'notes' => $manual
                        ? 'Check point manual / visual, tidak disinkronkan otomatis.'
                        : 'Cocokkan chemical = '.$primary.' pada hasil_analisa.',
                ]
            );

            if (stripos($checkPoint, 'ph') !== false) {
                SolutionAnalysisErpMapping::updateOrCreate(
                    [
                        'solution_analysis_schedule_id' => $schedule->id,
                        'erp_table' => 'checksheet_ph',
                        'erp_column' => 'pH',
                    ],
                    [
                        'erp_line_code' => $schedule->line_code,
                        'transform_type' => 'direct',
                        'is_primary' => false,
                        'notes' => 'Cadangan dari checksheet pH harian bila hasil lab belum tersedia.',
                    ]
                );
            }
        }
    }

    /**
     * Ambil nama chemical utama dari check point (sebelum pemisah "/").
     */
    private function primaryChemical(string $checkPoint): string
    {
        $parts = preg_split('/\s*\/\s*/', $checkPoint) ?: [];
        $primary = trim($parts[0] ?? $checkPoint);

        return $primary !== '' ? $primary : $checkPoint;
    }

    private function isManualCheckPoint(string $checkPoint): bool
    {
        $normalized = strtolower($checkPoint);

        foreach (['hullcell', 'catatan', 'visual', 'bau', 'warna'] as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function schedules(): array
    {
        $allDays = [
            'Mon' => 'O', 'Tue' => 'O', 'Wed' => 'O', 'Thu' => 'O', 'Fri' => 'O', 'Sat' => 'O',
        ];

        $monFri = [
            'Mon' => 'O', 'Tue' => 'O', 'Wed' => 'O', 'Thu' => 'O', 'Fri' => 'O',
        ];

        $tueThu = ['Tue' => 'O', 'Thu' => 'O'];

        $monWedFri = ['Mon' => 'O', 'Wed' => 'O', 'Fri' => 'O'];

        $monOnly = ['Mon' => 'O'];
        $tueOnly = ['Tue' => 'O'];
        $wedOnly = ['Wed' => 'O'];
        $thuOnly = ['Thu' => 'O'];

        $rows = [];

        // ================================================================
        // I. ALKALINE ZINC BARREL -> PBR
        // ================================================================
        $group = 'I. ALKALINE ZINC BARREL';
        $line = 'PBR';

        $rows[] = $this->row($line, $group, 'Pre-Degreasing', 'S-102', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Pre-Degreasing', 'Oil Content', $wedOnly, 'Mingguan (Wed)');
        $rows[] = $this->row($line, $group, 'Degreasing', 'S-102', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Degreasing', 'Oil Content', $wedOnly, 'Mingguan (Wed)');
        $rows[] = $this->row($line, $group, 'Pickling', 'HCl / V3', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Elektro Degreasing', 'E-202', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Zn2+ / NaOH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Na2CO3', $monOnly, 'Mingguan (Mon)');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Hullcell Test', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Activation Auto + Manual', 'HNO3', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Blue Trivalent', 'Cr3+ / Zn2+', ['Mon' => 'OO'], '2x per hari (Mon)');
        $rows[] = $this->row($line, $group, 'Blue Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Blue Trivalent', 'Fe2+', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'Cr3+ / Zn2+', ['Mon' => 'OO'], '2x per hari (Mon)');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'Fe2+', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'Cr3+ / Zn2+', ['Mon' => 'OO'], '2x per hari (Mon)');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'Fe2+', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Sealing Black', 'Point brix', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black', 'pH', $monFri, 'Harian');

        // ================================================================
        // II. ELECTROLESS NICKEL -> PEN
        // ================================================================
        $group = 'II. ELECTROLESS NICKEL';
        $line = 'PEN';

        $rows[] = $this->row($line, $group, 'Pre Degreasing', 'DS-13', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Pre Degreasing', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Degreasing 1', 'DS-13', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 1', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Degreasing 2', 'DS-13', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 2', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Polishing', 'HCl / U-501', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 3', 'DS-13', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 3', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Anodic Degreasing', 'U-291', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Pickling', 'HCl / U-501', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Activation', 'AS-30', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'EN Plating 1 (Nimuden)', 'Ni2+', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'EN Plating 1 (Nimuden)', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'EN Plating 2', 'Ni2+', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'EN Plating 2', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Stripping Jig', 'Ni2+', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Stripping Jig', 'HNO3', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Passivation', 'Ni2+', $tueThu, 'Kondisional (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Passivation', 'HNO3', $tueThu, 'Kondisional (Tue/Thu)');
        $rows[] = [
            'line_code' => $line,
            'process_group' => $group,
            'process_name' => 'Passivation',
            'check_point' => 'CATATAN',
            'schedule_days' => [],
            'notes' => 'Pasivasi dianalisa hanya jika akan dipakai untuk cuci tangki.',
        ];

        // ================================================================
        // III. NICKEL CHROME 1 -> PN1
        // ================================================================
        $group = 'III. NICKEL CHROME 1';
        $line = 'PN1';

        $rows[] = $this->row($line, $group, 'Striping Jig', 'At-Strip E-24', ['Mon' => 'O', 'Fri' => 'O'], 'Harian (Mon/Fri)');
        $rows[] = $this->row($line, $group, 'Striping Jig', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Degreasing', 'U-157', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Degreasing', 'Oil Content', $monOnly, 'Mingguan (Mon)');
        $rows[] = $this->row($line, $group, 'Anodic 1', 'U-291', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Cathodic', 'H2SO4 / V3', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Anodic 2', 'U-291', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Activation', 'H2SO4', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Semi Bright Nickel', 'Ni2+ / NiSO4 / NiCl2', ['Mon' => 'OOO', 'Wed' => 'OOO', 'Fri' => 'OOO'], '3 param (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Semi Bright Nickel', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Semi Bright Nickel', 'H3BO3', $wedOnly, 'Mingguan (Wed)');
        $rows[] = $this->row($line, $group, 'Semi Bright Nickel', 'Hullcell Test', $wedOnly, 'Mingguan (Wed)');
        $rows[] = $this->row($line, $group, 'Bright Nickel', 'Ni2+ / NiSO4 / NiCl2', ['Mon' => 'OOO', 'Tue' => 'OOO', 'Wed' => 'OOO', 'Thu' => 'OOO', 'Fri' => 'OOO'], '3 param Harian');
        $rows[] = $this->row($line, $group, 'Bright Nickel', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Bright Nickel', 'H3BO3', $wedOnly, 'Mingguan (Wed)');
        $rows[] = $this->row($line, $group, 'Bright Nickel', 'Hullcell Test', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Chrome', 'CrO3', ['Mon' => 'OO', 'Wed' => 'OO', 'Fri' => 'OO'], '2x (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Chrome', 'H2SO4', $monOnly, 'Mingguan (Mon)');
        $rows[] = $this->row($line, $group, 'Chrome', 'Cr3+', $monWedFri, 'Harian (Mon/Wed/Fri)');
        $rows[] = $this->row($line, $group, 'Chrome', 'Hullcell Test', $wedOnly, 'Mingguan (Wed)');

        // ================================================================
        // IV. HARD CHROME 1 -> PHC
        // ================================================================
        $group = 'IV. HARD CHROME 1';
        $line = 'PHC';

        $rows[] = $this->row($line, $group, 'Striping', 'HCl / V3', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Pickling 3', 'HCl / V3', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 6', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 6', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Degreasing 1', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 1', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Pickling 1', 'H2SO4 / U501', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 2', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 2', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Pickling 2', 'H2SO4 / U501', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 3', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 3', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Hot Anodic', 'U291', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Etching', 'Cr6+', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Etching', 'H2SO4', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Hard Chrome', 'Cr6+', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Hard Chrome', 'H2SO4', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Hard Chrome', 'Cr3+', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Hard Chrome', 'Hullcell Test', ['Mon' => 'O', 'Tue' => 'O', 'Thu' => 'O'], 'Harian (Mon/Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 4', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 4', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Degreasing 5', 'U-157', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing 5', 'Oil Content', $tueOnly, 'Mingguan (Tue)');

        // ================================================================
        // V. ALKALINE ZINC RACK 6 -> PZ6
        // ================================================================
        $group = 'V. ALKALINE ZINC RACK 6';
        $line = 'PZ6';

        $rows[] = $this->row($line, $group, 'Degreasing', 'S-102', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Anodic 1', 'E-202', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Pickling 1', 'HCl', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Pickling 2', 'HCl / AID41G', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Cathodic / Anodic 2', 'E-202', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Neutral', 'HCl', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Neutral', 'NaOH', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Zn2+ / NaOH', ['Mon' => 'OO', 'Tue' => 'OO', 'Wed' => 'OO', 'Thu' => 'OO', 'Fri' => 'OO'], '2x Harian');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Na2CO3', $monOnly, 'Mingguan (Mon)');
        $rows[] = $this->row($line, $group, 'Zinc Plating', 'Hullcell Test', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Activation', 'HNO3', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Blue Trivalent', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Blue Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Yellow Trivalent', 'Fe2+', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Black Trivalent', 'Fe2+', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Sealing Black', 'Point brix', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black', 'pH', $monFri, 'Harian');

        // ================================================================
        // VI. ZINC IRON-ALKALI -> PZIR
        // ================================================================
        $group = 'VI. ZINC IRON-ALKALI';
        $line = 'PZIR';

        $rows[] = $this->row($line, $group, 'Degreasing', 'S-102', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Degreasing', 'Oil Content', $tueOnly, 'Mingguan (Tue)');
        $rows[] = $this->row($line, $group, 'Pickling', 'HCl / V3', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Elektro Degreasing', 'E-201', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Neutral', 'HCl', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Neutral', 'NaOH', $tueThu, 'Harian (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Zinc Plating Alkali', 'Zn2+ / NaOH', ['Mon' => 'OO', 'Tue' => 'OO', 'Wed' => 'OO', 'Thu' => 'OO', 'Fri' => 'OO'], '2x Harian');
        $rows[] = $this->row($line, $group, 'Zinc Plating Alkali', 'Hullcell Test', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Zinc Plating Iron', 'Zn2+ / NaOH', ['Mon' => 'OO', 'Tue' => 'OO', 'Wed' => 'OO', 'Thu' => 'OO', 'Fri' => 'OO'], '2x Harian');
        $rows[] = $this->row($line, $group, 'Zinc Plating Iron', 'Na2CO3', $monOnly, 'Mingguan (Mon)');
        $rows[] = $this->row($line, $group, 'Zinc Plating Iron', 'Hullcell Test', $thuOnly, 'Mingguan (Thu)');
        $rows[] = $this->row($line, $group, 'Blue Chromate', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Yellow Chromate', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Yellow Chromate', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Black Chromate 1', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Black Chromate 1', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Black Chromate 2', 'Cr3+ / Zn2+', ['Tue' => 'OO', 'Thu' => 'OO'], '2x (Tue/Thu)');
        $rows[] = $this->row($line, $group, 'Black Chromate 2', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black 1', 'Point brix', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black 1', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black 2', 'Point brix', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Sealing Black 2', 'pH', $monFri, 'Harian');
        $rows[] = $this->row($line, $group, 'Chromate All', 'Fe2+', ['Thu' => 'OOOO'], '4x (Thu)');

        return $rows;
    }

    /**
     * @param  array<string, string>  $days
     * @return array<string, mixed>
     */
    private function row(string $line, string $group, string $process, string $checkPoint, array $days, string $label): array
    {
        $codes = array_values($days);
        $maxCount = 0;

        foreach ($codes as $code) {
            $maxCount = max($maxCount, substr_count((string) $code, 'O'));
        }

        $frequencyCode = str_repeat('O', max(1, $maxCount));

        return [
            'line_code' => $line,
            'process_group' => $group,
            'process_name' => $process,
            'check_point' => $checkPoint,
            'frequency_code' => $frequencyCode,
            'frequency_label' => $label,
            'schedule_days' => $days,
        ];
    }
}
