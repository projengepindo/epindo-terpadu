<?php

namespace Database\Seeders;

use App\Models\MaintenanceMachine;
use Illuminate\Database\Seeder;

class ImportCmmsMachinesSeeder extends Seeder
{
    public function run(): void
    {
        // Read CMMS machine data from ZIP
        $this->importCmmsMachines('PZ6', [
            // From listmesin_mtc.json - PZ6 machines
            ['code' => 'POMPA-ANODIC-01', 'name' => 'Pompa Anodik', 'category' => 'Pompa'],
            ['code' => 'POMPA-KATODIC-01', 'name' => 'Pompa Katodik', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-ANODIC-01', 'name' => 'Rectifier Anodik 1', 'category' => 'Elektronik'],
            ['code' => 'RECTIFIER-ANODIC-02', 'name' => 'Rectifier Anodik 2', 'category' => 'Elektronik'],
            ['code' => 'POMPA-SIRKULASI-01', 'name' => 'Pompa Sirkulasi Plating', 'category' => 'Pompa'],
            ['code' => 'FILTER-PLATING-01', 'name' => 'Filter Plating 1', 'category' => 'Filter'],
            ['code' => 'FILTER-PLATING-02', 'name' => 'Filter Plating 2', 'category' => 'Filter'],
            ['code' => 'FILTER-PLATING-03', 'name' => 'Filter Plating 3', 'category' => 'Filter'],
            // Add more PZ6 machines as needed
        ]);

        // Import PZIR machines (map from PZ5 or add specific ones)
        $this->importCmmsMachines('PZIR', [
            ['code' => 'BAK-CHROME-01', 'name' => 'Bak Chrome Trivalent', 'category' => 'Bak'],
            ['code' => 'KOMPRESOR-01', 'name' => 'Kompresor Udara', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PZIR-01', 'name' => 'Rectifier PZIR', 'category' => 'Elektronik'],
            // Add more PZIR machines
        ]);

        // Import PN1 machines
        $this->importCmmsMachines('PN1', [
            ['code' => 'BAK-NICKEL-01', 'name' => 'Bak Semi-Bright Nickel', 'category' => 'Bak'],
            ['code' => 'FILTER-NICKEL-01', 'name' => 'Filter Pompa Nikel', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-PN1-01', 'name' => 'Rectifier PN1', 'category' => 'Elektronik'],
            // Add more PN1 machines
        ]);

        // Import PBR machines
        $this->importCmmsMachines('PBR', [
            ['code' => 'BARREL-01', 'name' => 'Barrel Plating Zink', 'category' => 'Barrel'],
            ['code' => 'CHILLER-01', 'name' => 'Chiller Barrel', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PBR-01', 'name' => 'Rectifier PBR', 'category' => 'Elektronik'],
            // Add more PBR machines
        ]);

        // Import PHC machines
        $this->importCmmsMachines('PHC', [
            ['code' => 'BAK-HARDCHROME-01', 'name' => 'Bak Hard Chrome', 'category' => 'Bak'],
            ['code' => 'OVEN-BAKING-01', 'name' => 'Oven Hydrogen Baking', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PHC-01', 'name' => 'Rectifier PHC', 'category' => 'Elektronik'],
            // Add more PHC machines
        ]);

        // Import PEN machines
        $this->importCmmsMachines('PEN', [
            ['code' => 'BAK-PEN-01', 'name' => 'Bak Electroless Nickel', 'category' => 'Bak'],
            ['code' => 'POMPA-DOSING-01', 'name' => 'Pompa Dosing Chemical', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-PEN-01', 'name' => 'Rectifier PEN', 'category' => 'Elektronik'],
            // Add more PEN machines
        ]);

        // Create initial PM plans for all machines
        $this->createPmPlans();

        $this->command->info('Import CMMS machines and PM plans completed.');
    }

    private function importCmmsMachines(string $lineCode, array $machines): void
    {
        foreach ($machines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                [
                    'line_code' => $lineCode,
                    'name' => $m['name'],
                    'category' => $m['category'] ?? 'Produksi',
                    'is_active' => true,
                ]
            );
        }
    }

    private function createPmPlans(): void
    {
        $machines = MaintenanceMachine::all();

        $planTemplates = [
            ['name' => 'Pengecekan Pelekatan & Baut', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 1.0, 'pic' => 'Line Leader'],
            ['name' => 'Pembersihan Bak & Filter', 'frequency' => 'Bulanan', 'frequency_days' => 30, 'estimated_hours' => 3.0, 'pic' => 'Operator MTC'],
            ['name' => 'Pelumasan & Greasing', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 0.5, 'pic' => 'Operator MTC'],
            ['name' => 'Pemeriksaan Level Oli & Coolant', 'frequency' => 'Harian', 'frequency_days' => 1, 'estimated_hours' => 0.5, 'pic' => 'Operator Shift'],
        ];

        foreach ($machines as $machine) {
            // Setiap mesin mendapat 2 rencana PM acak
            $templates = array_slice($planTemplates, 0, 2);

            foreach ($templates as $tpl) {
                // Cek apakah plan sudah ada
                $existing = \App\Models\MaintenancePmPlan::where('maintenance_machine_id', $machine->id)
                    ->where('name', $tpl['name'])
                    ->first();

                if (! $existing) {
                    \App\Models\MaintenancePmPlan::create([
                        'maintenance_machine_id' => $machine->id,
                        'name' => $tpl['name'],
                        'frequency' => $tpl['frequency'],
                        'frequency_days' => $tpl['frequency_days'],
                        'checklist' => [], // Akan diisi saat dibuka di UI
                        'pic_name' => $tpl['pic'],
                        'estimated_hours' => $tpl['estimated_hours'],
                        'is_active' => true,
                    ]);
                }
            }
        }
    }
}