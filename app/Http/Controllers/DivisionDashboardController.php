<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\User;
use App\Services\GaDashboardService;
use App\Services\KpiScoringService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DivisionDashboardController extends Controller
{
    public function division(Request $request, Division $division, KpiScoringService $scoring): View
    {
        $user = $request->user();
        $visibleDeptIds = $user->visibleDepartmentIds();
        if ($visibleDeptIds !== null) {
            $allowedInDivision = $division->departments()->whereIn('id', $visibleDeptIds)->exists();
            abort_unless($allowedInDivision, 403, 'Anda tidak memiliki akses ke dashboard divisi ini.');
        }

        $division->load([
            'departments' => fn ($q) => $q->where('is_active', true)
                ->when($visibleDeptIds !== null, fn ($sub) => $sub->whereIn('id', $visibleDeptIds))
                ->withCount('kpis')
                ->orderBy('sort_order'),
        ]);

        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->get();
        $selectedPeriod = $request->filled('period_id')
            ? $periods->firstWhere('id', (int) $request->input('period_id'))
            : $periods->first();

        $deptIds = $division->departments->pluck('id');
        $kpis = Kpi::whereIn('department_id', $deptIds)->where('is_active', true)->get();

        $employees = $this->fetchKaryawanForDivision($division->code);
        $localUsers = User::where('division_id', $division->id)->orderBy('name')->get();

        $deptCards = $division->departments->map(function (Department $dept) use ($kpis, $selectedPeriod, $scoring) {
            $deptKpis = $kpis->where('department_id', $dept->id);
            $summary = $selectedPeriod ? $scoring->departmentSummary($dept, $selectedPeriod) : null;
            $filledCount = $summary ? (int) $summary['filled_count'] : 0;
            $avgScore = ($summary && $filledCount > 0) ? round((float) $summary['score'], 1) : null;
            $deptEmployees = $this->fetchKaryawanForDepartment($dept->code);

            return [
                'department' => $dept,
                'kpi_count' => $deptKpis->count(),
                'filled_count' => $filledCount,
                'avg_score' => $avgScore,
                'employee_count' => $deptEmployees->count(),
                'modules' => $this->departmentModules($dept),
            ];
        });

        $hrdCharts = strtoupper($division->code) === 'HRGA'
            ? $this->buildHrdCharts($selectedPeriod)
            : null;

        return view('divisions.dashboard', [
            'division' => $division,
            'deptCards' => $deptCards,
            'divisionModules' => $this->divisionModules($division),
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'totalKpis' => $kpis->count(),
            'employees' => $employees,
            'localUsers' => $localUsers,
            'hrdCharts' => $hrdCharts,
        ]);
    }

    public function department(Request $request, Department $department, KpiScoringService $scoring): View
    {
        $user = $request->user();
        $visibleDeptIds = $user->visibleDepartmentIds();
        if ($visibleDeptIds !== null) {
            abort_unless(in_array($department->id, $visibleDeptIds, true), 403, 'Anda tidak memiliki akses ke dashboard departemen ini.');
        }

        $department->load('division');

        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->get();
        $selectedPeriod = $request->filled('period_id')
            ? $periods->firstWhere('id', (int) $request->input('period_id'))
            : $periods->first();

        $kpis = Kpi::where('department_id', $department->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $actualsByKpi = collect();
        if ($selectedPeriod && $kpis->isNotEmpty()) {
            $actualsByKpi = KpiActual::where('kpi_period_id', $selectedPeriod->id)
                ->whereIn('kpi_id', $kpis->pluck('id'))
                ->get()
                ->keyBy('kpi_id');
        }

        $employees = $this->fetchKaryawanForDepartment($department->code);
        $localUsers = User::where('department_id', $department->id)->orderBy('name')->get();
        $modules = $this->departmentModules($department);

        $totalWeight = round((float) $kpis->sum('weight'), 2);
        $summary = $selectedPeriod ? $scoring->departmentSummary($department, $selectedPeriod) : null;
        $filledCount = $summary ? (int) $summary['filled_count'] : $kpis->filter(fn ($k) => $actualsByKpi->has($k->id))->count();
        $totalScore = $summary ? round((float) $summary['score'], 2) : 0.0;

        $gaDashboard = strtoupper($department->code) === 'SHE'
            ? app(GaDashboardService::class)->build()
            : null;

        return view('departments.dashboard', [
            'department' => $department,
            'kpis' => $kpis,
            'actualsByKpi' => $actualsByKpi,
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'employees' => $employees,
            'localUsers' => $localUsers,
            'modules' => $modules,
            'totalWeight' => $totalWeight,
            'filledCount' => $filledCount,
            'totalScore' => $totalScore,
            'gaDashboard' => $gaDashboard,
        ]);
    }

    /**
     * Hitung 3 grafik SDM (Jumlah Karyawan Aktif per Bulan, Demografi Umur, Demografi Masa Kerja)
     * untuk ditampilkan di Dashboard Divisi HRD & GA.
     */
    private function buildHrdCharts(?KpiPeriod $selectedPeriod): array
    {
        $now = now('Asia/Jakarta');
        $year = $selectedPeriod && $selectedPeriod->year <= (int) $now->year
            ? (int) $selectedPeriod->year
            : (int) $now->year;
        $month = $selectedPeriod && $selectedPeriod->year <= (int) $now->year
            ? (int) $selectedPeriod->month
            : (int) $now->month;

        $monthlyHeadcount = [];
        $ageDemographics = [];
        $tenureDemographics = [];

        try {
            if (! $this->erpReachable()) {
                return [
                    'year' => $year,
                    'month' => $month,
                    'monthlyHeadcount' => [],
                    'ageDemographics' => [],
                    'tenureDemographics' => [],
                ];
            }

            $allEmp = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->get(['tgl_lahir', 'keterangan', 'waktu_bergabung', 'tgl_berakhir_kontrak', 'updated_at']);

            $selectedEnd = Carbon::create($year, $month, 1)->endOfMonth();

            $resolveDates = function ($e) {
                $joinDate = null;
                if (! empty($e->waktu_bergabung)) {
                    try {
                        $joinDate = Carbon::parse((string) $e->waktu_bergabung)->startOfDay();
                    } catch (\Throwable) {
                    }
                }
                $isCurrActive = strtoupper(trim((string) ($e->keterangan ?? ''))) === 'AKTIF';
                $endDate = null;
                if (! $isCurrActive) {
                    $rawEnd = $e->tgl_berakhir_kontrak ?: ($e->updated_at ?: null);
                    if ($rawEnd) {
                        try {
                            $endDate = Carbon::parse((string) $rawEnd)->startOfDay();
                        } catch (\Throwable) {
                        }
                    }
                }

                return [$joinDate, $isCurrActive, $endDate];
            };

            $isActiveAt = function ($e, Carbon $asOf) use ($resolveDates): bool {
                [$joinDate, $isCurrActive, $endDate] = $resolveDates($e);
                if ($joinDate && $joinDate->gt($asOf)) {
                    return false;
                }
                if ($isCurrActive) {
                    return true;
                }

                return $endDate ? $endDate->gt($asOf) : false;
            };

            $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
            for ($mo = 1; $mo <= 12; $mo++) {
                $mStart = Carbon::create($year, $mo, 1)->startOfMonth();
                $mEnd = Carbon::create($year, $mo, 1)->endOfMonth();
                $activeCnt = $allEmp->filter(fn ($e) => $isActiveAt($e, $mEnd))->count();
                $joinedCnt = $allEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
                    [$joinDate] = $resolveDates($e);

                    return $joinDate && $joinDate->between($mStart, $mEnd);
                })->count();
                $leftCnt = $allEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
                    [, $isCurrActive, $endDate] = $resolveDates($e);

                    return ! $isCurrActive && $endDate && $endDate->between($mStart, $mEnd);
                })->count();

                $monthlyHeadcount[] = [
                    'month' => $mo,
                    'label' => $monthNames[$mo],
                    'active' => $activeCnt,
                    'joined' => $joinedCnt,
                    'left' => $leftCnt,
                ];
            }

            $activeList = $allEmp->filter(fn ($e) => $isActiveAt($e, $selectedEnd))->values();

            $ageBuckets = [
                '< 20 th' => 0, '20–24 th' => 0, '25–29 th' => 0, '30–34 th' => 0,
                '35–39 th' => 0, '40–44 th' => 0, '45–49 th' => 0, '50–54 th' => 0,
                '55–59 th' => 0, '>= 60 th' => 0,
            ];
            $tenureBuckets = ['< 1 th' => 0, '1–3 th' => 0, '3–5 th' => 0, '5–10 th' => 0, '> 10 th' => 0];

            foreach ($activeList as $ae) {
                if (! empty($ae->tgl_lahir)) {
                    try {
                        $age = Carbon::parse((string) $ae->tgl_lahir)->diffInYears($selectedEnd);
                        if ($age < 20) {
                            $ageBuckets['< 20 th']++;
                        } elseif ($age <= 24) {
                            $ageBuckets['20–24 th']++;
                        } elseif ($age <= 29) {
                            $ageBuckets['25–29 th']++;
                        } elseif ($age <= 34) {
                            $ageBuckets['30–34 th']++;
                        } elseif ($age <= 39) {
                            $ageBuckets['35–39 th']++;
                        } elseif ($age <= 44) {
                            $ageBuckets['40–44 th']++;
                        } elseif ($age <= 49) {
                            $ageBuckets['45–49 th']++;
                        } elseif ($age <= 54) {
                            $ageBuckets['50–54 th']++;
                        } elseif ($age <= 59) {
                            $ageBuckets['55–59 th']++;
                        } else {
                            $ageBuckets['>= 60 th']++;
                        }
                    } catch (\Throwable) {
                    }
                }
                if (! empty($ae->waktu_bergabung)) {
                    try {
                        $yrs = Carbon::parse((string) $ae->waktu_bergabung)->floatDiffInYears($selectedEnd);
                        if ($yrs < 1) {
                            $tenureBuckets['< 1 th']++;
                        } elseif ($yrs < 3) {
                            $tenureBuckets['1–3 th']++;
                        } elseif ($yrs < 5) {
                            $tenureBuckets['3–5 th']++;
                        } elseif ($yrs <= 10) {
                            $tenureBuckets['5–10 th']++;
                        } else {
                            $tenureBuckets['> 10 th']++;
                        }
                    } catch (\Throwable) {
                    }
                }
            }

            foreach ($ageBuckets as $lbl => $cnt) {
                $ageDemographics[] = ['label' => $lbl, 'count' => $cnt];
            }
            foreach ($tenureBuckets as $lbl => $cnt) {
                $tenureDemographics[] = ['label' => $lbl, 'count' => $cnt];
            }
        } catch (\Throwable) {
        }

        return [
            'year' => $year,
            'month' => $month,
            'monthlyHeadcount' => $monthlyHeadcount,
            'ageDemographics' => $ageDemographics,
            'tenureDemographics' => $tenureDemographics,
        ];
    }

    /**
     * Pre-flight: cek ketersediaan MySQL ERP dengan socket 1.5 detik.
     * Hasil di-cache 60 detik agar satu halaman tidak membuka koneksi
     * berulang ke ERP yang offline (fatal max_execution_time).
     */
    private function erpReachable(): bool
    {
        $host = (string) config('database.connections.epindo_master.host', '192.168.1.121');
        $port = (int) config('database.connections.epindo_master.port', 3306);

        return cache()->remember("erp_reachable_{$host}_{$port}", 60, function () use ($host, $port) {
            $fp = @fsockopen($host, $port, $errno, $errstr, 1.5);
            if (is_resource($fp)) {
                fclose($fp);

                return true;
            }

            return false;
        });
    }

    private function fetchKaryawanForDivision(string $divCode): Collection
    {
        try {
            if (! $this->erpReachable()) {
                return collect();
            }

            $q = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->orderBy('lane')
                ->orderBy('jabatan')
                ->orderBy('nama');

            match (strtoupper($divCode)) {
                'PROD' => $q->where('divisi', 'PRODUKSI'),
                'MNT' => $q->where('divisi', 'MAINTENANCE'),
                'MSQA' => $q->where('divisi', 'QA, QC, WAREHOUSE'),
                'MKT-CSO' => $q->where('divisi', 'MARKETING, CSO'),
                'ADM' => $q->where('divisi', 'ADMINISTRASI'),
                'HRGA' => $q->where('divisi', 'HCM'),
                default => $q->whereRaw('1 = 0'),
            };

            return $q->get(['id', 'nik', 'nama', 'jabatan', 'lane', 'sub_departemen', 'divisi', 'status']);
        } catch (\Throwable) {
            return collect();
        }
    }

    private function fetchKaryawanForDepartment(string $deptCode): Collection
    {
        try {
            if (! $this->erpReachable()) {
                return collect();
            }

            $q = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->orderBy('jabatan')
                ->orderBy('nama');

            $code = strtoupper($deptCode);
            match ($code) {
                'PZ6', 'PZIR', 'PN1', 'PBR', 'PEN' => $q->where('lane', $code),
                'PHC' => $q->whereIn('lane', ['PHC', 'PHC1']),
                'ENG' => $q->whereIn('lane', ['ENGINEER', 'UTILITY']),
                'IT' => $q->where('sub_departemen', 'like', '%IT%'),
                'MNT' => $q->where('divisi', 'MAINTENANCE'),
                'QA' => $q->whereIn('lane', ['QA', 'QC']),
                'IFD' => $q->whereIn('lane', ['WAREHOUSE', 'SR']),
                'MKT' => $q->where('lane', 'MARKETING'),
                'CSO' => $q->where('lane', 'CSO'),
                'PUR' => $q->where('lane', 'PURCHASING'),
                'FIN' => $q->whereIn('lane', ['FINANCE', 'ACCOUNTING', 'FAKTUR']),
                'HRD' => $q->where('divisi', 'HCM')->where(function ($s) {
                    $s->where('lane', '!=', 'SECURITY')->orWhereNull('lane');
                }),
                'SHE' => $q->whereIn('lane', ['GA', 'SECURITY']),
                default => $q->where('lane', $code),
            };

            return $q->get(['id', 'nik', 'nama', 'jabatan', 'lane', 'sub_departemen', 'divisi', 'status']);
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @return array<int, array{label: string, desc: string, url: string, color: string}>
     */
    private function divisionModules(Division $division): array
    {
        $code = strtoupper($division->code);
        $modules = [
            ['label' => 'Laporan KPI Divisi', 'desc' => 'Rekap KPI seluruh departemen di '.$division->name, 'url' => route('reports.index', ['division' => $division->id]), 'color' => 'bg-violet-50 text-violet-700 border-violet-200'],
            ['label' => 'Performa Keuangan Divisi', 'desc' => 'Pendapatan, biaya & margin divisi', 'url' => route('division-performance'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
            ['label' => 'Laporan OPAC Divisi', 'desc' => 'Objective Plan Activity terfilter divisi', 'url' => route('opac.index', ['division_id' => $division->id]), 'color' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'],
            ['label' => 'Schedule Maintenance', 'desc' => 'Master Schedule Preventive Maintenance 1 Tahun', 'url' => route('preventive-maintenance.index').'#master-schedule', 'color' => 'bg-sky-50 text-sky-700 border-sky-200'],
        ];

        if ($code === 'PROD') {
            $modules[] = ['label' => 'Portal Manager', 'desc' => 'Portal Manager Home SPV Divisi Produksi', 'url' => route('manager.home-spv'), 'color' => 'bg-teal-50 text-teal-700 border-teal-200'];
            $modules[] = ['label' => 'Dashboard Utility', 'desc' => 'Monitoring Air, Listrik, Solar & CNG', 'url' => route('utility.index'), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
        } elseif ($code === 'MNT') {
            $modules[] = ['label' => 'Machine Performance', 'desc' => 'Analisis MTBF, MTTR & Top 10 Mesin', 'url' => route('dashboard.delay'), 'color' => 'bg-rose-50 text-rose-700 border-rose-200'];
            $modules[] = ['label' => 'Preventive Maintenance', 'desc' => 'Master Schedule, Checksheet & History Mesin', 'url' => route('preventive-maintenance.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Manajemen Sparepart', 'desc' => 'Stok & mutasi sparepart mesin', 'url' => route('spareparts.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'MKT-CSO') {
            $modules[] = ['label' => 'Incoming & Buffing', 'desc' => 'Incoming customer, subcont & check card', 'url' => route('incoming.index'), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
            $modules[] = ['label' => 'CBD Calculator', 'desc' => 'Kalkulator cost breakdown penawaran', 'url' => route('cbd.index'), 'color' => 'bg-amber-50 text-amber-700 border-amber-200'];
            $modules[] = ['label' => 'Marketing & CSO', 'desc' => 'Part Regular, New Part & kontrol CSO', 'url' => route('marketing-cso.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        }

        if ((int) $division->id === 3 || str_contains($code, 'QA') || $division->departments->contains(fn ($d) => strtoupper((string) $d->code) === 'QA')) {
            $modules[] = ['label' => 'QA Schedule & Analisa', 'desc' => 'SST, Thickness, CASS, Analisa Chemical, Audit & Meeting (JIS)', 'url' => route('qa-schedule.index'), 'color' => 'bg-blue-50 text-blue-700 border-blue-200'];
        }

        return $modules;
    }

    /**
     * @return array<int, array{label: string, desc: string, url: string, color: string}>
     */
    private function departmentModules(Department $department): array
    {
        $code = strtoupper($department->code);
        $deptId = $department->id;
        $divId = $department->division_id;

        $modules = [
            ['label' => 'Input Realisasi KPI', 'desc' => 'Input & update capaian KPI '.$code, 'url' => route('actuals.index', ['department' => $deptId]), 'color' => 'bg-sky-50 text-sky-700 border-sky-200'],
            ['label' => 'Laporan KPI', 'desc' => 'Rekap & ekspor laporan KPI '.$code, 'url' => route('reports.index', ['division' => $divId, 'department' => $deptId]), 'color' => 'bg-violet-50 text-violet-700 border-violet-200'],
        ];

        if (in_array($code, ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'], true)) {
            $modules[] = ['label' => 'Workspace Line '.$code, 'desc' => 'Operasional & monitoring line '.$code, 'url' => route('line.home', ['line' => strtolower($code)]), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
            $modules[] = ['label' => 'Surat Permintaan Perbaikan', 'desc' => 'Register & tracking SPP line '.$code, 'url' => route('surat-perintaan-perbaikan.index', ['line' => $code]), 'color' => 'bg-orange-50 text-orange-700 border-orange-200'];
            $modules[] = ['label' => 'Form Permohonan', 'desc' => 'Buat permohonan perbaikan baru', 'url' => route('surat-perintaan-perbaikan.create'), 'color' => 'bg-amber-50 text-amber-700 border-amber-200'];
            $modules[] = ['label' => 'Laporan OPAC', 'desc' => 'Form 5.6-1D & aktivitas '.$code, 'url' => route('opac.index', ['division_id' => $divId, 'department_id' => $deptId]), 'color' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'];
            $modules[] = ['label' => 'Cetak PDF ISO', 'desc' => 'Cetak Form ISO 9001 PDF', 'url' => route('print.index'), 'color' => 'bg-slate-50 text-slate-700 border-slate-200'];
        } elseif ($code === 'ENG') {
            $modules[] = ['label' => 'Dashboard Utility', 'desc' => 'Air, Listrik, Solar & CNG per line', 'url' => route('utility.index'), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
            $modules[] = ['label' => 'Surat Permintaan Perbaikan', 'desc' => 'Register & monitoring SPP', 'url' => route('surat-perintaan-perbaikan.index'), 'color' => 'bg-orange-50 text-orange-700 border-orange-200'];
            $modules[] = ['label' => 'Laporan OPAC', 'desc' => 'Form 5.6-1D & utility', 'url' => route('opac.index', ['division_id' => $divId, 'department_id' => $deptId]), 'color' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'];
            $modules[] = ['label' => 'KPI OPAC & Sync', 'desc' => 'Sinkronisasi server induk', 'url' => route('opac.kpi.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'IT') {
            $modules[] = ['label' => 'KPI OPAC & Sync', 'desc' => 'Sistem KPI OPAC & Sync server induk', 'url' => route('opac.kpi.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
            $modules[] = ['label' => 'Tanda Tangan Digital', 'desc' => 'Pusat tanda tangan digital & verifikasi', 'url' => route('signatures.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Karyawan & Audit', 'desc' => 'Master karyawan, user & audit log', 'url' => route('users-audit.index'), 'color' => 'bg-slate-50 text-slate-700 border-slate-200'];
        } elseif ($code === 'MNT') {
            $modules[] = ['label' => 'Machine Performance', 'desc' => 'Analisis MTBF, MTTR & Top 10 Mesin', 'url' => route('dashboard.delay'), 'color' => 'bg-rose-50 text-rose-700 border-rose-200'];
            $modules[] = ['label' => 'Preventive Maintenance', 'desc' => 'Master Schedule, Checksheet & History Mesin', 'url' => route('preventive-maintenance.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Manajemen Sparepart', 'desc' => 'Stok & mutasi sparepart mesin', 'url' => route('spareparts.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
            $modules[] = ['label' => 'Surat Permintaan Perbaikan', 'desc' => 'Register SPP & tindak lanjut perbaikan', 'url' => route('surat-perintaan-perbaikan.index'), 'color' => 'bg-orange-50 text-orange-700 border-orange-200'];
            $modules[] = ['label' => 'Cetak PDF ISO', 'desc' => 'Cetak Form ISO 9001 PDF', 'url' => route('print.index'), 'color' => 'bg-slate-50 text-slate-700 border-slate-200'];
        } elseif ($code === 'MKT') {
            $modules[] = ['label' => 'Incoming & Buffing', 'desc' => 'Incoming customer, subcont & check card', 'url' => route('incoming.index'), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
            $modules[] = ['label' => 'CBD Calculator', 'desc' => 'Kalkulator cost breakdown penawaran', 'url' => route('cbd.index'), 'color' => 'bg-amber-50 text-amber-700 border-amber-200'];
            $modules[] = ['label' => 'Marketing & CSO', 'desc' => 'Part Regular, New Part & kontrol CSO', 'url' => route('marketing-cso.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Dashboard Marketing', 'desc' => 'Customer, forecast & achievement', 'url' => route('marketing.index'), 'color' => 'bg-teal-50 text-teal-700 border-teal-200'];
            $modules[] = ['label' => 'Target Penjualan', 'desc' => 'Target penjualan bulanan MKT-01', 'url' => route('sales-target.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'CSO') {
            $modules[] = ['label' => 'Incoming & Buffing', 'desc' => 'Incoming customer, subcont & check card', 'url' => route('incoming.index'), 'color' => 'bg-cyan-50 text-cyan-700 border-cyan-200'];
            $modules[] = ['label' => 'CBD Calculator', 'desc' => 'Kalkulator cost breakdown', 'url' => route('cbd.index'), 'color' => 'bg-amber-50 text-amber-700 border-amber-200'];
            $modules[] = ['label' => 'Marketing & CSO', 'desc' => 'Part Regular, New Part & kontrol CSO', 'url' => route('marketing-cso.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'CSO Dashboard', 'desc' => 'Performa sales vs cost & OTD', 'url' => route('cso.dashboard'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'QA') {
            $modules[] = ['label' => 'QA Schedule & Analisa', 'desc' => 'SST, Thickness, CASS, Analisa Chemical, Audit & Meeting', 'url' => route('qa-schedule.index'), 'color' => 'bg-blue-50 text-blue-700 border-blue-200'];
            $modules[] = ['label' => 'Laporan OPAC', 'desc' => 'Objective Plan Activity & Quality', 'url' => route('opac.index', ['division_id' => $divId, 'department_id' => $deptId]), 'color' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'];
            $modules[] = ['label' => 'MoM & Audit ISO', 'desc' => 'Minute of Meeting & Audit ISO 9001/14001', 'url' => route('meetings.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
            $modules[] = ['label' => 'Cetak PDF ISO', 'desc' => 'Cetak Form ISO 9001 PDF', 'url' => route('print.index'), 'color' => 'bg-slate-50 text-slate-700 border-slate-200'];
            $modules[] = ['label' => 'Panduan & SOP', 'desc' => 'Panduan SOP & video tutorial', 'url' => route('guide.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        } elseif ($code === 'IFD') {
            $modules[] = ['label' => 'Laporan OPAC', 'desc' => 'Objective Plan Activity & Delivery', 'url' => route('opac.index', ['division_id' => $divId, 'department_id' => $deptId]), 'color' => 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200'];
        } elseif ($code === 'PUR') {
            $modules[] = ['label' => 'Progress & Sparepart', 'desc' => 'Progress pekerjaan, sparepart & BAST', 'url' => route('progress.index'), 'color' => 'bg-lime-50 text-lime-700 border-lime-200'];
            $modules[] = ['label' => 'Pengadaan Barang', 'desc' => 'Manajemen PR, PO & Budget ERP', 'url' => route('procurement.index'), 'color' => 'bg-amber-50 text-amber-700 border-amber-200'];
        } elseif ($code === 'FIN') {
            $modules[] = ['label' => 'Performa Divisi', 'desc' => 'Performa keuangan untung/rugi divisi', 'url' => route('division-performance'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Target KPI & OPAC', 'desc' => 'Target KPI tahunan & print OPAC', 'url' => route('kpi-target.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'HRD') {
            $modules[] = ['label' => 'HRD & Karyawan', 'desc' => 'Master karyawan, absensi, cuti & lembur', 'url' => route('hrd.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
            $modules[] = ['label' => 'Karyawan & Audit', 'desc' => 'Master karyawan / user & audit', 'url' => route('users-audit.index'), 'color' => 'bg-slate-50 text-slate-700 border-slate-200'];
            $modules[] = ['label' => 'Panduan & SOP', 'desc' => 'Panduan SOP & video tutorial', 'url' => route('guide.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
        } elseif ($code === 'SHE') {
            $modules[] = ['label' => 'MoM & Audit ISO', 'desc' => 'Minute of Meeting & Audit ISO 14001', 'url' => route('meetings.index'), 'color' => 'bg-indigo-50 text-indigo-700 border-indigo-200'];
            $modules[] = ['label' => 'Panduan & SOP', 'desc' => 'Panduan SOP & safety', 'url' => route('guide.index'), 'color' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        }

        return $modules;
    }
}
