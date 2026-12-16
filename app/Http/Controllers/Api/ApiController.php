<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActualStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\SalesTargetMonthly;
use App\Models\SuratPermintaanPerbaikan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ErpSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ApiController extends Controller
{
    public function __construct(
        private readonly ErpSyncService $erpSyncService,
    ) {}

    /* ========================================================================
       AUTENTIKASI
       ======================================================================== */

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'errors' => $validator->errors()], 422);
        }

        if (! Auth::attempt($request->only('email', 'password'))) {
            return response()->json(['ok' => false, 'message' => 'Email atau password salah.'], 401);
        }

        if (! Auth::user()->is_active) {
            Auth::logout();

            return response()->json(['ok' => false, 'message' => 'Akun Anda dinonaktifkan. Hubungi administrator.'], 403);
        }

        $request->session()->regenerate();

        $user = Auth::user();

        return response()->json([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value,
                'department' => $user->department?->name,
                'division' => $user->division?->name,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true, 'message' => 'Berhasil logout.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value,
                'department' => $user->department?->name,
                'division' => $user->division?->name,
                'is_active' => $user->is_active,
            ],
        ]);
    }

    /* ========================================================================
       KPI
       ======================================================================== */

    public function kpiPeriods(Request $request): JsonResponse
    {
        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->get();

        return response()->json([
            'ok' => true,
            'data' => $periods,
        ]);
    }

    public function kpis(Request $request): JsonResponse
    {
        $visibleDeptIds = $request->user()?->visibleDepartmentIds();
        $query = Kpi::with(['department.division', 'productionLine'])
            ->when($visibleDeptIds !== null, fn ($q) => $q->whereIn('department_id', $visibleDeptIds));

        if ($request->filled('department')) {
            $department = trim($request->string('department')->toString());
            $query->whereHas('department', function ($q) use ($department) {
                $q->where('code', $department);
            });
        }
        if ($request->filled('code')) {
            $code = trim($request->string('code')->toString());
            $query->where('code', 'like', "%{$code}%");
        }

        $kpis = $query->orderBy('code')->get();

        return response()->json([
            'ok' => true,
            'data' => $kpis,
        ]);
    }

    public function kpiActuals(Request $request): JsonResponse
    {
        $visibleDeptIds = $request->user()?->visibleDepartmentIds();
        $query = KpiActual::with(['kpi.department', 'submitter', 'reviewer'])
            ->when($visibleDeptIds !== null, fn ($q) => $q->whereHas('kpi', fn ($sub) => $sub->whereIn('department_id', $visibleDeptIds)));

        if ($periodId = $request->integer('period_id')) {
            $query->where('kpi_period_id', $periodId);
        }
        if ($kpiId = $request->integer('kpi_id')) {
            $query->where('kpi_id', $kpiId);
        }
        if ($request->filled('status')) {
            $status = trim($request->string('status')->toString());
            $query->where('status', $status);
        }

        $actuals = $query->latest()->paginate($request->integer('per_page', 15));

        return response()->json([
            'ok' => true,
            'data' => $actuals->items(),
            'pagination' => [
                'current_page' => $actuals->currentPage(),
                'last_page' => $actuals->lastPage(),
                'per_page' => $actuals->perPage(),
                'total' => $actuals->total(),
            ],
        ]);
    }

    /**
     * Menyimpan realisasi KPI dengan aturan yang sama seperti input web:
     * penginput departemen sendiri, periode terbuka, dan realisasi yang sudah diajukan/disetujui tidak ditimpa.
     * Status hanya boleh draft atau submitted; persetujuan tetap lewat alur approval.
     */
    public function kpiActualStore(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'kpi_id' => ['required', 'exists:kpis,id'],
            'kpi_period_id' => ['required', 'exists:kpi_periods,id'],
            'actual_value' => ['required', 'numeric'],
            'note' => ['nullable', 'string', 'max:1000'],
            'status' => ['nullable', Rule::in([ActualStatus::Draft->value, ActualStatus::Submitted->value])],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        $kpi = Kpi::findOrFail($request->integer('kpi_id'));
        $period = KpiPeriod::findOrFail($request->integer('kpi_period_id'));

        if (! $user->canInputFor($kpi->department_id)) {
            return response()->json(['ok' => false, 'message' => 'Anda tidak berhak menginput KPI departemen ini.'], 403);
        }

        if (! $period->allowsInput()) {
            return response()->json(['ok' => false, 'message' => 'Periode sudah ditutup/terkunci. Realisasi tidak dapat diubah.'], 422);
        }

        $existing = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();

        if ($existing && ! $existing->isEditable()) {
            return response()->json(['ok' => false, 'message' => 'Realisasi sudah diajukan atau disetujui dan tidak dapat diubah.'], 409);
        }

        $submit = $request->input('status') === ActualStatus::Submitted->value;

        $actual = KpiActual::updateOrCreate(
            [
                'kpi_id' => $kpi->id,
                'kpi_period_id' => $period->id,
            ],
            [
                'actual_value' => $request->actual_value,
                'note' => $request->note,
                'source' => 'api',
                'status' => $submit ? ActualStatus::Submitted : ActualStatus::Draft,
                'submitted_by' => $submit ? $user->id : null,
                'submitted_at' => $submit ? now() : null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ]
        );

        AuditLogger::log('update', $period, "Menyimpan realisasi KPI {$kpi->code} periode {$period->label} melalui API");

        return response()->json([
            'ok' => true,
            'data' => $actual,
            'message' => 'Realisasi KPI berhasil disimpan.',
        ], 201);
    }

    public function kpiTargets(Request $request): JsonResponse
    {
        $visibleDeptIds = $request->user()?->visibleDepartmentIds();
        $query = KpiTarget::with(['kpi.department', 'period'])
            ->when($visibleDeptIds !== null, fn ($q) => $q->whereHas('kpi', fn ($sub) => $sub->whereIn('department_id', $visibleDeptIds)));

        if ($kpiId = $request->integer('kpi_id')) {
            $query->where('kpi_id', $kpiId);
        }
        if ($periodId = $request->integer('period_id')) {
            $query->where('kpi_period_id', $periodId);
        }

        $targets = $query->get();

        return response()->json([
            'ok' => true,
            'data' => $targets,
        ]);
    }

    /* ========================================================================
       SALES TARGET
       ======================================================================== */

    public function salesTargets(Request $request): JsonResponse
    {
        $query = SalesTargetMonthly::with('department');

        if ($year = $request->integer('year')) {
            $query->where('year', $year);
        }
        if ($month = $request->integer('month')) {
            $query->where('month', $month);
        }
        if ($departmentId = $request->integer('department_id')) {
            $query->where('department_id', $departmentId);
        }

        $targets = $query->orderBy('year')->orderBy('month')->get();

        return response()->json([
            'ok' => true,
            'data' => $targets,
        ]);
    }

    public function salesTargetStore(Request $request): JsonResponse
    {
        Gate::authorize('create', SalesTargetMonthly::class);

        $validator = Validator::make($request->all(), [
            'department_id' => ['required', 'exists:departments,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'target_value' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'errors' => $validator->errors()], 422);
        }

        $target = SalesTargetMonthly::updateOrCreate(
            [
                'department_id' => $request->department_id,
                'year' => $request->year,
                'month' => $request->month,
            ],
            [
                'target_value' => $request->target_value,
                'note' => $request->note,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
            ]
        );

        return response()->json([
            'ok' => true,
            'data' => $target,
            'message' => 'Target penjualan berhasil disimpan.',
        ], 201);
    }

    /* ========================================================================
       SURAT PERMINTAAN PERBAIKAN (Repair Order)
       ======================================================================== */

    public function suratPermintaanPerbaikan(Request $request): JsonResponse
    {
        $query = SuratPermintaanPerbaikan::with(['requester', 'dimintaBy', 'diperiksaBy', 'diterimaBy', 'jobs', 'spareparts']);

        if ($status = $request->string('status')) {
            $query->where('status', $status);
        }
        if ($line = $request->string('dari_line')) {
            $query->where('dari_line', $line);
        }
        if ($dateFrom = $request->date('date_from')) {
            $query->whereDate('tanggal_request', '>=', $dateFrom);
        }
        if ($dateTo = $request->date('date_to')) {
            $query->whereDate('tanggal_request', '<=', $dateTo);
        }

        $orders = $query->latest()->paginate($request->integer('per_page', 15));

        return response()->json([
            'ok' => true,
            'data' => $orders->items(),
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function suratPermintaanPerbaikanStore(Request $request): JsonResponse
    {
        Gate::authorize('create', SuratPermintaanPerbaikan::class);

        $validator = Validator::make($request->all(), [
            'nomor' => ['required', 'string', 'max:60', 'unique:repair_orders,nomor'],
            'tanggal_request' => ['required', 'date'],
            'waktu_request' => ['required', 'string', 'max:10'],
            'kepada' => ['required', 'string', 'max:60'],
            'dari_line' => ['required', 'string', 'max:40'],
            'nama_alat' => ['nullable', 'string', 'max:255'],
            'detail' => ['nullable', 'string'],
            'penyebab' => ['nullable', 'string'],
            'commitment_date' => ['nullable', 'date', 'after_or_equal:tanggal_request'],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $order = SuratPermintaanPerbaikan::create(array_merge($validator->all(), [
                'nomor' => strtoupper(trim($request->nomor)),
                'requester_id' => Auth::id(),
                'status' => 'Menunggu Pemeriksa',
            ]));

            return response()->json([
                'ok' => true,
                'data' => $order,
                'message' => 'Surat Permintaan Perbaikan berhasil dibuat.',
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function suratPermintaanPerbaikanShow(Request $request, int $id): JsonResponse
    {
        $order = SuratPermintaanPerbaikan::with(['jobs', 'spareparts', 'photos', 'workers', 'reschedules'])->find($id);

        if (! $order) {
            return response()->json(['ok' => false, 'message' => 'Data tidak ditemukan.'], 404);
        }

        if (! Gate::allows('view', $order)) {
            return response()->json(['ok' => false, 'message' => 'Akses ditolak.'], 403);
        }

        return response()->json([
            'ok' => true,
            'data' => $order,
        ]);
    }

    /* ========================================================================
       MASTER DATA
       ======================================================================== */

    public function departments(Request $request): JsonResponse
    {
        $query = Department::with('division');

        if ($divisionId = $request->integer('division_id')) {
            $query->where('division_id', $divisionId);
        }
        if ($isActive = $request->boolean('is_active', true)) {
            $query->where('is_active', $isActive);
        }

        $departments = $query->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'ok' => true,
            'data' => $departments,
        ]);
    }

    public function divisions(Request $request): JsonResponse
    {
        $query = Division::query();

        if ($isActive = $request->boolean('is_active', true)) {
            $query->where('is_active', $isActive);
        }

        $divisions = $query->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'ok' => true,
            'data' => $divisions,
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::with(['division', 'department']);

        if ($role = $request->string('role')) {
            $query->where('role', $role);
        }
        if ($isActive = $request->boolean('is_active', true)) {
            $query->where('is_active', $isActive);
        }

        $users = $query->orderBy('name')->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value,
                'role_label' => $user->role?->label(),
                'department' => $user->department?->name,
                'division' => $user->division?->name,
                'is_active' => $user->is_active,
            ];
        });

        return response()->json([
            'ok' => true,
            'data' => $users,
        ]);
    }

    /* ========================================================================
       DASHBOARD & REPORT
       ======================================================================== */

    public function dashboardSummary(Request $request): JsonResponse
    {
        $summary = [
            'total_kpi_actuals' => KpiActual::count(),
            'total_surat_perintaan' => SuratPermintaanPerbaikan::count(),
            'total_departments' => Department::count(),
            'total_divisions' => Division::count(),
            'total_users' => User::count(),
            'periods' => KpiPeriod::count(),
        ];

        return response()->json([
            'ok' => true,
            'data' => $summary,
        ]);
    }

    public function kpiReport(Request $request): JsonResponse
    {
        $year = $request->integer('year', now()->year);
        $month = $request->integer('month', now()->month);

        $period = KpiPeriod::where('year', $year)->where('month', $month)->first();

        if (! $period) {
            return response()->json([
                'ok' => false,
                'message' => 'Periode tidak ditemukan.',
            ], 404);
        }

        $report = Kpi::with(['department', 'actuals' => function ($q) use ($period) {
            $q->where('kpi_period_id', $period->id);
        }])->get()->map(function ($kpi) use ($period) {
            $actual = $kpi->actuals->first();

            return [
                'kpi_code' => $kpi->code,
                'kpi_name' => $kpi->name,
                'department' => $kpi->department?->name,
                'unit' => $kpi->unit,
                'target' => $kpi->targetFor($period),
                'actual' => $actual?->actual_value,
                'status' => $actual?->status,
                'note' => $actual?->note,
            ];
        });

        return response()->json([
            'ok' => true,
            'period' => $period,
            'data' => $report,
        ]);
    }

    /* ========================================================================
       ERP SYNC ON-DEMANG (WebSocket-triggered)
       ======================================================================== */

    public function erpSyncNow(Request $request): JsonResponse
    {
        // Production menarik data lewat jadwal otomatis, bukan lewat pemicu manual.
        abort_if(app()->isProduction(), 404);

        $periodId = $request->integer('period_id');
        $period = $periodId ? KpiPeriod::find($periodId) : KpiPeriod::resolve();

        if (! $period) {
            return response()->json([
                'ok' => false,
                'message' => 'Periode tidak ditemukan.',
            ], 404);
        }

        $result = $this->erpSyncService->syncPeriod($period, [
            'kpi_codes' => $request->input('kpi_codes'),
            'line' => $request->input('line'),
            'approve' => (bool) $request->boolean('approve', false),
            'dry_run' => (bool) $request->boolean('dry_run', false),
            'force' => (bool) $request->boolean('force', false),
        ]);

        return response()->json([
            'ok' => true,
            'period' => $period->label,
            'data' => $result,
            'message' => 'Sinkronisasi ERP diajarkan. Hasil akan dikirim melalui WebSocket.',
        ]);
    }
}
