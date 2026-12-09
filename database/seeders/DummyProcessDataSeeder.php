<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\ProductionLine;
use App\Models\ProductionTrial;
use App\Models\SuratJalan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DummyProcessDataSeeder extends Seeder
{
    public function run(): void
    {
        // Hapus data dummy lama (idempotent)
        PartReturn::where('barcode', 'like', 'DUMMY-%')->delete();
        SuratJalan::where('barcode', 'like', 'DUMMY-%')->delete();
        ProductionTrial::where('barcode', 'like', 'DUMMY-%')->delete();
        Part::where('code', 'like', 'DUMMY-%')->delete();

        $mkt = Department::where('code', 'MKT')->first();
        $ifd = Department::where('code', 'IFD')->first();
        $prd = Department::where('code', 'PRD')->first();
        $qa = Department::where('code', 'QA')->first();

        $staffIFD = User::where('email', 'staff.ifd@kpi.test')->first();
        $staffQA = User::where('email', 'staff.qa@kpi.test')->first();
        $staffPlating = User::where('email', 'staff.plating@kpi.test')->first();
        $userAdmin = User::where('email', 'admin@kpi.test')->first();

        $lines = ProductionLine::all()->keyBy('code');

        echo '=== MEMBUAT DATA DUMMY PROSES ==='.PHP_EOL;

        // ========== 1. PARTS (master part) ==========
        $partsData = [
            ['code' => 'DUMMY-P001', 'name' => 'Sepatu Plating Nikel', 'dm2' => 150.0000, 'status' => 'continue', 'trial' => '2025-10-01', 'regular' => '2025-11-01'],
            ['code' => 'DUMMY-P002', 'name' => 'Krak Plating Emas', 'dm2' => 200.0000, 'status' => 'continue', 'trial' => '2025-08-15', 'regular' => '2025-09-01'],
            ['code' => 'DUMMY-P003', 'name' => 'Kunci Plating Perak', 'dm2' => 80.0000, 'status' => 'trial', 'trial' => '2026-02-01', 'regular' => null],
            ['code' => 'DUMMY-P004', 'name' => 'Kran Plating Chrome', 'dm2' => 300.0000, 'status' => 'continue', 'trial' => '2025-06-01', 'regular' => '2025-07-01'],
            ['code' => 'DUMMY-P005', 'name' => 'Pipa Plating Tembaga', 'dm2' => 120.0000, 'status' => 'discontinue', 'trial' => '2025-01-01', 'regular' => '2025-02-01', 'disc' => '2026-01-01'],
        ];

        $createdParts = [];
        foreach ($partsData as $pd) {
            $part = Part::updateOrCreate(
                ['code' => $pd['code']],
                [
                    'name' => $pd['name'],
                    'customer_id' => null,
                    'customer_part_code' => 'CUST-'.$pd['code'],
                    'dm2_per_unit' => $pd['dm2'],
                    'status' => $pd['status'],
                    'trial_date' => $pd['trial'],
                    'regular_date' => $pd['regular'],
                    'discontinue_date' => $pd['disc'] ?? null,
                    'discontinue_reason' => ($pd['disc'] ?? null) ? 'Tidak ada order selama 6 bulan' : null,
                    'discontinued_by' => ($mkt && $mkt->head_name) ? User::where('email', 'kadep.marketing@kpi.test')->first()?->id : 1,
                    'months_inactive' => $pd['status'] === 'discontinue' ? 7 : 0,
                    'is_active' => true,
                ]
            );
            $createdParts[$pd['code']] = $part;
            echo "  Part: {$part->code} - {$part->name} ({$part->status})".PHP_EOL;
        }

        // ========== 2. PRODUCTION TRIALS ==========
        $trialsData = [
            ['number' => 'DUMMY-T001', 'part' => 'DUMMY-P001', 'line' => 'PZ6', 'date' => '2025-10-01', 'qcpc' => 'passed', 'dm2' => 750.0000],
            ['number' => 'DUMMY-T002', 'part' => 'DUMMY-P002', 'line' => 'PZIR', 'date' => '2025-08-15', 'qcpc' => 'passed', 'dm2' => 1000.0000],
            ['number' => 'DUMMY-T003', 'part' => 'DUMMY-P003', 'line' => 'PN1', 'date' => '2026-02-01', 'qcpc' => 'pending', 'dm2' => 400.0000],
            ['number' => 'DUMMY-T004', 'part' => 'DUMMY-P004', 'line' => 'PBR', 'date' => '2025-06-01', 'qcpc' => 'passed', 'dm2' => 1500.0000],
            ['number' => 'DUMMY-T005', 'part' => 'DUMMY-P005', 'line' => 'PHC', 'date' => '2025-01-01', 'qcpc' => 'failed', 'dm2' => 600.0000],
        ];

        $createdTrials = [];
        foreach ($trialsData as $td) {
            $trial = ProductionTrial::updateOrCreate(
                ['barcode' => 'DUMMY-'.$td['number'].'-BC'],
                [
                    'number' => $td['number'],
                    'part_id' => $createdParts[$td['part']]->id,
                    'customer_id' => null,
                    'production_line_id' => $lines[$td['line']]->id,
                    'trial_date' => $td['date'],
                    'barcode' => 'DUMMY-'.$td['number'].'-BC',
                    'qcpc_status' => $td['qcpc'],
                    'quantity_dm2' => $td['dm2'],
                    'notes' => 'Trial produksi '.$createdParts[$td['part']]->name,
                    'created_by' => $staffPlating?->id ?? 1,
                ]
            );
            $createdTrials[$td['number']] = $trial;
            echo "  Trial: {$trial->number} - {$td['line']} - QCPC: {$td['qcpc']}".PHP_EOL;
        }

        // ========== 3. SURAT JALANS ==========
        $sjsData = [
            ['number' => 'DUMMY-SJ001', 'trial' => 'DUMMY-T001', 'part' => 'DUMMY-P001', 'date' => '2025-11-05', 'status' => 'invoiced', 'dm2' => 3000.0000, 'units' => 20.00],
            ['number' => 'DUMMY-SJ002', 'trial' => 'DUMMY-T002', 'part' => 'DUMMY-P002', 'date' => '2025-09-10', 'status' => 'invoiced', 'dm2' => 4000.0000, 'units' => 20.00],
            ['number' => 'DUMMY-SJ003', 'trial' => 'DUMMY-T004', 'part' => 'DUMMY-P004', 'date' => '2025-07-15', 'status' => 'invoiced', 'dm2' => 9000.0000, 'units' => 30.00],
            ['number' => 'DUMMY-SJ004', 'trial' => 'DUMMY-T001', 'part' => 'DUMMY-P001', 'date' => '2026-01-10', 'status' => 'sent', 'dm2' => 4500.0000, 'units' => 30.00],
            ['number' => 'DUMMY-SJ005', 'trial' => 'DUMMY-T002', 'part' => 'DUMMY-P002', 'date' => '2026-01-20', 'status' => 'sent', 'dm2' => 5000.0000, 'units' => 25.00],
            ['number' => 'DUMMY-SJ006', 'trial' => 'DUMMY-T004', 'part' => 'DUMMY-P004', 'date' => '2026-02-01', 'status' => 'draft', 'dm2' => 6000.0000, 'units' => 20.00],
        ];

        $createdSJs = [];
        foreach ($sjsData as $sd) {
            $sj = SuratJalan::updateOrCreate(
                ['barcode' => 'DUMMY-'.$sd['number'].'-BC'],
                [
                    'number' => $sd['number'],
                    'date' => $sd['date'],
                    'part_id' => $createdParts[$sd['part']]->id,
                    'customer_id' => null,
                    'quantity_dm2' => $sd['dm2'],
                    'quantity_units' => $sd['units'],
                    'barcode' => 'DUMMY-'.$sd['number'].'-BC',
                    'status' => $sd['status'],
                    'returned_date' => $sd['status'] === 'invoiced' ? $sd['date'] : null,
                    'created_by' => $staffIFD?->id ?? 1,
                    'production_trial_id' => $createdTrials[$sd['trial']]->id,
                ]
            );
            $createdSJs[$sd['number']] = $sj;
            echo "  Surat Jalan: {$sj->number} - Status: {$sd['status']} - DM2: {$sd['dm2']}".PHP_EOL;
        }

        // ========== 4. PART RETURNS ==========
        $returnsData = [
            ['sj' => 'DUMMY-SJ001', 'part' => 'DUMMY-P001', 'date' => '2025-11-12', 'dm2' => 150.0000, 'units' => 1.00, 'ng' => 'coating', 'desc' => 'Kerat coating tidak rata', 'status' => 'reworked'],
            ['sj' => 'DUMMY-SJ002', 'part' => 'DUMMY-P002', 'date' => '2025-09-17', 'dm2' => 200.0000, 'units' => 1.00, 'ng' => 'thickness', 'desc' => 'Ketebalan plating kurang', 'status' => 'credited'],
            ['sj' => 'DUMMY-SJ003', 'part' => 'DUMMY-P004', 'date' => '2025-07-22', 'dm2' => 300.0000, 'units' => 1.00, 'ng' => 'appearance', 'desc' => 'Permukaan tidak merata', 'status' => 'scrapped'],
            ['sj' => 'DUMMY-SJ004', 'part' => 'DUMMY-P001', 'date' => '2026-01-17', 'dm2' => 100.0000, 'units' => 0.50, 'ng' => 'coating', 'desc' => 'Kerat tipis pada sudut', 'status' => 'received'],
            ['sj' => 'DUMMY-SJ005', 'part' => 'DUMMY-P002', 'date' => '2026-01-27', 'dm2' => 50.0000, 'units' => 0.25, 'ng' => 'adhesion', 'desc' => 'Plating mudah longsor', 'status' => 'received'],
        ];

        foreach ($returnsData as $rd) {
            $pr = PartReturn::updateOrCreate(
                ['barcode' => 'DUMMY-PR'.str_replace('DUMMY-SJ', '', $rd['sj']).'-BC'],
                [
                    'surat_jalan_id' => $createdSJs[$rd['sj']]->id,
                    'part_id' => $createdParts[$rd['part']]->id,
                    'return_date' => $rd['date'],
                    'quantity_dm2' => $rd['dm2'],
                    'quantity_units' => $rd['units'],
                    'barcode' => 'DUMMY-PR'.str_replace('DUMMY-SJ', '', $rd['sj']).'-BC',
                    'ng_type' => $rd['ng'],
                    'ng_description' => $rd['desc'],
                    'status' => $rd['status'],
                    'received_by' => $staffIFD?->id ?? 1,
                    'inspected_by' => $staffQA?->id ?? 1,
                    'inspected_date' => $rd['status'] !== 'received' ? $rd['date'] : null,
                ]
            );
            echo "  Part Return: {$pr->barcode} - NG: {$rd['ng']} - Status: {$rd['status']}".PHP_EOL;
        }

        // ========== 5. KPI ACTUALS (untuk dashboard menampilkan hasil) ==========
        echo PHP_EOL.'=== MEMBUAT DATA DUMMY KPI ACTUALS ==='.PHP_EOL;

        $periods = KpiPeriod::where('year', 2026)->whereIn('month', [10, 11, 12])->get()->keyBy('month');
        $kpis = Kpi::where('is_active', true)->get();

        $actualCount = 0;
        foreach ($periods as $month => $period) {
            foreach ($kpis as $kpi) {
                // Skip jika sudah ada actual
                if ($kpi->actuals()->where('kpi_period_id', $period->id)->exists()) {
                    continue;
                }

                // Buat nilai dummy berdasarkan polarity dan target
                $target = $kpi->targetFor($period) ?? $kpi->default_target ?? 100;
                $achievement = rand(80, 120) / 100; // 80%-120% achievement
                $actualValue = $target * $achievement;

                // Untuk polarity min, nilai lebih rendah lebih baik
                if ($kpi->polarity->value === 'min') {
                    $actualValue = $target * (rand(50, 100) / 100);
                }

                // Status: Okt-Des open, jadi beberapa approved, draft, submitted
                $statuses = ['draft', 'submitted', 'approved'];
                $status = $statuses[array_rand($statuses)];

                $submittedBy = null;
                $submittedAt = null;
                $reviewedBy = null;
                $reviewedAt = null;

                if ($status === 'submitted' || $status === 'approved') {
                    $submittedBy = $userAdmin?->id ?? 1;
                    $submittedAt = Carbon::parse($period->year.'-'.$period->month.'-15');
                }
                if ($status === 'approved') {
                    $reviewedBy = $userAdmin?->id ?? 1;
                    $reviewedAt = Carbon::parse($period->year.'-'.$period->month.'-20');
                }

                KpiActual::create([
                    'kpi_id' => $kpi->id,
                    'kpi_period_id' => $period->id,
                    'actual_value' => round($actualValue, 2),
                    'note' => 'Data dummy untuk tampilan awal',
                    'source' => 'manual',
                    'status' => $status,
                    'submitted_by' => $submittedBy,
                    'submitted_at' => $submittedAt,
                    'reviewed_by' => $reviewedBy,
                    'reviewed_at' => $reviewedAt,
                    'review_note' => null,
                ]);
                $actualCount++;
            }
        }

        echo "  KPI Actuals dibuat: $actualCount".PHP_EOL;

        echo PHP_EOL.'=== DATA DUMMY SELESAI ==='.PHP_EOL;
        echo '  Parts: '.Part::where('code', 'like', 'DUMMY-%')->count().PHP_EOL;
        echo '  Production Trials: '.ProductionTrial::where('barcode', 'like', 'DUMMY-%')->count().PHP_EOL;
        echo '  Surat Jalans: '.SuratJalan::where('barcode', 'like', 'DUMMY-%')->count().PHP_EOL;
        echo '  Part Returns: '.PartReturn::where('barcode', 'like', 'DUMMY-%')->count().PHP_EOL;
        echo '  KPI Actuals: '.KpiActual::count().PHP_EOL;
    }
}
