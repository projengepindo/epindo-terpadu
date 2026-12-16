<?php

namespace App\Http\Controllers;

use App\Enums\ActualStatus;
use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Services\AuditLogger;
use App\Services\KpiScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ActualController extends Controller
{
    public function index(Request $request, KpiScoringService $scoring)
    {
        $user = $request->user();
        $period = KpiPeriod::resolve($request->integer('period') ?: null);

        if (! $period) {
            return redirect()->route('periods.index')
                ->withErrors(['period' => 'Belum ada periode KPI. Buat periode terlebih dahulu.']);
        }

        $visibleIds = $user->visibleDepartmentIds();
        $departments = Department::with('division')
            ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
            ->ordered()
            ->get();

        $department = $request->filled('department')
            ? $departments->firstWhere('id', $request->integer('department'))
            : null;

        if (! $department && $user->department_id) {
            $department = $departments->firstWhere('id', $user->department_id);
        }

        $department ??= $departments->first();

        if (! $department) {
            abort(403, 'Anda belum terhubung ke departemen mana pun.');
        }

        $summary = $scoring->departmentSummary($department, $period);
        $canEdit = $user->canInputFor($department->id) && $period->allowsInput();

        return view('actuals.index', [
            'periods' => KpiPeriod::ordered()->limit(24)->get(),
            'period' => $period,
            'department' => $department,
            'departments' => $departments,
            'summary' => $summary,
            'canEdit' => $canEdit,
        ]);
    }

    public function save(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'period_id' => ['required', 'exists:kpi_periods,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'rows' => ['nullable', 'array'],
            'rows.*.kpi_id' => ['required', 'integer', 'exists:kpis,id'],
            'rows.*.actual_value' => ['nullable', 'numeric'],
            'rows.*.note' => ['nullable', 'string', 'max:1000'],
            'rows.*.evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:5120'],
            'rows.*.remove_evidence' => ['nullable', 'boolean'],
            'submit' => ['nullable', 'boolean'],
        ], [
            'rows.*.evidence.mimes' => 'Lampiran harus berupa gambar (JPG, PNG, WEBP, GIF) atau PDF.',
            'rows.*.evidence.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $period = KpiPeriod::findOrFail($data['period_id']);
        $department = Department::findOrFail($data['department_id']);

        abort_unless($user->canInputFor($department->id), 403, 'Anda tidak berhak menginput departemen ini.');

        if (! $period->allowsInput()) {
            return back()->withErrors(['period' => 'Periode sudah ditutup/terkunci. Realisasi tidak dapat diubah.']);
        }

        $rows = collect($data['rows'] ?? []);
        $validKpiIds = $department->kpis()->whereIn('id', $rows->pluck('kpi_id')->all())->pluck('id')->all();
        $evidenceDir = 'kpi-evidence/'.$period->year.'-'.str_pad((string) $period->month, 2, '0', STR_PAD_LEFT);

        $saved = 0;

        DB::transaction(function () use ($request, $rows, $validKpiIds, $period, $evidenceDir, &$saved) {
            foreach ($rows as $index => $row) {
                if (! in_array((int) $row['kpi_id'], $validKpiIds, true)) {
                    continue;
                }

                $value = $row['actual_value'] ?? null;
                $value = ($value === '' || $value === null) ? null : (float) $value;
                $uploadedFile = $request->file("rows.{$index}.evidence");
                $removeEvidence = ! empty($row['remove_evidence']);

                $actual = KpiActual::firstOrNew([
                    'kpi_id' => $row['kpi_id'],
                    'kpi_period_id' => $period->id,
                ]);

                if ($actual->exists && ! $actual->isEditable()) {
                    continue;
                }

                if ($value === null && ! $uploadedFile && ! $actual->exists) {
                    continue;
                }

                $evidencePath = $actual->evidence_path;
                $evidenceName = $actual->evidence_name;

                if ($uploadedFile) {
                    if ($evidencePath && Storage::disk('local')->exists($evidencePath)) {
                        Storage::disk('local')->delete($evidencePath);
                    }
                    $evidencePath = $uploadedFile->store($evidenceDir, 'local');
                    $evidenceName = $uploadedFile->getClientOriginalName();
                } elseif ($removeEvidence && $evidencePath) {
                    if (Storage::disk('local')->exists($evidencePath)) {
                        Storage::disk('local')->delete($evidencePath);
                    }
                    $evidencePath = null;
                    $evidenceName = null;
                }

                $actual->fill([
                    'actual_value' => $value,
                    'note' => $row['note'] ?? null,
                    'evidence_path' => $evidencePath,
                    'evidence_name' => $evidenceName,
                    'source' => 'manual',
                    'status' => ActualStatus::Draft,
                    'submitted_by' => null,
                    'submitted_at' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                ]);
                $actual->save();
                $saved++;
            }
        });

        $submitted = 0;
        if ($request->boolean('submit')) {
            $submitted = $this->submitDrafts($department, $period, $user);
        }

        AuditLogger::log('update', $period, "Menyimpan {$saved} realisasi KPI departemen {$department->name} periode {$period->label}");

        $message = "{$saved} realisasi disimpan sebagai draft.";
        if ($submitted > 0) {
            $message .= " {$submitted} realisasi diajukan untuk persetujuan.";
        }

        return redirect()->route('actuals.index', [
            'period' => $period->id,
            'department' => $department->id,
        ])->with('status', $message);
    }

    public function submitAll(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'period_id' => ['required', 'exists:kpi_periods,id'],
            'department_id' => ['required', 'exists:departments,id'],
        ]);

        $period = KpiPeriod::findOrFail($data['period_id']);
        $department = Department::findOrFail($data['department_id']);

        abort_unless($user->canInputFor($department->id), 403);
        abort_unless($period->allowsInput(), 403, 'Periode sudah ditutup.');

        $count = $this->submitDrafts($department, $period, $user);

        if ($count === 0) {
            return back()->withErrors(['rows' => 'Tidak ada draft yang bisa diajukan. Pastikan nilai realisasi sudah diisi.']);
        }

        return back()->with('status', "{$count} realisasi diajukan untuk persetujuan.");
    }

    public function evidence(Request $request, KpiActual $actual)
    {
        $user = $request->user();
        $actual->loadMissing('kpi');

        $visibleIds = $user->visibleDepartmentIds();
        if ($visibleIds !== null && ! in_array($actual->kpi->department_id, $visibleIds, true)) {
            abort(403, 'Anda tidak berhak melihat lampiran departemen ini.');
        }

        abort_unless($actual->hasEvidence() && Storage::disk('local')->exists($actual->evidence_path), 404, 'Lampiran tidak ditemukan.');

        return Storage::disk('local')->response($actual->evidence_path, $actual->evidence_name ?: basename($actual->evidence_path));
    }

    public function template(Request $request)
    {
        $user = $request->user();
        $period = KpiPeriod::resolve($request->integer('period') ?: null);
        $department = Department::findOrFail($request->integer('department'));

        abort_unless($user->canInputFor($department->id), 403);
        abort_unless($period !== null, 404);

        $filename = 'template-realisasi-'.$department->code.'-'.$period->year.'-'.str_pad((string) $period->month, 2, '0', STR_PAD_LEFT).'.csv';

        return response()->streamDownload(function () use ($department) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['kpi_code', 'kpi_name', 'unit', 'actual_value', 'note'], ';');

            foreach ($department->kpis()->where('is_active', true)->orderBy('sort_order')->get() as $kpi) {
                fputcsv($handle, [$kpi->code, $kpi->name, $kpi->unit, '', ''], ';');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'period_id' => ['required', 'exists:kpi_periods,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $period = KpiPeriod::findOrFail($data['period_id']);
        $department = Department::findOrFail($data['department_id']);

        abort_unless($user->canInputFor($department->id), 403);

        if (! $period->allowsInput()) {
            return back()->withErrors(['file' => 'Periode sudah ditutup/terkunci. Import tidak dapat dilakukan.']);
        }

        $rows = $this->parseCsv($request->file('file')->getRealPath());
        $kpis = $department->kpis()->where('is_active', true)->get()->keyBy(fn (Kpi $kpi) => strtoupper($kpi->code));

        $saved = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use ($rows, $kpis, $period, &$saved, &$skipped, &$errors) {
            foreach ($rows as $index => $row) {
                $code = strtoupper(trim((string) ($row['kpi_code'] ?? '')));
                $raw = trim((string) ($row['actual_value'] ?? ''));

                if ($code === '' || $raw === '') {
                    $skipped++;

                    continue;
                }

                $kpi = $kpis->get($code);

                if (! $kpi) {
                    $errors[] = 'Baris '.($index + 2).": kode KPI {$code} tidak ada di departemen ini.";

                    continue;
                }

                if (! is_numeric(str_replace(',', '.', $raw))) {
                    $errors[] = 'Baris '.($index + 2).": nilai '{$raw}' bukan angka.";

                    continue;
                }

                $actual = KpiActual::firstOrNew([
                    'kpi_id' => $kpi->id,
                    'kpi_period_id' => $period->id,
                ]);

                if ($actual->exists && ! $actual->isEditable()) {
                    $skipped++;

                    continue;
                }

                $actual->fill([
                    'actual_value' => (float) str_replace(',', '.', $raw),
                    'note' => $row['note'] ?? null,
                    'source' => 'import',
                    'status' => ActualStatus::Draft,
                    'submitted_by' => null,
                    'submitted_at' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                ]);
                $actual->save();
                $saved++;
            }
        });

        AuditLogger::log('import', $period, "Import CSV {$saved} realisasi departemen {$department->name} periode {$period->label}");

        $message = "{$saved} realisasi diimport sebagai draft. {$skipped} baris dilewati.";
        if ($errors !== []) {
            $message .= ' '.count($errors).' baris error.';
        }

        return redirect()->route('actuals.index', [
            'period' => $period->id,
            'department' => $department->id,
        ])->with('status', $message)->withErrors(array_slice($errors, 0, 10));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return [];
        }

        $firstLine = (string) fgets($handle);
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter);
        $header = array_map(fn ($value) => strtolower(trim((string) $value, "\xEF\xBB\xBF \t\n\r\0\x0B")), $header ?: []);

        $rows = [];

        while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($header as $position => $column) {
                $row[$column] = $values[$position] ?? null;
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    private function submitDrafts(Department $department, KpiPeriod $period, $user): int
    {
        $drafts = KpiActual::where('kpi_period_id', $period->id)
            ->whereHas('kpi', fn ($q) => $q->where('department_id', $department->id))
            ->whereIn('status', [ActualStatus::Draft, ActualStatus::Rejected])
            ->whereNotNull('actual_value')
            ->get();

        foreach ($drafts as $actual) {
            $actual->update([
                'status' => ActualStatus::Submitted,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ]);
        }

        if ($drafts->isNotEmpty()) {
            AuditLogger::log('submit', $period, "Mengajukan {$drafts->count()} realisasi KPI departemen {$department->name}");
        }

        return $drafts->count();
    }
}
