<?php

namespace Database\Seeders;

use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmPlan;
use Illuminate\Database\Seeder;

class CleanAndImportCmmsMachinesSeeder extends Seeder
{
    public function run(): void
    {
        // Delete existing data
        MaintenancePmPlan::truncate();
        MaintenanceMachine::truncate();

        // Import PZ6 machines from CMMS data (listmesin_mtc.json)
        $this->importPz6Machines();

        // Import other line machines (based on CMMS handover data)
        $this->importOtherMachines();

        // Create PM plans for all machines
        $this->createPmPlans();

        $this->command->info('Clean import completed: ' . MaintenanceMachine::count() . ' machines, ' . MaintenancePmPlan::count() . ' plans.');
    }

    private function importPz6Machines(): void
    {
        $pz6Machines = [
            ['code' => 'POMPA-ANODIC-01', 'name' => 'Pompa Anodik', 'line' => 'PZ6', 'category' => 'Pompa'],
            ['code' => 'POMPA-KATODIC-01', 'name' => 'Pompa Katodik', 'line' => 'PZ6', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-ANODIC-01', 'name' => 'Rectifier Anodik 1', 'line' => 'PZ6', 'category' => 'Elektronik'],
            ['code' => 'RECTIFIER-ANODIC-02', 'name' => 'Rectifier Anodik 2', 'line' => 'PZ6', 'category' => 'Elektronik'],
            ['code' => 'POMPA-SIRKULASI-01', 'name' => 'Pompa Sirkulasi Plating', 'line' => 'PZ6', 'category' => 'Pompa'],
            ['code' => 'FILTER-PLATING-01', 'name' => 'Filter Plating 1', 'line' => 'PZ6', 'category' => 'Filter'],
            ['code' => 'FILTER-PLATING-02', 'name' => 'Filter Plating 2', 'line' => 'PZ6', 'category' => 'Filter'],
            ['code' => 'FILTER-PLATING-03', 'name' => 'Filter Plating 3', 'line' => 'PZ6', 'category' => 'Filter'],
            // Add more PZ6 machines as needed from listmesin_mtc.json
        ];

        foreach ($pz6Machines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }
    }

    private function importOtherMachines(): void
    {
        // PZIR machines
        $pzrmachines = [
            ['code' => 'BAK-CHROME-01', 'name' => 'Bak Chrome Trivalent', 'line' => 'PZIR', 'category' => 'Bak'],
            ['code' => 'KOMPRESOR-01', 'name' => 'Kompresor Udara', 'line' => 'PZIR', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PZIR-01', 'name' => 'Rectifier PZIR', 'line' => 'PZIR', 'category' => 'Elektronik'],
        ];
        foreach ($pzrmachines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }

        // PN1 machines
        $pn1machines = [
            ['code' => 'BAK-NICKEL-01', 'name' => 'Bak Semi-Bright Nickel', 'line' => 'PN1', 'category' => 'Bak'],
            ['code' => 'FILTER-NICKEL-01', 'name' => 'Filter Pompa Nikel', 'line' => 'PN1', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-PN1-01', 'name' => 'Rectifier PN1', 'line' => 'PN1', 'category' => 'Elektronik'],
        ];
        foreach ($pn1machines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }

        // PBR machines
        $pbrmachines = [
            ['code' => 'BARREL-01', 'name' => 'Barrel Plating Zink', 'line' => 'PBR', 'category' => 'Barrel'],
            ['code' => 'CHILLER-01', 'name' => 'Chiller Barrel', 'line' => 'PBR', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PBR-01', 'name' => 'Rectifier PBR', 'line' => 'PBR', 'category' => 'Elektronik'],
        ];
        foreach ($pbrmachines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }

        // PHC machines
        $phcmachines = [
            ['code' => 'BAK-HARDCHROME-01', 'name' => 'Bak Hard Chrome', 'line' => 'PHC', 'category' => 'Bak'],
            ['code' => 'OVEN-BAKING-01', 'name' => 'Oven Hydrogen Baking', 'line' => 'PHC', 'category' => 'Utilitas'],
            ['code' => 'RECTIFIER-PHC-01', 'name' => 'Rectifier PHC', 'line' => 'PHC', 'category' => 'Elektronik'],
        ];
        foreach ($phcmachines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }

        // PEN machines
        $penmachines = [
            ['code' => 'BAK-PEN-01', 'name' => 'Bak Electroless Nickel', 'line' => 'PEN', 'category' => 'Bak'],
            ['code' => 'POMPA-DOSING-01', 'name' => 'Pompa Dosing Chemical', 'line' => 'PEN', 'category' => 'Pompa'],
            ['code' => 'RECTIFIER-PEN-01', 'name' => 'Rectifier PEN', 'line' => 'PEN', 'category' => 'Elektronik'],
        ];
        foreach ($penmachines as $m) {
            MaintenanceMachine::updateOrCreate(
                ['code' => $m['code']],
                ['line_code' => $m['line'], 'name' => $m['name'], 'category' => $m['category'], 'is_active' => true]
            );
        }
    }

    private function createPmPlans(): void
    {
        $machines = MaintenanceMachine::all();

        $planTemplates = [
            ['name' => 'Pengecekan Pelekatan & Baut', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 1.0],
            ['name' => 'Pembersihan Bak & Filter', 'frequency' => 'Bulanan', 'frequency_days' => 30, 'estimated_hours' => 3.0],
            ['name' => 'Pelumasan & Greasing', 'frequency' => 'Mingguan', 'frequency_days' => 7, 'estimated_hours' => 0.5],
            ['name' => 'Pemeriksaan Level Oli & Coolant', 'frequency' => 'Harian', 'frequency_days' => 1, 'estimated_hours' => 0.5],
        ];

        foreach ($machines as $machine) {
            // Setiap mesin mendapat 2 rencana PM acak
            $templates = array_slice($planTemplates, 0, 2);

            foreach ($templates as $tpl) {
                \App\Models\MaintenancePmPlan::updateOrCreate(
                    ['maintenance_machine_id' => $machine->id, 'name' => $tpl['name']],
                    [
                        'maintenance_machine_id' => $machine->id,
                        'name' => $tpl['name'],
                        'frequency' => $tpl['frequency'],
                        'frequency_days' => $tpl['frequency_days'],
                        'checklist' => [],
                        'pic_name' => $tpl['estimated_hours'] > 1 ? 'Operator MTC' : 'Line Leader',
                        'estimated_hours' => $tpl['estimated_hours'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}