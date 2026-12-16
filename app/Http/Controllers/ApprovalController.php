<?php

namespace App\Http\Controllers;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $period = KpiPeriod::resolve($request->integer('period') ?: null);
        $status = $request->string('status')->toString() ?: ActualStatus::Submitted->value;

        if (! $period) {
            return redirect()->route('periods.index')
                ->withErrors(['period' => 'Belum ada periode KPI.']);
        }

        $visibleIds = $user->visibleDepartmentIds();

        $actuals = KpiActual::with(['kpi.department.division', 'submitter', 'reviewer'])
            ->where('kpi_period_id', $period->id)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->whereHas('kpi.department', function ($q) use ($visibleIds) {
                if ($visibleIds !== null) {
                    $q->whereIn('id', $visibleIds);
                }
            })
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn (KpiActual $actual) => $user->canApproveFor($actual->kpi->department))
            ->filter(fn (KpiActual $actual) => $status !== ActualStatus::Submitted->value
                || $actual->submitted_by !== $user->id
                || $user->isSuperAdmin())
            ->values();

        $grouped = $actuals->groupBy(fn (KpiActual $actual) => $actual->kpi->department->name);

        return view('approvals.index', [
            'periods' => KpiPeriod::ordered()->limit(24)->get(),
            'period' => $period,
            'status' => $status,
            'grouped' => $grouped,
            'total' => $actuals->count(),
            'statuses' => ActualStatus::cases(),
        ]);
    }

    public function approve(Request $request, KpiActual $actual)
    {
        $user = $request->user();
        $this->authorizeReview($user, $actual);

        if ($actual->status !== ActualStatus::Submitted) {
            return back()->withErrors(['actual' => 'Hanya realisasi berstatus menunggu persetujuan yang bisa disetujui.']);
        }

        if ($actual->period->status === PeriodStatus::Locked) {
            return back()->withErrors(['actual' => 'Periode terkunci.']);
        }

        $actual->update([
            'status' => ActualStatus::Approved,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => null,
        ]);

        AuditLogger::log('approve', $actual, "Menyetujui KPI {$actual->kpi->name} periode {$actual->period->label}");

        return back()->with('status', "Realisasi {$actual->kpi->name} disetujui.");
    }

    public function reject(Request $request, KpiActual $actual)
    {
        $user = $request->user();
        $this->authorizeReview($user, $actual);

        if ($actual->status !== ActualStatus::Submitted) {
            return back()->withErrors(['actual' => 'Hanya realisasi berstatus menunggu persetujuan yang bisa ditolak.']);
        }

        if ($actual->period->status === PeriodStatus::Locked) {
            return back()->withErrors(['actual' => 'Periode terkunci.']);
        }

        $data = $request->validate([
            'review_note' => ['required', 'string', 'max:1000'],
        ], [
            'review_note.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $actual->update([
            'status' => ActualStatus::Rejected,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);

        AuditLogger::log('reject', $actual, "Menolak KPI {$actual->kpi->name}: {$data['review_note']}");

        return back()->with('status', "Realisasi {$actual->kpi->name} ditolak dan dikembalikan ke penginput.");
    }

    public function bulkApprove(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:kpi_actuals,id'],
        ]);

        $actuals = KpiActual::with(['kpi.department', 'period'])
            ->whereIn('id', $data['ids'])
            ->where('status', ActualStatus::Submitted)
            ->get();

        $approved = 0;

        foreach ($actuals as $actual) {
            if (! $user->canApproveFor($actual->kpi->department)) {
                continue;
            }

            if ($actual->submitted_by === $user->id && ! $user->isSuperAdmin()) {
                continue;
            }

            if ($actual->period->status === PeriodStatus::Locked) {
                continue;
            }

            $actual->update([
                'status' => ActualStatus::Approved,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => null,
            ]);
            $approved++;
        }

        if ($approved > 0) {
            AuditLogger::log('approve', null, "Menyetujui {$approved} realisasi KPI secara massal");
        }

        return back()->with('status', "{$approved} realisasi disetujui.");
    }

    private function authorizeReview($user, KpiActual $actual): void
    {
        abort_unless($user->canApproveFor($actual->kpi->department), 403, 'Anda tidak berhak mereview departemen ini.');

        if ($actual->submitted_by === $user->id && ! $user->isSuperAdmin()) {
            abort(403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        }
    }
}
