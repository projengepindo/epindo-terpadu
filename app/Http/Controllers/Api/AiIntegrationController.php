<?php

namespace App\Http\Controllers\Api;

use App\Enums\PeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DigitalSignature;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\MeetingActionItem;
use App\Models\MeetingAudit;
use App\Models\ProductionLine;
use App\Services\DigitalSignatureService;
use App\Services\EpiChatService;
use App\Services\EpindoTableApiService;
use App\Services\MaterialMonitoringService;
use App\Services\MeetingNotificationService;
use App\Services\OeeCalculatorService;
use App\Services\OpacReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AiIntegrationController extends Controller
{
    public function __construct(
        private readonly EpindoTableApiService $tableApi,
        private readonly OeeCalculatorService $oee,
        private readonly MaterialMonitoringService $material,
        private readonly OpacReportService $opacReport,
        private readonly MeetingNotificationService $meetingNotif,
        private readonly DigitalSignatureService $sigService,
        private readonly EpiChatService $epiChat,
    ) {}

    /**
     * OpenAPI 3.1.0 specification agar AI agent / GPT Actions / n8n / LangChain
     * dapat langsung membaca seluruh endpoint EPINDO secara otomatis.
     */
    public function openApiSpec(Request $request): JsonResponse
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');

        return response()->json([
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'EPINDO ERP, OPAC, KPI & ISO AI Integration API',
                'version' => '1.0.0',
                'description' => 'REST API terpadu PT. Elektroplating Superindo untuk integrasi AI (OEE, Monitoring Material, OPAC, Target KPI, MoM & Audit ISO, Tanda Tangan Digital, serta Tanya Jawab EPI).',
            ],
            'servers' => [
                ['url' => $baseUrl, 'description' => 'EPINDO Server'],
            ],
            'components' => [
                'securitySchemes' => [
                    'ApiKeyAuth' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'],
                    'BearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
            ],
            'security' => [['ApiKeyAuth' => []], ['BearerAuth' => []]],
            'paths' => [
                '/api/v1/ai/context' => ['get' => [
                    'operationId' => 'getPlantContext',
                    'summary' => 'Ringkasan eksekutif seluruh sistem (OEE, Material, MoM/Audit Overdue, TTD) untuk konteks AI.',
                    'parameters' => $this->stdParams(),
                    'responses' => ['200' => ['description' => 'JSON snapshot']],
                ]],
                '/api/v1/ai/ask' => ['post' => [
                    'operationId' => 'askEpiAssistant',
                    'summary' => 'Tanya jawab bahasa alami ke EPI (ERP + Pengetahuan Luar + RBAC Kadiv+).',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object', 'required' => ['message'],
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'year' => ['type' => 'integer'],
                            'month' => ['type' => 'integer'],
                            'line' => ['type' => 'string'],
                        ],
                    ]]]],
                    'responses' => ['200' => ['description' => 'Jawaban terstruktur']],
                ]],
                '/api/v1/epindo/oee-analytics' => ['get' => [
                    'operationId' => 'getOeeAnalytics',
                    'summary' => 'Analitik OEE lengkap (Availability, Performance, Quality, 6-Faktor, Saran Perbaikan).',
                    'parameters' => $this->stdParams(),
                    'responses' => ['200' => ['description' => 'Data OEE']],
                ]],
                '/api/v1/epindo/qcpc-chemical' => ['get' => ['operationId' => 'getQcpcChemical', 'summary' => 'Kepatuhan titrasi chemical lab.', 'parameters' => $this->stdParams(), 'responses' => ['200' => ['description' => 'OK']]]],
                '/api/v1/epindo/qcpc-parameters' => ['get' => ['operationId' => 'getQcpcParameters', 'summary' => 'Kepatuhan Temp, pH, Ampere.', 'parameters' => $this->stdParams(), 'responses' => ['200' => ['description' => 'OK']]]],
                '/api/v1/epindo/maintenance-downtime' => ['get' => ['operationId' => 'getMaintenanceDowntime', 'summary' => 'Downtime mesin & status SPP.', 'parameters' => $this->stdParams(), 'responses' => ['200' => ['description' => 'OK']]]],
                '/api/v1/ai/material-monitoring' => ['get' => [
                    'operationId' => 'getMaterialMonitoring',
                    'summary' => 'Monitoring material per part (Forecast, Target, Incoming, Produksi, OK/NG, Delivery, Stok FG).',
                    'parameters' => array_merge($this->stdParams(), [
                        ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ['name' => 'customer', 'in' => 'query', 'schema' => ['type' => 'string']],
                    ]),
                    'responses' => ['200' => ['description' => 'Data material per part']],
                ]],
                '/api/v1/ai/material-trace/{line}/{part}' => ['get' => [
                    'operationId' => 'traceMaterialPart',
                    'summary' => 'Lacak part sampai nomor Surat Jalan Masuk berdasarkan ID part.',
                    'parameters' => [
                        ['name' => 'line', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                        ['name' => 'part', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                        ['name' => 'year', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ['name' => 'month', 'in' => 'query', 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => ['200' => ['description' => 'Rantai trace part']],
                ]],
                '/api/v1/ai/opac' => ['get' => [
                    'operationId' => 'getOpacReport',
                    'summary' => 'Laporan OPAC sesuai target KPI bagian & pencapaian ERP.',
                    'parameters' => [
                        ['name' => 'year', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ['name' => 'division_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ['name' => 'department_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ['name' => 'production_line_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => ['200' => ['description' => 'Matriks OPAC']],
                ]],
                '/api/v1/ai/kpi-targets' => [
                    'get' => ['operationId' => 'getKpiTargets', 'summary' => 'Ambil target KPI 12 bulan.', 'parameters' => [['name' => 'year', 'in' => 'query', 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => 'Target KPI']]],
                    'post' => ['operationId' => 'saveKpiTargets', 'summary' => 'Simpan target KPI bulanan & satuan.', 'responses' => ['200' => ['description' => 'Tersimpan']]],
                ],
                '/api/v1/ai/meetings-audits' => [
                    'get' => ['operationId' => 'listMeetingsAudits', 'summary' => 'Daftar MoM & Audit ISO 9001, 14001, Customer beserta action items.', 'responses' => ['200' => ['description' => 'Daftar MoM & Audit']]],
                    'post' => ['operationId' => 'createMeetingAudit', 'summary' => 'Buat MoM / Audit baru dan kirim notifikasi ke bagian terkait.', 'responses' => ['201' => ['description' => 'Berhasil dibuat']]],
                ],
                '/api/v1/ai/meetings-audits/action-items/{actionItem}' => ['patch' => [
                    'operationId' => 'updateMeetingActionItem',
                    'summary' => 'Update progress atau closing aktivitas tindak lanjut MoM/Audit.',
                    'parameters' => [['name' => 'actionItem', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                    'responses' => ['200' => ['description' => 'Diperbarui']],
                ]],
                '/api/v1/ai/signatures' => ['get' => ['operationId' => 'listDigitalSignatures', 'summary' => 'Daftar tanda tangan digital lintas modul.', 'responses' => ['200' => ['description' => 'OK']]]],
                '/api/v1/ai/signatures/verify/{hash}' => ['get' => [
                    'operationId' => 'verifyDigitalSignature',
                    'summary' => 'Verifikasi keaslian tanda tangan digital berdasarkan hash.',
                    'parameters' => [['name' => 'hash', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]],
                    'responses' => ['200' => ['description' => 'Hasil verifikasi']],
                ]],
            ],
        ]);
    }

    /**
     * Format tool-calling siap pakai untuk OpenAI / Gemini / LangChain Agent.
     */
    public function toolDefinitions(Request $request): JsonResponse
    {
        $base = rtrim($request->getSchemeAndHttpHost(), '/');

        return response()->json([
            'ok' => true,
            'auth_header' => 'X-API-Key (atau Authorization: Bearer <EPINDO_API_KEY>)',
            'openapi_url' => "{$base}/api/v1/ai/openapi.json",
            'tools' => [
                [
                    'type' => 'function',
                    'http_method' => 'GET',
                    'endpoint' => "{$base}/api/v1/ai/context",
                    'function' => [
                        'name' => 'get_plant_context',
                        'description' => 'Ambil ringkasan kondisi pabrik EPINDO (OEE, material, MoM/audit overdue, notifikasi).',
                        'parameters' => ['type' => 'object', 'properties' => ['year' => ['type' => 'integer'], 'month' => ['type' => 'integer'], 'line' => ['type' => 'string']]],
                    ],
                ],
                [
                    'type' => 'function',
                    'http_method' => 'GET',
                    'endpoint' => "{$base}/api/v1/ai/material-monitoring",
                    'function' => [
                        'name' => 'get_material_monitoring',
                        'description' => 'Lihat status material per part (forecast, target, incoming, produksi, OK/NG, delivery, stok FG) di line produksi.',
                        'parameters' => ['type' => 'object', 'properties' => ['line' => ['type' => 'string'], 'year' => ['type' => 'integer'], 'month' => ['type' => 'integer'], 'q' => ['type' => 'string']]],
                    ],
                ],
                [
                    'type' => 'function',
                    'http_method' => 'GET',
                    'endpoint' => "{$base}/api/v1/ai/opac",
                    'function' => [
                        'name' => 'get_opac_report',
                        'description' => 'Ambil laporan OPAC (Target KPI vs Aktual ERP) per divisi, departemen, atau line produksi.',
                        'parameters' => ['type' => 'object', 'properties' => ['year' => ['type' => 'integer'], 'division_id' => ['type' => 'integer'], 'department_id' => ['type' => 'integer'], 'production_line_id' => ['type' => 'integer']]],
                    ],
                ],
                [
                    'type' => 'function',
                    'http_method' => 'GET',
                    'endpoint' => "{$base}/api/v1/ai/meetings-audits",
                    'function' => [
                        'name' => 'list_meetings_and_audits',
                        'description' => 'Lihat daftar Minute of Meeting, Audit ISO 9001/14001, Audit Customer beserta action item dan due date.',
                        'parameters' => ['type' => 'object', 'properties' => ['type' => ['type' => 'string'], 'status' => ['type' => 'string']]],
                    ],
                ],
                [
                    'type' => 'function',
                    'http_method' => 'POST',
                    'endpoint' => "{$base}/api/v1/ai/meetings-audits",
                    'function' => [
                        'name' => 'create_meeting_or_audit',
                        'description' => 'Buat MoM atau laporan Audit baru dan kirim notifikasi ke departemen terkait.',
                        'parameters' => ['type' => 'object', 'required' => ['type', 'title', 'meeting_date'], 'properties' => ['type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'meeting_date' => ['type' => 'string']]],
                    ],
                ],
                [
                    'type' => 'function',
                    'http_method' => 'GET',
                    'endpoint' => "{$base}/api/v1/epindo/oee-analytics",
                    'function' => [
                        'name' => 'get_oee_analytics',
                        'description' => 'Ambil analitik OEE harian, 6 faktor bottleneck, kepatuhan QCPC, dan saran perbaikan.',
                        'parameters' => ['type' => 'object', 'properties' => ['year' => ['type' => 'integer'], 'month' => ['type' => 'integer'], 'line' => ['type' => 'string']]],
                    ],
                ],
            ],
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', 2026);
        $month = (int) $request->query('month', 11);
        $line = strtoupper((string) $request->query('line', 'ALL'));

        $oee = $this->oee->calculate(year: $year, month: $month, lineFilter: $line);
        $matLine = $line === 'ALL' ? 'PZ6' : $line;
        $material = $this->material->build($matLine, $year, $month);

        $openItems = MeetingActionItem::where('status', '!=', 'closed')->get();

        return response()->json([
            'ok' => true,
            'generated_at' => now()->toIso8601String(),
            'scope' => ['year' => $year, 'month' => $month, 'line' => $line],
            'oee_overall' => $oee['overall'],
            'oee_lines' => $oee['lines'],
            'material_summary' => ['line' => $matLine, 'totals' => $material['totals']],
            'meetings_audits' => [
                'total' => MeetingAudit::count(),
                'open_action_items' => $openItems->count(),
                'overdue_action_items' => $openItems->filter(fn ($a) => $a->isOverdue())->count(),
                'due_soon_action_items' => $openItems->filter(fn ($a) => $a->isDueSoon())->count(),
            ],
            'digital_signatures_active' => DigitalSignature::active()->count(),
        ]);
    }

    public function materialMonitoring(Request $request): JsonResponse
    {
        $line = strtoupper((string) $request->query('line', 'PZ6'));
        $year = (int) $request->query('year', 2026);
        $month = (int) $request->query('month', 11);

        return response()->json([
            'ok' => true,
            'data' => $this->material->build($line, $year, $month, $request->only(['q', 'customer', 'sort', 'dir'])),
        ]);
    }

    public function materialTrace(Request $request, string $line, string $part): JsonResponse
    {
        $year = (int) $request->query('year', 2026);
        $month = (int) $request->query('month', 11);
        $trace = $this->material->trace(strtoupper($line), $year, $month, $part);

        return response()->json(['ok' => $trace !== null, 'data' => $trace], $trace ? 200 : 404);
    }

    public function opac(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', 2026);
        $divId = $request->filled('division_id') ? (int) $request->query('division_id') : null;
        $deptId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $lineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        return response()->json([
            'ok' => true,
            'year' => $year,
            'divisions' => Division::all(['id', 'code', 'name']),
            'departments' => Department::all(['id', 'division_id', 'code', 'name']),
            'production_lines' => ProductionLine::all(['id', 'code', 'name']),
            'report' => $this->opacReport->build($year, $divId, $deptId, $lineId),
        ]);
    }

    public function kpiTargets(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', 2026);
        $deptId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $lineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        $periods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $kpis = Kpi::when($deptId, fn ($q) => $q->where('department_id', $deptId))
            ->when($lineId, fn ($q) => $q->where('production_line_id', $lineId))
            ->active()
            ->get();

        $targets = KpiTarget::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $periods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $items = $kpis->map(function (Kpi $k) use ($periods, $targets) {
            $byP = ($targets->get($k->id) ?? collect())->keyBy('kpi_period_id');
            $monthly = [];
            for ($m = 1; $m <= 12; $m++) {
                $p = $periods->get($m);
                $monthly[$m] = $p ? ($byP->get($p->id)?->target_value ?? $k->default_target) : $k->default_target;
            }

            return [
                'kpi_id' => $k->id,
                'code' => $k->code,
                'name' => $k->name,
                'unit' => $k->unit,
                'polarity' => $k->polarity,
                'monthly_targets' => $monthly,
            ];
        });

        return response()->json(['ok' => true, 'year' => $year, 'items' => $items]);
    }

    public function kpiTargetStore(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            abort_unless(
                $user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve'),
                403,
                'Anda tidak memiliki izin mengubah target KPI.'
            );
        }

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.kpi_code' => ['required', 'string'],
            'items.*.department_code' => ['nullable', 'string'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.monthly_targets' => ['required', 'array'],
        ]);

        $year = (int) $validated['year'];
        $visibleDeptIds = $user?->visibleDepartmentIds();
        $updated = 0;

        DB::transaction(function () use ($validated, $year, $visibleDeptIds, &$updated) {
            $periods = [];
            for ($m = 1; $m <= 12; $m++) {
                $periods[$m] = KpiPeriod::forDate($year, $m);
            }

            foreach ($validated['items'] as $item) {
                $kpiQuery = Kpi::where('code', $item['kpi_code']);
                if (! empty($item['department_code'])) {
                    $kpiQuery->whereHas('department', fn ($q) => $q->where('code', $item['department_code']));
                }
                $kpi = $kpiQuery->first();
                if (! $kpi) {
                    continue;
                }
                if ($visibleDeptIds !== null && ! in_array($kpi->department_id, $visibleDeptIds, true)) {
                    abort(403, 'Anda tidak berhak mengubah target KPI departemen lain.');
                }
                if (! empty($item['unit'])) {
                    $kpi->update(['unit' => mb_substr((string) $item['unit'], 0, 30)]);
                }
                foreach ($item['monthly_targets'] as $m => $val) {
                    $month = (int) $m;
                    if ($month < 1 || $month > 12 || $val === null || $val === '') {
                        continue;
                    }
                    if ($periods[$month]->status === PeriodStatus::Locked) {
                        continue;
                    }
                    KpiTarget::updateOrCreate(
                        ['kpi_id' => $kpi->id, 'kpi_period_id' => $periods[$month]->id],
                        ['target_value' => (float) $val]
                    );
                    $updated++;
                }
            }
        });

        return response()->json(['ok' => true, 'year' => $year, 'cells_updated' => $updated]);
    }

    public function meetingsAudits(Request $request): JsonResponse
    {
        $this->meetingNotif->syncDueDateNotifications();

        $items = MeetingAudit::with('actionItems.department')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('meeting_date')
            ->limit(50)
            ->get();

        return response()->json(['ok' => true, 'data' => $items]);
    }

    public function meetingAuditStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:meeting,iso_9001,iso_14001,audit_customer'],
            'title' => ['required', 'string', 'max:200'],
            'meeting_date' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:120'],
            'auditor_or_leader' => ['nullable', 'string', 'max:120'],
            'agenda' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'department_ids' => ['nullable', 'array'],
            'items' => ['nullable', 'array'],
        ]);

        $prefix = match ($validated['type']) {
            'iso_9001' => 'AUD9001',
            'iso_14001' => 'AUD14001',
            'audit_customer' => 'AUDCUST',
            default => 'MOM',
        };
        $year = date('Y', strtotime($validated['meeting_date']));
        $code = sprintf('%s-%s-%03d', $prefix, $year, MeetingAudit::where('code', 'like', "{$prefix}-{$year}-%")->count() + 1);

        $ma = DB::transaction(function () use ($validated, $code) {
            $ma = MeetingAudit::create([
                'code' => $code,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'meeting_date' => $validated['meeting_date'],
                'location' => $validated['location'] ?? null,
                'auditor_or_leader' => $validated['auditor_or_leader'] ?? null,
                'agenda' => $validated['agenda'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'department_ids' => $validated['department_ids'] ?? [],
                'status' => ! empty($validated['items']) ? 'in_progress' : 'scheduled',
                'created_by' => Auth::id(),
            ]);

            $no = 1;
            foreach ($validated['items'] ?? [] as $row) {
                if (empty($row['topic_or_clause']) && empty($row['action_plan'])) {
                    continue;
                }
                MeetingActionItem::create([
                    'meeting_audit_id' => $ma->id,
                    'item_no' => $no++,
                    'topic_or_clause' => $row['topic_or_clause'] ?? $row['action_plan'],
                    'category' => $row['category'] ?? 'Tindak Lanjut',
                    'action_plan' => $row['action_plan'] ?? $row['topic_or_clause'],
                    'department_id' => $row['department_id'] ?? null,
                    'pic_name' => $row['pic_name'] ?? 'PIC Bagian',
                    'due_date' => $row['due_date'] ?? $validated['meeting_date'],
                    'status' => 'open',
                    'progress_pct' => 0,
                ]);
            }

            $this->meetingNotif->notifyRelatedDepartments($ma);
            $this->meetingNotif->syncDueDateNotifications();

            return $ma->load('actionItems');
        });

        return response()->json(['ok' => true, 'data' => $ma], 201);
    }

    public function actionItemUpdate(Request $request, MeetingActionItem $actionItem): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,in_progress,closed'],
            'progress_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $closed = $validated['status'] === 'closed';
        $actionItem->update([
            'status' => $validated['status'],
            'progress_pct' => $closed ? 100 : (int) $validated['progress_pct'],
            'closing_notes' => $validated['closing_notes'] ?? $actionItem->closing_notes,
            'closed_at' => $closed ? now() : null,
            'closed_by' => $closed ? Auth::id() : null,
        ]);

        return response()->json(['ok' => true, 'data' => $actionItem->fresh()]);
    }

    public function signatures(Request $request): JsonResponse
    {
        $sigs = DigitalSignature::active()
            ->when($request->filled('document_type'), fn ($q) => $q->where('document_type', $request->query('document_type')))
            ->orderByDesc('signed_at')
            ->limit(50)
            ->get(['id', 'document_type', 'document_id', 'document_label', 'slot_key', 'slot_label', 'signer_name', 'signer_title', 'signature_hash', 'signed_at']);

        return response()->json(['ok' => true, 'data' => $sigs]);
    }

    public function signatureVerify(string $hash): JsonResponse
    {
        $sig = $this->sigService->verify($hash);

        return response()->json([
            'ok' => $sig !== null,
            'valid' => $sig ? $sig->isValid() : false,
            'signature' => $sig ? [
                'document_type' => $sig->document_type,
                'document_label' => $sig->document_label,
                'slot_label' => $sig->slot_label,
                'signer_name' => $sig->signer_name,
                'signer_title' => $sig->signer_title,
                'signed_at' => $sig->signed_at->toIso8601String(),
                'hash' => $sig->signature_hash,
            ] : null,
        ], $sig ? 200 : 404);
    }

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:600'],
            'year' => ['nullable', 'integer'],
            'month' => ['nullable', 'integer'],
            'line' => ['nullable', 'string', 'max:12'],
        ]);

        $res = $this->epiChat->answer(
            question: $validated['message'],
            year: (int) ($validated['year'] ?? 2026),
            month: (int) ($validated['month'] ?? 11),
            activeLine: (string) ($validated['line'] ?? 'ALL'),
            referenceDate: Carbon::now()->startOfDay(),
            userName: (string) (Auth::user()?->name ?? 'AI Client'),
            user: Auth::user(),
        );

        return response()->json($res);
    }

    private function stdParams(): array
    {
        return [
            ['name' => 'year', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 2026]],
            ['name' => 'month', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 11]],
            ['name' => 'line', 'in' => 'query', 'schema' => ['type' => 'string', 'default' => 'ALL']],
        ];
    }
}
