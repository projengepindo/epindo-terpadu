<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaProgramLine;
use App\Models\SolutionAnalysisSchedule;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Tools Master QA Terpadu untuk menambah / mengubah / mengurangi item jadwal:
 * - Item & Jadwal Analisa Larutan (solution_analysis_schedules)
 * - Grup Warna & Line SST (qa_color_groups + qa_program_lines)
 * - Line Thickness (qa_program_lines)
 */
class QaMasterItemController extends Controller
{
    private function ensureCanManage(): void
    {
        $user = Auth::user();
        $ok = $user !== null && in_array($user->role, [
            Role::SuperAdmin,
            Role::Management,
            Role::DivisionHead,
        ], true);
        abort_unless($ok, 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat menambah/mengurangi master item QA.');
    }

    /**
     * Tambah item & jadwal analisa larutan baru.
     */
    public function storeAnalisaItem(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'line_code' => 'required|in:PZ6,PZIR,PN1,PBR,PHC,PEN',
            'process_group' => 'nullable|string|max:120',
            'process_name' => 'required|string|max:120',
            'check_point' => 'required|string|max:160',
            'days' => 'nullable|array',
            'days.*' => 'nullable|in:,O,OO,OOO,OOOO',
            'min_value' => 'nullable|numeric',
            'max_value' => 'nullable|numeric',
            'unit' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:500',
        ]);

        $lineGroupNames = [
            'PBR' => 'I. ALKALINE ZINC BARREL',
            'PEN' => 'II. ELECTROLESS NICKEL',
            'PN1' => 'III. NICKEL CHROME 1',
            'PHC' => 'IV. HARD CHROME 1',
            'PZ6' => 'V. ALKALINE ZINC RACK 6',
            'PZIR' => 'VI. ZINC IRON-ALKALI',
        ];

        $scheduleDays = [];
        foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $d) {
            $mark = trim((string) ($validated['days'][$d] ?? ''));
            if ($mark !== '') {
                $scheduleDays[$d] = $mark;
            }
        }
        if ($scheduleDays === []) {
            $scheduleDays = ['Mon' => 'O', 'Wed' => 'O', 'Fri' => 'O'];
        }

        $maxMark = collect($scheduleDays)->sortByDesc(fn ($m) => strlen($m))->first() ?: 'O';
        $freqLabel = count($scheduleDays) >= 5
            ? 'Harian (Sen–Jum)'
            : count($scheduleDays).'x/minggu ('.implode(',', array_keys($scheduleDays)).')';

        $item = SolutionAnalysisSchedule::create([
            'line_code' => $validated['line_code'],
            'process_group' => trim((string) ($validated['process_group'] ?? '')) ?: ($lineGroupNames[$validated['line_code']] ?? $validated['line_code']),
            'process_name' => $validated['process_name'],
            'check_point' => $validated['check_point'],
            'frequency_code' => $maxMark,
            'frequency_label' => $freqLabel,
            'schedule_days' => $scheduleDays,
            'min_value' => $validated['min_value'] ?? null,
            'max_value' => $validated['max_value'] ?? null,
            'unit' => $validated['unit'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => true,
            'sort_order' => (int) SolutionAnalysisSchedule::where('line_code', $validated['line_code'])->max('sort_order') + 1,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        AuditLogger::log('create', $item, "Menambah item analisa larutan {$item->line_code} · {$item->process_name} — {$item->check_point}");

        return back()->with('success', "Item analisa {$item->line_code} · {$item->process_name} ({$item->check_point}) berhasil ditambahkan.");
    }

    /**
     * Ubah jadwal hari (O/OO/OOO/OOOO), standar, atau status aktif item analisa larutan.
     */
    public function updateAnalisaItem(Request $request, SolutionAnalysisSchedule $schedule): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'process_name' => 'nullable|string|max:120',
            'check_point' => 'nullable|string|max:160',
            'days' => 'nullable|array',
            'days.*' => 'nullable|in:,O,OO,OOO,OOOO',
            'min_value' => 'nullable|numeric',
            'max_value' => 'nullable|numeric',
            'unit' => 'nullable|string|max:30',
            'is_active' => 'nullable|boolean',
        ]);

        $updates = ['updated_by' => Auth::id()];
        if (! empty($validated['process_name'])) {
            $updates['process_name'] = $validated['process_name'];
        }
        if (! empty($validated['check_point'])) {
            $updates['check_point'] = $validated['check_point'];
        }
        if ($request->has('days')) {
            $scheduleDays = [];
            foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $d) {
                $mark = trim((string) ($validated['days'][$d] ?? ''));
                if ($mark !== '') {
                    $scheduleDays[$d] = $mark;
                }
            }
            $updates['schedule_days'] = $scheduleDays;
            $updates['frequency_code'] = collect($scheduleDays)->sortByDesc(fn ($m) => strlen($m))->first() ?: null;
            $updates['frequency_label'] = count($scheduleDays) >= 5
                ? 'Harian (Sen–Jum)'
                : (count($scheduleDays) > 0 ? count($scheduleDays).'x/minggu ('.implode(',', array_keys($scheduleDays)).')' : 'Non-jadwal');
        }
        if ($request->has('min_value')) {
            $updates['min_value'] = $validated['min_value'];
        }
        if ($request->has('max_value')) {
            $updates['max_value'] = $validated['max_value'];
        }
        if ($request->has('unit')) {
            $updates['unit'] = $validated['unit'];
        }
        if ($request->has('is_active')) {
            $updates['is_active'] = $request->boolean('is_active');
        }

        $schedule->update($updates);

        AuditLogger::log('update', $schedule, "Memperbarui master item analisa {$schedule->line_code} · {$schedule->process_name} — {$schedule->check_point}");

        return back()->with('success', "Master item analisa {$schedule->line_code} · {$schedule->check_point} diperbarui.");
    }

    /**
     * Kurangi / nonaktifkan (atau hapus jika belum ada riwayat) item analisa larutan.
     */
    public function destroyAnalisaItem(SolutionAnalysisSchedule $schedule): RedirectResponse
    {
        $this->ensureCanManage();

        $label = "{$schedule->line_code} · {$schedule->process_name} ({$schedule->check_point})";
        if ($schedule->items()->exists()) {
            $schedule->update(['is_active' => false, 'updated_by' => Auth::id()]);
            AuditLogger::log('update', $schedule, "Menonaktifkan item analisa {$label} (memiliki riwayat uji)");

            return back()->with('success', "Item analisa {$label} dinonaktifkan (riwayat uji tetap tersimpan).");
        }

        $schedule->delete();
        AuditLogger::log('delete', $schedule, "Menghapus item analisa {$label}");

        return back()->with('success', "Item analisa {$label} dihapus dari master.");
    }

    /**
     * Tambah grup warna SST (Line + Nama Grup Warna) agar masuk Master Schedule SST.
     */
    public function storeSstGroup(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'line_code' => 'required|in:PZ6,PZIR,PN1,PBR,PHC,PEN',
            'group_name' => 'required|string|max:80',
        ]);

        $group = QaColorGroup::updateOrCreate(
            [
                'line_code' => $validated['line_code'],
                'group_name' => trim($validated['group_name']),
            ],
            [
                'is_active' => true,
                'sort_order' => (int) QaColorGroup::where('line_code', $validated['line_code'])->max('sort_order') + 1,
            ]
        );

        // Pastikan line juga aktif pada QaProgramLine SST jika tabel sudah dipakai
        $sstProgram = QaProgram::where('code', 'sst')->first();
        if ($sstProgram) {
            QaProgramLine::updateOrCreate(
                ['qa_program_id' => $sstProgram->id, 'line_code' => $validated['line_code']],
                ['is_active' => true]
            );
        }

        AuditLogger::log('create', $group, "Menambah grup SST {$group->line_code} · {$group->group_name}");

        return back()->with('success', "Item SST {$group->line_code} · {$group->group_name} berhasil ditambahkan.");
    }

    /**
     * Aktifkan / nonaktifkan atau hapus grup warna SST.
     */
    public function toggleSstGroup(Request $request, QaColorGroup $colorGroup): RedirectResponse
    {
        $this->ensureCanManage();

        if ($request->input('action') === 'delete' && ! $colorGroup->testSchedules()->exists()) {
            $label = "{$colorGroup->line_code} · {$colorGroup->group_name}";
            $colorGroup->delete();

            return back()->with('success', "Item SST {$label} dihapus dari master.");
        }

        $colorGroup->update(['is_active' => ! $colorGroup->is_active]);
        $status = $colorGroup->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLogger::log('update', $colorGroup, "Item SST {$colorGroup->line_code} · {$colorGroup->group_name} {$status}");

        return back()->with('success', "Item SST {$colorGroup->line_code} · {$colorGroup->group_name} {$status}.");
    }

    /**
     * Tambah atau kurangi (toggle aktif) line pada jadwal Thickness (atau SST).
     */
    public function toggleProgramLine(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'program_code' => 'required|in:sst,thickness,cass',
            'line_code' => 'required|in:PZ6,PZIR,PN1,PBR,PHC,PEN',
            'is_active' => 'required|boolean',
        ]);

        $program = QaProgram::where('code', $validated['program_code'])->firstOrFail();

        // Jika belum ada satupun baris QaProgramLine untuk program ini, inisialisasi dari default dulu
        if ($program->programLines()->doesntExist()) {
            $defaults = match ($validated['program_code']) {
                'sst' => ['PZ6', 'PZIR', 'PBR', 'PEN'],
                'cass' => ['PN1', 'PHC'],
                default => ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'],
            };
            foreach ($defaults as $lc) {
                QaProgramLine::create([
                    'qa_program_id' => $program->id,
                    'line_code' => $lc,
                    'is_active' => true,
                ]);
            }
        }

        $pl = QaProgramLine::updateOrCreate(
            [
                'qa_program_id' => $program->id,
                'line_code' => $validated['line_code'],
            ],
            [
                'is_active' => (bool) $validated['is_active'],
            ]
        );

        $verb = $pl->is_active ? 'ditambahkan ke' : 'dikurangi dari';
        AuditLogger::log('update', $pl, "Line {$pl->line_code} {$verb} master jadwal ".strtoupper($validated['program_code']));

        return back()->with('success', "Line {$pl->line_code} {$verb} master jadwal ".strtoupper($validated['program_code']).'.');
    }
}
