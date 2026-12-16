<?php

namespace App\Console\Commands;

use App\Models\ProductionLineSupervisor;
use Illuminate\Console\Command;

class SyncProductionSupervisorsCommand extends Command
{
    protected $signature = 'produksi:sync-supervisors';

    protected $description = 'Sinkronkan supervisor line dari loading_shifts ke master production_line_supervisors';

    public function handle(\App\Services\HrdManpowerSyncService $hrdSync): int
    {
        $res = $hrdSync->syncAll();
        if (! empty($res['ok'])) {
            $this->info('Sinkronisasi HRD karyawan_all selesai ('.$res['hrd_active_count'].' karyawan aktif).');
        } else {
            $updated = ProductionLineSupervisor::syncFromLoadingShifts();
            $this->warn(($res['message'] ?? 'HRD offline')." — fallback loading_shifts: {$updated} line diperbarui.");
        }

        // Tampilkan status
        $records = ProductionLineSupervisor::where('is_active', true)->orderBy('line')->get();
        $this->table(['Line', 'Supervisor', 'User ID', 'Email', 'NIK'], $records->map(fn ($r) => [
            $r->line,
            $r->supervisor_name,
            $r->supervisor_user_id ?? '-',
            $r->supervisor_email ?? '-',
            $r->supervisor_nik ?? '-',
        ])->toArray());

        return self::SUCCESS;
    }
}
