<?php

namespace App\Services;

use App\Models\RepairOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SlaCalculatorService
{
    public function referenceDate(): Carbon
    {
        $simDate = session('system_sim_date');
        if ($simDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $simDate)) {
            return Carbon::createFromFormat('Y-m-d', $simDate)->startOfDay();
        }

        return Carbon::today();
    }

    /**
     * Evaluate SLA compliance for a single RepairOrder.
     *
     * @return array{
     *     code: string,
     *     label: string,
     *     overdue_days: int,
     *     days_diff: int,
     *     target_date: Carbon,
     *     has_pending_reschedule: bool,
     *     approved_count: int,
     *     badge_class: string
     * }
     */
    public function evaluate(RepairOrder $order, ?Carbon $today = null): array
    {
        $today = ($today ?? $this->referenceDate())->copy()->startOfDay();
        $targetDate = ($order->effective_commitment_date ?? $order->initial_commitment_date ?? $order->tanggal_request)
            ->copy()
            ->startOfDay();

        $pendingReschedule = $order->pendingReschedule();
        $approvedCount = $order->approvedReschedulesCount();

        if ($order->isCompleted()) {
            $endDate = $order->completed_at ? $order->completed_at->copy()->startOfDay() : $targetDate->copy();
            $lateFinishDays = (int) $targetDate->diffInDays($endDate, false);

            return [
                'code' => 'COMPLETED',
                'label' => $lateFinishDays > 0 ? "Selesai (+{$lateFinishDays} Hr)" : 'Selesai Tepat Waktu',
                'overdue_days' => max(0, $lateFinishDays),
                'days_diff' => 0,
                'target_date' => $targetDate,
                'has_pending_reschedule' => false,
                'approved_count' => $approvedCount,
                'badge_class' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            ];
        }

        $overdueDays = (int) $targetDate->diffInDays($today, false);

        if ($overdueDays > 0) {
            return [
                'code' => 'OVERDUE',
                'label' => "Terlambat {$overdueDays} Hari",
                'overdue_days' => $overdueDays,
                'days_diff' => -$overdueDays,
                'target_date' => $targetDate,
                'has_pending_reschedule' => $pendingReschedule !== null,
                'approved_count' => $approvedCount,
                'badge_class' => 'bg-rose-100 text-rose-800 border-rose-300',
            ];
        }

        if ($overdueDays === 0) {
            return [
                'code' => 'DUE_TODAY',
                'label' => 'Jatuh Tempo Hari Ini',
                'overdue_days' => 0,
                'days_diff' => 0,
                'target_date' => $targetDate,
                'has_pending_reschedule' => $pendingReschedule !== null,
                'approved_count' => $approvedCount,
                'badge_class' => 'bg-amber-100 text-amber-800 border-amber-300',
            ];
        }

        $remaining = abs($overdueDays);
        $approaching = $remaining <= 2;

        return [
            'code' => $approaching ? 'APPROACHING' : 'ON_TRACK',
            'label' => $approvedCount > 0
                ? "On-Track (Rescheduled • Sisa {$remaining} Hr)"
                : "Sisa {$remaining} Hari",
            'overdue_days' => 0,
            'days_diff' => $remaining,
            'target_date' => $targetDate,
            'has_pending_reschedule' => $pendingReschedule !== null,
            'approved_count' => $approvedCount,
            'badge_class' => $approaching
                ? 'bg-orange-100 text-orange-800 border-orange-300'
                : 'bg-emerald-50 text-emerald-700 border-emerald-200',
        ];
    }

    /**
     * Build global notifications & summary metrics across all orders.
     */
    public function buildDashboardMetrics(Collection $orders, ?Carbon $today = null): array
    {
        $today = ($today ?? $this->referenceDate())->copy()->startOfDay();
        $evaluated = $orders->map(fn (RepairOrder $o) => [
            'order' => $o,
            'sla' => $this->evaluate($o, $today),
        ]);

        $overdue = $evaluated->filter(fn ($x) => $x['sla']['code'] === 'OVERDUE');
        $dueToday = $evaluated->filter(fn ($x) => $x['sla']['code'] === 'DUE_TODAY');
        $approaching = $evaluated->filter(fn ($x) => $x['sla']['code'] === 'APPROACHING');
        $pendingRs = $evaluated->filter(fn ($x) => $x['sla']['has_pending_reschedule']);
        $approvedRs = $evaluated->filter(fn ($x) => $x['sla']['approved_count'] > 0);
        $completed = $evaluated->filter(fn ($x) => $x['sla']['code'] === 'COMPLETED');
        $onTrack = $evaluated->filter(fn ($x) => in_array($x['sla']['code'], ['ON_TRACK', 'APPROACHING'], true));
        $compliant = $evaluated->filter(fn ($x) => in_array($x['sla']['code'], ['COMPLETED', 'ON_TRACK', 'APPROACHING'], true));

        $total = $evaluated->count();
        $avgDelay = $overdue->count() > 0
            ? round($overdue->avg(fn ($x) => $x['sla']['overdue_days']), 1)
            : 0.0;
        $slaPct = $total > 0 ? (int) round(($compliant->count() / $total) * 100) : 100;

        // Per-line chart dataset
        $lines = $orders->pluck('dari_line')->map(fn ($l) => strtoupper($l))->unique()->values();
        $lineStats = [
            'labels' => $lines->all(),
            'on_time' => [],
            'due_today' => [],
            'overdue' => [],
        ];

        foreach ($lines as $line) {
            $subset = $evaluated->filter(fn ($x) => strtoupper($x['order']->dari_line) === $line);
            $lineStats['on_time'][] = $subset->filter(fn ($x) => in_array($x['sla']['code'], ['COMPLETED', 'ON_TRACK', 'APPROACHING'], true))->count();
            $lineStats['due_today'][] = $subset->filter(fn ($x) => $x['sla']['code'] === 'DUE_TODAY')->count();
            $lineStats['overdue'][] = $subset->filter(fn ($x) => $x['sla']['code'] === 'OVERDUE')->count();
        }

        // Aging doughnut dataset
        $aging = [
            'on_track' => 0,
            'days_1_3' => 0,
            'days_4_7' => 0,
            'days_over_7' => 0,
        ];
        foreach ($evaluated as $item) {
            if ($item['sla']['code'] !== 'OVERDUE') {
                $aging['on_track']++;
            } elseif ($item['sla']['overdue_days'] <= 3) {
                $aging['days_1_3']++;
            } elseif ($item['sla']['overdue_days'] <= 7) {
                $aging['days_4_7']++;
            } else {
                $aging['days_over_7']++;
            }
        }

        return [
            'today' => $today,
            'evaluated' => $evaluated,
            'kpi' => [
                'total' => $total,
                'overdue' => $overdue->count(),
                'avg_delay' => $avgDelay,
                'due_today' => $dueToday->count(),
                'pending_reschedule' => $pendingRs->count(),
                'approved_reschedule' => $approvedRs->count(),
                'on_track' => $onTrack->count(),
                'completed' => $completed->count(),
                'sla_pct' => $slaPct,
            ],
            'alerts' => [
                'overdue' => $overdue->values(),
                'due_soon' => $dueToday->merge($approaching)->values(),
                'pending_reschedule' => $pendingRs->values(),
                'total_count' => $overdue->count() + $dueToday->count() + $approaching->count() + $pendingRs->count(),
            ],
            'charts' => [
                'by_line' => $lineStats,
                'aging' => $aging,
            ],
        ];
    }

    public function generateNextNomor(string $line, Carbon $date): string
    {
        $cleanLine = preg_replace('/[^A-Z0-9]/', '', strtoupper($line)) ?: 'GEN';
        $prefix = sprintf('SPP/%s/%s/%s/', $cleanLine, $date->format('Y'), $date->format('m'));

        $latest = RepairOrder::withTrashed()
            ->where('nomor', 'like', $prefix.'%')
            ->orderByDesc('nomor')
            ->value('nomor');

        $seq = 1;
        if ($latest) {
            $parts = explode('/', $latest);
            $lastNum = (int) end($parts);
            $seq = $lastNum + 1;
        }

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
