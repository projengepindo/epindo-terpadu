<?php

namespace Database\Seeders;

use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Services\PreventiveMaintenanceService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;

/**
 * Default schedule Preventive Maintenance.
 *
 * Jika folder `storage/app/pm-checksheets` berisi file Excel check sheet,
 * seeder otomatis mengimpor seluruh master mesin, item cek, dan frekuensi
 * dari Excel tersebut dengan PIC default `Operator & Leader Maintenance Mesin`.
 * Jika folder kosong/tidak ada, fallback ke data demo 6 line.
 */
class PreventiveMaintenanceSeeder extends Seeder
{
    public function run(PreventiveMaintenanceService $pmService): void
    {
        $checksheetDir = storage_path('app/pm-checksheets');
        $excelFiles = is_dir($checksheetDir)
            ? array_values(array_filter(
                glob($checksheetDir.'/*.{xlsx,xls}', GLOB_BRACE) ?: [],
                fn (string $f): bool => ! str_starts_with(basename($f), '~$')
            ))
            : [];

        if ($excelFiles !== []) {
            Artisan::call('pm:import-checksheets', [
                'path' => $checksheetDir,
                '--pic' => 'Operator & Leader Maintenance Mesin',
            ]);

            if ($this->command) {
                $this->command->line(trim(Artisan::output()));
            }

            return;
        }

        $now = Carbon::now();
        $year = (int) now()->year;
        $month = (int) now()->month;
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $machineSpecs = [
            'PZ6' => [
                ['code' => 'PZ6-BAK-01', 'name' => 'Bak Zinc Plating 1', 'category' => 'Bak', 'location' => 'Area Bak 1'],
                ['code' => 'PZ6-RACK-01', 'name' => 'Rak Gantung Angkut', 'category' => 'Handling', 'location' => 'Area Rak'],
                ['code' => 'PZ6-OVEN-01', 'name' => 'Oven Pengering', 'category' => 'Utilitas', 'location' => 'Area Oven'],
            ],
            'PZIR' => [
                ['code' => 'PZIR-BAK-02', 'name' => 'Bak Chrome Trivalent', 'category' => 'Bak', 'location' => 'Area Bak 2'],
                ['code' => 'PZIR-COMPRESS-01', 'name' => 'Kompresor Udara', 'category' => 'Utilitas', 'location' => 'Area Kompresor'],
            ],
            'PN1' => [
                ['code' => 'PN1-NICKEL-01', 'name' => 'Bak Semi-Bright Nickel', 'category' => 'Bak', 'location' => 'Area Bak Nikel'],
                ['code' => 'PN1-FILTER-01', 'name' => 'Filter Pompa Nikel', 'category' => 'Pompa', 'location' => 'Area Pompa'],
            ],
            'PBR' => [
                ['code' => 'PBR-BARREL-01', 'name' => 'Barrel Plating Zink', 'category' => 'Barrel', 'location' => 'Area Barrel'],
                ['code' => 'PBR-CHILL-01', 'name' => 'Chiller Barrel', 'category' => 'Utilitas', 'location' => 'Area Chiller'],
            ],
            'PHC' => [
                ['code' => 'PHC-HARD-01', 'name' => 'Bak Hard Chrome', 'category' => 'Bak', 'location' => 'Area Bak Hard Chrome'],
                ['code' => 'PHC-BAKE-01', 'name' => 'Oven Hydrogen Baking', 'category' => 'Utilitas', 'location' => 'Area Baking'],
            ],
            'PEN' => [
                ['code' => 'PEN-NICKEL-01', 'name' => 'Bak Electroless Nickel', 'category' => 'Bak', 'location' => 'Area Bak PEN'],
                ['code' => 'PEN-PUMP-01', 'name' => 'Pompa Dosing Chemical', 'category' => 'Pompa', 'location' => 'Area Dosing'],
            ],
        ];

        $planTemplates = [
            ['name' => 'Pengecekan Pelekatan & Baut', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 1.0, 'pic' => 'Line Leader'],
            ['name' => 'Pembersihan Bak & Filter', 'frequency' => 'Bulanan', 'frequency_days' => 30, 'estimated_hours' => 3.0, 'pic' => 'Operator MTC'],
            ['name' => 'Pelumasan & Greasing', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 0.5, 'pic' => 'Operator MTC'],
            ['name' => 'Pemeriksaan Level Oli & Coolant', 'frequency' => 'Harian', 'frequency_days' => 1, 'estimated_hours' => 0.5, 'pic' => 'Operator Shift'],
            ['name' => 'Kalibrasi Instrumen & Sensor', 'frequency' => 'Triwulan', 'frequency_days' => 90, 'estimated_hours' => 2.0, 'pic' => 'Maintenance Staff'],
        ];

        $checklists = [
            'Pengecekan Pelekatan & Baut' => ['Periksa baut rak & jig', 'Cek kekencangan baut', 'Bersihkan sisa logam', 'Foto kondisi mesin'],
            'Pembersihan Bak & Filter' => ['Kosongkan bak', 'Cuci filter', 'Periksa kondisi lining bak', 'Uji konsentrasi awal'],
            'Pelumasan & Greasing' => ['Grease bearing', 'Periksa level oli', 'Bersihkan breather', 'Cek suara mesin'],
            'Pemeriksaan Level Oli & Coolant' => ['Cek level oli', 'Cek level coolant', 'Cek kebocoran', 'Catat pembacaan gauge'],
            'Kalibrasi Instrumen & Sensor' => ['Kalibrasi sensor suhu', 'Kalibrasi amperemeter', 'Verifikasi reading', 'Simpan sertifikat kalibrasi'],
        ];

        $findingsPool = [
            'Baut pelekatan rak mulai longgar, perlu dikencangkan.',
            'Level oli turun, perlu penambahan oli hidraulik.',
            'Filter bak tersumbat ringan, throughput menurun.',
            'Sensor suhu penyimpangan 1,5 °C dari setting.',
            'Grease bearing sudah discolor, indikasi keausan.',
            'Kabel pompa dosing terkelupas pada sambungan.',
        ];

        $executorNames = ['Ahmad Saputra', 'Dedi Kurniawan', 'Rudi Hartono', 'Bayu Firmansyah', 'Yoga Pratama'];

        foreach ($machineSpecs as $lineCode => $machines) {
            foreach ($machines as $mIdx => $mSpec) {
                $machine = MaintenanceMachine::updateOrCreate(
                    ['code' => $mSpec['code']],
                    [
                        'line_code' => $lineCode,
                        'name' => $mSpec['name'],
                        'category' => $mSpec['category'],
                        'location' => $mSpec['location'],
                        'is_active' => true,
                    ]
                );

                // Setiap mesin mendapat 2-3 rencana PM.
                $templates = array_slice($planTemplates, $mIdx % 2, 3);

                foreach ($templates as $tpl) {
                    MaintenancePmPlan::updateOrCreate(
                        [
                            'maintenance_machine_id' => $machine->id,
                            'name' => $tpl['name'],
                        ],
                        [
                            'frequency' => $tpl['frequency'],
                            'frequency_days' => $tpl['frequency_days'],
                            'checklist' => $checklists[$tpl['name']] ?? [],
                            'pic_name' => $tpl['pic'],
                            'estimated_hours' => $tpl['estimated_hours'],
                            'is_active' => true,
                        ]
                    );
                }
            }
        }

        $activePlans = MaintenancePmPlan::query()
            ->where('is_active', true)
            ->with('machine')
            ->orderBy('id')
            ->get();

        $this->seedExecutionsForYear($pmService, $activePlans, (int) now()->year, $findingsPool, $executorNames);
    }

    /**
     * Riwayat eksekusi untuk setiap tanggal jadwal 12 bulan pada tahun berjalan.
     *
     * @param  Collection<int, MaintenancePmPlan>  $activePlans
     * @param  array<int, string>  $findingsPool
     * @param  array<int, string>  $executorNames
     */
    private function seedExecutionsForYear(PreventiveMaintenanceService $pmService, Collection $activePlans, int $year, array $findingsPool, array $executorNames): void
    {
        $scheduledIndex = 0;

        for ($month = 1; $month <= 12; $month++) {
            $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $scheduleByPlan = $pmService->buildBalancedMonthlySchedule($activePlans, $monthStart, $monthEnd);

            foreach ($activePlans as $plan) {
                foreach ($scheduleByPlan[$plan->id] ?? [] as $date) {
                    $scheduledIndex++;

                    // Sekitar 10% jadwal dibiarkan belum dikerjakan (tampil sebagai planning).
                    if ($scheduledIndex % 10 === 0) {
                        continue;
                    }

                    $scheduled = Carbon::parse($date);
                    $isPartial = $scheduledIndex % 7 === 3;
                    $hasFinding = (($plan->id + $scheduled->day) % 4) === 0;
                    $checklist = is_array($plan->checklist) ? $plan->checklist : [];

                    MaintenancePmExecution::updateOrCreate(
                        [
                            'maintenance_pm_plan_id' => $plan->id,
                            'scheduled_date' => $scheduled->format('Y-m-d'),
                        ],
                        [
                            'maintenance_machine_id' => $plan->maintenance_machine_id,
                            'line_code' => $plan->machine->line_code,
                            'execution_date' => $scheduled->format('Y-m-d'),
                            'status' => $isPartial ? 'sebagian' : 'selesai',
                            'checklist_result' => collect($checklist)->map(fn ($item) => ['item' => $item, 'hasil' => 'OK'])->all(),
                            'findings' => $hasFinding ? $findingsPool[($scheduled->day + $plan->id) % count($findingsPool)] : null,
                            'action_taken' => $hasFinding ? 'Tindakan korektif langsung dan pencatatan pada log maintenance.' : null,
                            'executor_name' => $executorNames[($scheduled->day + $plan->id) % count($executorNames)],
                            'verified_by' => 'Supervisor MTC',
                            'verified_at' => $scheduled->copy()->addHours(8)->format('Y-m-d'),
                            'actual_hours' => $plan->estimated_hours + round(rand(0, 4) / 10, 1),
                            'downtime_hours' => $hasFinding ? round(rand(5, 40) / 10, 1) : 0,
                        ]
                    );
                }
            }
        }
    }
}
