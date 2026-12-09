<?php

namespace App\Http\Controllers;

use App\Enums\PeriodStatus;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PeriodController extends Controller
{
    public function index()
    {
        $periods = KpiPeriod::withCount([
            'actuals',
            'actuals as approved_count' => fn ($q) => $q->where('status', 'approved'),
            'actuals as submitted_count' => fn ($q) => $q->where('status', 'submitted'),
        ])->ordered()->get();

        return view('periods.index', [
            'periods' => $periods,
            'statuses' => PeriodStatus::cases(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'note' => ['nullable', 'string'],
            'generate_targets' => ['nullable', 'boolean'],
        ]);

        $exists = KpiPeriod::where('year', $data['year'])->where('month', $data['month'])->exists();
        if ($exists) {
            return back()->withErrors(['month' => 'Periode tersebut sudah ada.'])->withInput();
        }

        $period = KpiPeriod::create([
            'year' => $data['year'],
            'month' => $data['month'],
            'status' => PeriodStatus::Open,
            'note' => $data['note'] ?? null,
        ]);

        $generated = 0;
        if ($request->boolean('generate_targets')) {
            $generated = $this->copyDefaultTargets($period);
        }

        AuditLogger::log('create', $period, "Membuat periode {$period->label}", [], $period->toArray());

        return redirect()->route('periods.index')
            ->with('status', "Periode {$period->label} dibuat. {$generated} target KPI disalin dari target default.");
    }

    public function update(Request $request, KpiPeriod $period)
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(PeriodStatus::class)],
            'note' => ['nullable', 'string'],
        ]);

        $old = $period->toArray();
        $period->update($data);

        AuditLogger::log('update', $period, "Mengubah status periode {$period->label} menjadi {$period->status->label()}", $old, $data);

        return redirect()->route('periods.index')->with('status', 'Status periode diperbarui.');
    }

    public function generateTargets(KpiPeriod $period)
    {
        if ($period->status === PeriodStatus::Locked) {
            return back()->withErrors(['period' => 'Periode terkunci, target tidak dapat diubah.']);
        }

        $count = $this->copyDefaultTargets($period);

        AuditLogger::log('update', $period, "Generate {$count} target KPI untuk periode {$period->label}");

        return redirect()->route('periods.index')
            ->with('status', "{$count} target KPI berhasil disalin dari target default.");
    }

    private function copyDefaultTargets(KpiPeriod $period): int
    {
        $count = 0;

        Kpi::active()
            ->whereNotNull('default_target')
            ->get()
            ->each(function (Kpi $kpi) use ($period, &$count) {
                $target = KpiTarget::firstOrCreate(
                    ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                    ['target_value' => $kpi->default_target],
                );

                if ($target->wasRecentlyCreated) {
                    $count++;
                }
            });

        return $count;
    }
}
