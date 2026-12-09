<?php

namespace App\Console\Commands;

use App\Models\RepairOrder;
use App\Services\AuditTrailService;
use App\Services\SlaCalculatorService;
use Illuminate\Console\Command;

class CheckOverdueRepairOrdersCommand extends Command
{
    protected $signature = 'spp:check-overdue';

    protected $description = 'Evaluasi seluruh SPK/SPP aktif terhadap Kesanggupan Tanggal Perbaikan dan catat ringkasan SLA harian';

    public function handle(SlaCalculatorService $slaService, AuditTrailService $audit): int
    {
        $orders = RepairOrder::with(['jobs', 'reschedules'])->get();
        $metrics = $slaService->buildDashboardMetrics($orders);

        $overdueCount = $metrics['kpi']['overdue'];
        $dueTodayCount = $metrics['kpi']['due_today'];
        $pendingRsCount = $metrics['kpi']['pending_reschedule'];

        $this->info(sprintf(
            '[%s] Total SPK: %d | Overdue: %d | Jatuh Tempo Hari Ini: %d | Pending Reschedule: %d | SLA: %d%%',
            $metrics['today']->format('d-m-Y'),
            $metrics['kpi']['total'],
            $overdueCount,
            $dueTodayCount,
            $pendingRsCount,
            $metrics['kpi']['sla_pct']
        ));

        if ($overdueCount > 0 || $pendingRsCount > 0) {
            $audit->record(
                sprintf(
                    'Pengecekan SLA Terjadwal: %d SPK Overdue, %d Jatuh Tempo Hari Ini, %d Menunggu Approval Reschedule',
                    $overdueCount,
                    $dueTodayCount,
                    $pendingRsCount
                ),
                null,
                $metrics['kpi']
            );
        }

        return self::SUCCESS;
    }
}
