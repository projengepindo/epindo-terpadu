<?php

namespace App\Http\Controllers;

use App\Models\MasterSyncLog;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use App\Services\AuditTrailService;
use App\Services\EpindoMasterSyncService;
use Database\Seeders\OpacSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OpacKpiController extends Controller
{
    public function __construct(
        private readonly EpindoMasterSyncService $syncService,
        private readonly AuditTrailService $audit,
    ) {}

    public function index(Request $request): View
    {
        if (OpacPlan::count() === 0) {
            app(OpacSeeder::class)->run();
        }

        $plan = OpacPlan::with(['costDowns', 'fiveSAudits', 'safetyRecords', 'suggestions'])
            ->orderByDesc('year')
            ->firstOrFail();

        $activeTab = (string) $request->query('tab', 'sync');
        $syncLogs = MasterSyncLog::latest('synced_at')->limit(15)->get();

        return view('opac.kpi-modules', [
            'plan' => $plan,
            'activeTab' => $activeTab,
            'syncLogs' => $syncLogs,
            'masterConfigured' => $this->syncService->isConfigured(),
            'masterConfig' => [
                'host' => config('database.connections.epindo_master.host'),
                'database' => config('database.connections.epindo_master.database'),
                'port' => config('database.connections.epindo_master.port'),
            ],
            'canEdit' => $request->user()->levelValue() >= 2,
        ]);
    }

    public function syncMaster(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);

        $result = $this->syncService->syncFromMaster($opacPlan->year);

        return redirect()
            ->route('opac.kpi.index', ['tab' => 'sync'])
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    // 1. COST DOWN (Row 3)
    public function storeCostDown(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'line' => ['required', 'string', 'max:30'],
            'category' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:255'],
            'saving_juta' => ['required', 'numeric', 'min:0'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $record = $opacPlan->costDowns()->create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        $this->syncService->recalculateLocalSubsystems($opacPlan);
        $this->audit->record("Menambahkan Cost Down Bulan {$record->month}: {$record->title} (Rp {$record->saving_juta} Juta)");

        return redirect()->route('opac.kpi.index', ['tab' => 'cost-down'])
            ->with('success', 'Program Cost Down berhasil ditambahkan & otomatis disinkronkan ke OPAC Row 3.');
    }

    public function destroyCostDown(Request $request, OpacPlan $opacPlan, OpacCostDown $costDown): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);
        abort_unless($costDown->opac_plan_id === $opacPlan->id, 404);

        $costDown->delete();
        $this->syncService->recalculateLocalSubsystems($opacPlan);

        return redirect()->route('opac.kpi.index', ['tab' => 'cost-down'])
            ->with('success', 'Data Cost Down dihapus & OPAC diperbarui.');
    }

    // 2. AUDIT 5S (Row 4)
    public function storeFiveS(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'line' => ['required', 'string', 'max:30'],
            'seiri' => ['required', 'numeric', 'min:0', 'max:5'],
            'seiton' => ['required', 'numeric', 'min:0', 'max:5'],
            'seiso' => ['required', 'numeric', 'min:0', 'max:5'],
            'seiketsu' => ['required', 'numeric', 'min:0', 'max:5'],
            'shitsuke' => ['required', 'numeric', 'min:0', 'max:5'],
            'auditor_name' => ['nullable', 'string', 'max:120'],
            'findings' => ['nullable', 'string', 'max:500'],
        ]);

        $avg = round(((float) $validated['seiri'] + (float) $validated['seiton'] + (float) $validated['seiso'] + (float) $validated['seiketsu'] + (float) $validated['shitsuke']) / 5, 2);

        $opacPlan->fiveSAudits()->updateOrCreate(
            ['month' => $validated['month'], 'line' => strtoupper($validated['line'])],
            [
                ...$validated,
                'line' => strtoupper($validated['line']),
                'avg_score' => $avg,
                'created_by' => $request->user()->id,
            ]
        );

        $this->syncService->recalculateLocalSubsystems($opacPlan);
        $this->audit->record("Menyimpan Audit 5S Line {$validated['line']} Bulan {$validated['month']} (Skor: {$avg})");

        return redirect()->route('opac.kpi.index', ['tab' => '5s'])
            ->with('success', "Skor Audit 5S Line {$validated['line']} ({$avg}) tersimpan & otomatis masuk OPAC Row 4.");
    }

    public function destroyFiveS(Request $request, OpacPlan $opacPlan, OpacFiveSAudit $fiveS): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);
        abort_unless($fiveS->opac_plan_id === $opacPlan->id, 404);

        $fiveS->delete();
        $this->syncService->recalculateLocalSubsystems($opacPlan);

        return redirect()->route('opac.kpi.index', ['tab' => '5s'])
            ->with('success', 'Data Audit 5S dihapus & OPAC diperbarui.');
    }

    // 3. SAFETY K3 (Row 5)
    public function storeSafety(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'line' => ['required', 'string', 'max:30'],
            'work_days' => ['required', 'integer', 'min:1', 'max:31'],
            'incidents_count' => ['required', 'integer', 'min:0', 'max:100'],
            'near_miss_count' => ['required', 'integer', 'min:0', 'max:100'],
            'apd_compliance_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        // Safety Score Formula: 100% if zero incident & 100% APD; deduct 15% per incident + weighted APD gap
        $incidentPenalty = (int) $validated['incidents_count'] * 15;
        $apdGap = (100.0 - (float) $validated['apd_compliance_pct']) * 0.5;
        $score = round(max(0.0, min(100.0, 100.0 - $incidentPenalty - $apdGap)), 1);

        $opacPlan->safetyRecords()->updateOrCreate(
            ['month' => $validated['month'], 'line' => strtoupper($validated['line'])],
            [
                ...$validated,
                'line' => strtoupper($validated['line']),
                'safety_score_pct' => $score,
                'created_by' => $request->user()->id,
            ]
        );

        $this->syncService->recalculateLocalSubsystems($opacPlan);
        $this->audit->record("Menyimpan Laporan Safety K3 Line {$validated['line']} Bulan {$validated['month']} (Skor: {$score}%)");

        return redirect()->route('opac.kpi.index', ['tab' => 'safety'])
            ->with('success', "Laporan Safety K3 Line {$validated['line']} ({$score}%) tersimpan & otomatis masuk OPAC Row 5.");
    }

    public function destroySafety(Request $request, OpacPlan $opacPlan, OpacSafetyRecord $safety): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);
        abort_unless($safety->opac_plan_id === $opacPlan->id, 404);

        $safety->delete();
        $this->syncService->recalculateLocalSubsystems($opacPlan);

        return redirect()->route('opac.kpi.index', ['tab' => 'safety'])
            ->with('success', 'Data Safety dihapus & OPAC diperbarui.');
    }

    // 4. SUGGESTION SYSTEM / SS (Row 6)
    public function storeSuggestion(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 1, 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'line' => ['required', 'string', 'max:30'],
            'employee_name' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'idea_count' => ['required', 'integer', 'min:1', 'max:500'],
            'status' => ['required', 'in:Submitted,Approved,Implemented'],
            'benefit_summary' => ['nullable', 'string', 'max:500'],
        ]);

        $rec = $opacPlan->suggestions()->create([
            ...$validated,
            'line' => strtoupper($validated['line']),
            'created_by' => $request->user()->id,
        ]);

        $this->syncService->recalculateLocalSubsystems($opacPlan);
        $this->audit->record("Input Suggestion System Bulan {$rec->month}: {$rec->title} ({$rec->idea_count} ide, {$rec->status})");

        return redirect()->route('opac.kpi.index', ['tab' => 'ss'])
            ->with('success', 'Suggestion System tersimpan & rasio Ide/Org/Thn otomatis dihitung ke OPAC Row 6.');
    }

    public function destroySuggestion(Request $request, OpacPlan $opacPlan, OpacSuggestion $suggestion): RedirectResponse
    {
        abort_unless($request->user()->levelValue() >= 2, 403);
        abort_unless($suggestion->opac_plan_id === $opacPlan->id, 404);

        $suggestion->delete();
        $this->syncService->recalculateLocalSubsystems($opacPlan);

        return redirect()->route('opac.kpi.index', ['tab' => 'ss'])
            ->with('success', 'Data Suggestion System dihapus & OPAC diperbarui.');
    }
}
