<?php

namespace App\Http\Controllers;

use App\Enums\ActualStatus;
use App\Models\Department;
use App\Models\Division;
use App\Models\KpiPeriod;
use App\Services\KpiScoringService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, KpiScoringService $scoring)
    {
        $period = KpiPeriod::resolve($request->integer('period') ?: null);

        if (! $period) {
            return redirect()->route('periods.index')
                ->withErrors(['period' => 'Belum ada periode KPI. Buat periode terlebih dahulu.']);
        }

        return view('reports.index', $this->context($request, $scoring, $period));
    }

    public function export(Request $request, KpiScoringService $scoring)
    {
        $period = KpiPeriod::resolve($request->integer('period') ?: null);

        if (! $period) {
            return redirect()->route('periods.index')
                ->withErrors(['period' => 'Belum ada periode KPI.']);
        }

        $ctx = $this->context($request, $scoring, $period);
        $summary = $ctx['summary'];
        $department = $ctx['department'];
        $division = $ctx['division'];

        $rows = $this->exportRows($summary, $division, $department);

        $filename = $this->exportFilename($department, $division, $period, 'csv');

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Divisi', 'Departemen', 'Kode KPI', 'KPI', 'Line Produksi', 'Satuan', 'Polaritas', 'Bobot',
                'Target', 'Realisasi', 'Pencapaian (%)', 'Skor', 'Status', 'Sumber',
            ], ';');
            foreach ($rows as $row) {
                $item = $row['item'];
                fputcsv($handle, [
                    $row['division']->name,
                    $row['department']->name,
                    $item['kpi']->code,
                    $item['kpi']->name,
                    $item['kpi']->productionLine?->name ?? '',
                    $item['kpi']->unit,
                    $item['kpi']->polarity->shortLabel(),
                    number_format($item['weight'], 2, ',', '.'),
                    $item['target'] !== null ? number_format($item['target'], 4, ',', '.') : '',
                    $item['value'] !== null ? number_format($item['value'], 4, ',', '.') : '',
                    $item['achievement_percent'] !== null ? number_format($item['achievement_percent'], 2, ',', '.') : '',
                    $item['score'] !== null ? number_format($item['score'], 2, ',', '.') : '',
                    $item['status']?->label() ?? 'Belum diisi',
                    $this->sourceLabel($item['source']),
                ], ';');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportPdf(Request $request, KpiScoringService $scoring)
    {
        $period = KpiPeriod::resolve($request->integer('period') ?: null);

        if (! $period) {
            return redirect()->route('periods.index')
                ->withErrors(['period' => 'Belum ada periode KPI.']);
        }

        $ctx = $this->context($request, $scoring, $period);
        $summary = $ctx['summary'];
        $department = $ctx['department'];
        $division = $ctx['division'];
        $basis = $ctx['basis'];

        $rows = $this->exportRows($summary, $division, $department);

        if ($basis === 'approved') {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row) => $row['item']['status'] === ActualStatus::Approved,
            ));
        }

        $score = $basis === 'approved' ? $summary['approved_score'] : $summary['score'];

        $filename = $this->exportFilename($department, $division, $period, 'pdf');

        $pdf = Pdf::setOptions(['enable_font_subsetting' => true])
            ->loadView('reports.pdf', [
                'period' => $period,
                'division' => $division,
                'department' => $department,
                'basis' => $basis,
                'summary' => $summary,
                'score' => $score,
                'rows' => $rows,
                'printedAt' => now()->locale('id')->translatedFormat('d F Y, H:i').' WIB',
            ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    /**
     * Baris data KPI untuk export CSV maupun PDF.
     *
     * @return array<int, array{division: Division, department: Department, item: array<string, mixed>}>
     */
    private function exportRows(array $summary, ?Division $division, ?Department $department): array
    {
        $rows = [];

        $push = function (Division $div, Department $dept, array $item) use (&$rows) {
            $rows[] = ['division' => $div, 'department' => $dept, 'item' => $item];
        };

        if ($department) {
            foreach ($summary['items'] as $item) {
                $push($department->division, $department, $item);
            }
        } elseif ($division) {
            foreach ($summary['departments'] as $deptSummary) {
                foreach ($deptSummary['items'] as $item) {
                    $push($division, $deptSummary['department'], $item);
                }
            }
        } else {
            foreach ($summary['divisions'] as $divSummary) {
                foreach ($divSummary['departments'] as $deptSummary) {
                    foreach ($deptSummary['items'] as $item) {
                        $push($divSummary['division'], $deptSummary['department'], $item);
                    }
                }
            }
        }

        return $rows;
    }

    private function exportFilename(?Department $department, ?Division $division, KpiPeriod $period, string $extension): string
    {
        $scope = $department?->code ?? $division?->code ?? 'perusahaan';
        $month = str_pad((string) $period->month, 2, '0', STR_PAD_LEFT);

        return "kpi-{$scope}-{$period->year}-{$month}.{$extension}";
    }

    private function sourceLabel(?string $source): string
    {
        return match ($source) {
            'erp' => 'ERP',
            'import' => 'Import CSV',
            'machine' => 'Mesin / PLC',
            'api' => 'API',
            'manual' => 'Manual',
            default => '',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Request $request, KpiScoringService $scoring, KpiPeriod $period): array
    {
        $user = $request->user();

        $visibleIds = $user->visibleDepartmentIds();

        $divisions = Division::active()->ordered()
            ->when($visibleIds !== null, fn ($q) => $q->whereIn(
                'id',
                Department::whereIn('id', $visibleIds)->select('division_id')
            ))
            ->get();

        $division = $request->filled('division') ? $divisions->firstWhere('id', $request->integer('division')) : null;

        $departments = Department::with('division')
            ->whereIn('division_id', $divisions->pluck('id'))
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->when($division, fn ($q) => $q->where('division_id', $division->id))
            ->ordered()
            ->get();

        $department = $request->filled('department') ? $departments->firstWhere('id', $request->integer('department')) : null;

        $summary = match (true) {
            $department !== null => $scoring->departmentSummary($department, $period),
            $division !== null => $scoring->divisionSummary($division, $period),
            default => $scoring->companySummary($period, $divisions),
        };

        return [
            'periods' => KpiPeriod::ordered()->limit(24)->get(),
            'period' => $period,
            'divisions' => $divisions,
            'division' => $division,
            'departments' => $departments,
            'department' => $department,
            'summary' => $summary,
            'basis' => $request->string('basis')->toString() === 'approved' ? 'approved' : 'all',
        ];
    }
}
