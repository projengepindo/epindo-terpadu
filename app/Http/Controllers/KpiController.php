<?php

namespace App\Http\Controllers;

use App\Enums\Polarity;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\ProductionLine;
use App\Services\AuditLogger;
use App\Services\KpiExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KpiController extends Controller
{
    public function index(Request $request)
    {
        $kpis = Kpi::with(['department.division', 'productionLine', 'erpMapping'])
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->filled('division'), fn ($q) => $q->whereHas(
                'department', fn ($d) => $d->where('division_id', $request->integer('division'))
            ))
            ->when($request->filled('q'), fn ($q) => $q->where(function ($w) use ($request) {
                $term = '%'.$request->string('q').'%';
                $w->where('name', 'like', $term)->orWhere('code', 'like', $term);
            }))
            ->orderBy('department_id')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('department_id');

        $departments = Department::with('division')->active()->ordered()->get();
        $divisions = Division::active()->ordered()->get();

        return view('kpis.index', compact('kpis', 'departments', 'divisions'));
    }

    public function create(Request $request)
    {
        return view('kpis.form', [
            'kpi' => new Kpi([
                'is_active' => true,
                'polarity' => Polarity::Max,
                'unit' => '%',
                'weight' => 0,
                'cap_percent' => config('kpi.default_cap_percent'),
                'frequency' => 'monthly',
                'data_source' => 'manual',
                'perspective' => 'internal',
                'department_id' => $request->integer('department') ?: null,
            ]),
            'departments' => Department::with('division')->active()->ordered()->get(),
            'productionLines' => ProductionLine::active()->ordered()->get(),
            'perspectives' => config('kpi.perspectives'),
            'polarities' => Polarity::cases(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $kpi = Kpi::create($data);

        AuditLogger::log('create', $kpi, "Membuat KPI {$kpi->code} - {$kpi->name}", [], $data);

        return redirect()->route('kpis.index', ['department' => $kpi->department_id])
            ->with('status', 'KPI berhasil ditambahkan.');
    }

    public function edit(Kpi $kpi)
    {
        return view('kpis.form', [
            'kpi' => $kpi,
            'departments' => Department::with('division')->active()->ordered()->get(),
            'productionLines' => ProductionLine::active()->ordered()->get(),
            'perspectives' => config('kpi.perspectives'),
            'polarities' => Polarity::cases(),
        ]);
    }

    public function update(Request $request, Kpi $kpi)
    {
        $old = $kpi->toArray();
        $data = $this->validated($request, $kpi);
        $kpi->update($data);

        AuditLogger::log('update', $kpi, "Mengubah KPI {$kpi->code} - {$kpi->name}", $old, $data);

        return redirect()->route('kpis.index', ['department' => $kpi->department_id])
            ->with('status', 'KPI berhasil diperbarui.');
    }

    public function destroy(Kpi $kpi)
    {
        if ($kpi->actuals()->exists()) {
            return back()->withErrors([
                'kpi' => 'KPI sudah memiliki data realisasi. Nonaktifkan saja agar riwayat tetap tersimpan.',
            ]);
        }

        $departmentId = $kpi->department_id;
        AuditLogger::log('delete', $kpi, "Menghapus KPI {$kpi->code} - {$kpi->name}");
        $kpi->delete();

        return redirect()->route('kpis.index', ['department' => $departmentId])
            ->with('status', 'KPI berhasil dihapus.');
    }

    public function downloadImportTemplate(Request $request, KpiExcelImportService $importer)
    {
        return $importer->downloadTemplate($request->filled('department') ? $request->integer('department') : null);
    }

    public function importExcel(Request $request, KpiExcelImportService $importer)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'dry_run' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx / .xls) terlebih dahulu.',
            'file.mimes' => 'Format file harus Excel (.xlsx atau .xls).',
        ]);

        $dryRun = $request->boolean('dry_run');
        $report = $importer->import($request->file('file'), $dryRun);

        if (! $report['ok']) {
            return back()
                ->with('kpi_import_errors', $report['errors'])
                ->withErrors(['file' => 'Pemeriksaan format/data gagal. Tidak ada data yang dimasukkan ke database.']);
        }

        if (! $dryRun) {
            AuditLogger::log(
                'import',
                null,
                sprintf('Import Excel KPI: %d baru, %d diperbarui (total %d baris).', $report['created'], $report['updated'], $report['total_rows'])
            );
        }

        $msg = $dryRun
            ? sprintf('Validasi format & data LOLOS (%d baris): %d KPI baru, %d KPI akan diperbarui. Belum disimpan ke database.', $report['total_rows'], $report['created'], $report['updated'])
            : sprintf('Import Excel KPI berhasil (%d baris): %d KPI baru ditambahkan, %d KPI diperbarui.', $report['total_rows'], $report['created'], $report['updated']);

        return redirect()->route('kpis.index', $request->only(['division', 'department', 'q']))
            ->with('status', $msg)
            ->with('kpi_import_warnings', $report['warnings']);
    }

    private function validated(Request $request, ?Kpi $kpi = null): array
    {
        $departmentId = $request->integer('department_id');

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'production_line_id' => ['nullable', 'exists:production_lines,id'],
            'code' => [
                'required', 'string', 'max:40',
                Rule::unique('kpis', 'code')->where(fn ($q) => $q->where('department_id', $departmentId))->ignore($kpi?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'perspective' => ['required', Rule::in(array_keys(config('kpi.perspectives')))],
            'unit' => ['required', 'string', 'max:30'],
            'polarity' => ['required', Rule::enum(Polarity::class)],
            'weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_target' => ['nullable', 'numeric'],
            'cap_percent' => ['nullable', 'numeric', 'min:100', 'max:500'],
            'frequency' => ['required', Rule::in(['monthly', 'quarterly'])],
            'data_source' => ['required', Rule::in(['manual', 'import', 'api', 'machine', 'erp'])],
            'formula_note' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['cap_percent'] = $data['cap_percent'] ?? config('kpi.default_cap_percent');
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
