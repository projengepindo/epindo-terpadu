<?php

namespace App\Http\Controllers;

use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class HrdController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'employees');
        if (! in_array($tab, ['employees', 'attendance', 'leave-overtime', 'development'], true)) {
            $tab = 'employees';
        }

        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $minYear = (int) date('Y', strtotime($minDate));
        $year = max($minYear, (int) $request->query('year', (int) now()->year));
        $month = max(1, min(12, (int) $request->query('month', (int) now()->month)));
        $attDate = trim((string) $request->query('att_date', now()->toDateString()));
        if ($attDate < $minDate) {
            $attDate = $minDate;
        }
        $divFilter = trim((string) $request->query('divisi', ''));
        $search = trim((string) $request->query('q', ''));
        $empStatus = (string) $request->query('emp_status', 'active');
        if (! in_array($empStatus, ['active', 'inactive'], true)) {
            $empStatus = 'active';
        }

        $totalEmployees = 0;
        $activeEmployees = 0;
        $nonActiveEmployees = 0;
        $expiringContracts = collect();
        $divisions = collect();
        $employeesGrouped = collect();

        $attendanceGrouped = collect();
        $cutiGrouped = collect();
        $izinGrouped = collect();
        $lemburGrouped = collect();
        $mutasiGrouped = collect();
        $penilaianGrouped = collect();
        $trainingGrouped = collect();

        $cutiCountMonth = 0;
        $izinCountMonth = 0;
        $lemburCountMonth = 0;

        $monthlyHeadcount = [];
        $ageDemographics = [];
        $tenureDemographics = [];

        try {
            $m = MasterReplica::connection();

                $allEmp = app()->runningUnitTests()
                    ? $m->table('karyawan_all')
                        ->orderBy('divisi')
                        ->orderBy('lane')
                        ->orderBy('sub_departemen')
                        ->orderBy('nama')
                        ->get([
                            'id', 'nik', 'nama', 'no_hp', 'tgl_lahir', 'divisi', 'sub_departemen', 'jabatan', 'posisi',
                            'lane', 'status', 'keterangan', 'waktu_bergabung', 'tgl_mulai_kontrak', 'tgl_berakhir_kontrak',
                            'cuti_total', 'cuti_terpakai', 'cuti_sisa', 'updated_at',
                        ])
                    : Cache::remember('hrd.karyawan_all', 120, fn () => $m->table('karyawan_all')
                        ->orderBy('divisi')
                        ->orderBy('lane')
                        ->orderBy('sub_departemen')
                        ->orderBy('nama')
                        ->get([
                            'id', 'nik', 'nama', 'no_hp', 'tgl_lahir', 'divisi', 'sub_departemen', 'jabatan', 'posisi',
                            'lane', 'status', 'keterangan', 'waktu_bergabung', 'tgl_mulai_kontrak', 'tgl_berakhir_kontrak',
                            'cuti_total', 'cuti_terpakai', 'cuti_sisa', 'updated_at',
                        ]));

                $selectedStart = Carbon::create($year, $month, 1)->startOfMonth();
                $selectedEnd = $selectedStart->copy()->endOfMonth();
                $rangeStart = max($minDate, $selectedStart->toDateString());
                $rangeEndExclusive = $selectedStart->copy()->addMonth()->toDateString();

                // Pre-parse tanggal bergabung & non-aktif sekali per karyawan (hindari ~39x Carbon::parse per karyawan).
                $dateMeta = [];
                foreach ($allEmp as $e) {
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
                    $dateMeta[$e->id] = [$joinDate, $isCurrActive, $endDate];
                }

                $resolveDates = fn ($e) => $dateMeta[$e->id] ?? [null, false, null];

                $isActiveAt = function ($e, Carbon $asOf) use ($resolveDates): bool {
                    [$joinDate, $isCurrActive, $endDate] = $resolveDates($e);
                    if ($joinDate && $joinDate->gt($asOf)) {
                        return false;
                    }
                    if ($isCurrActive) {
                        return true;
                    }
                    if ($endDate) {
                        return $endDate->gt($asOf);
                    }

                    return false;
                };

                // Ambil daftar divisi dari seluruh karyawan aktif sebelum filter diterapkan
                $divisions = $allEmp->filter(fn ($e) => $isActiveAt($e, $selectedEnd))
                    ->pluck('divisi')->filter()->unique()->sort()->values();

                // Terapkan filter Divisi & Pencarian ke seluruh metrik, grafik, dan data
                $scopedEmp = $allEmp->filter(function ($e) use ($divFilter, $search): bool {
                    if ($divFilter !== '' && strcasecmp((string) ($e->divisi ?? ''), $divFilter) !== 0) {
                        return false;
                    }
                    if ($search !== '') {
                        $hay = strtolower(
                            ($e->nik ?? '').' '.($e->nama ?? '').' '.($e->divisi ?? '').' '.
                            ($e->jabatan ?? '').' '.($e->posisi ?? '').' '.($e->lane ?? '').' '.
                            ($e->sub_departemen ?? '').' '.($e->keterangan ?? '')
                        );
                        if (! str_contains($hay, strtolower($search))) {
                            return false;
                        }
                    }

                    return true;
                })->values();

                // Hitung jumlah karyawan aktif per bulan (Jan..Des tahun terpilih) berdasarkan tanggal bergabung & tanggal non-aktif
                $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
                for ($mo = 1; $mo <= 12; $mo++) {
                    $mStart = Carbon::create($year, $mo, 1)->startOfMonth();
                    $mEnd = Carbon::create($year, $mo, 1)->endOfMonth();
                    $activeCnt = $scopedEmp->filter(fn ($e) => $isActiveAt($e, $mEnd))->count();
                    $joinedCnt = $scopedEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
                        [$joinDate] = $resolveDates($e);

                        return $joinDate && $joinDate->between($mStart, $mEnd);
                    })->count();
                    $leftCnt = $scopedEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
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

                // Filter aktif vs non-aktif pada akhir bulan yang dipilih ($selectedEnd)
                $activeList = $scopedEmp->filter(fn ($e) => $isActiveAt($e, $selectedEnd))->values();
                $inactiveList = $scopedEmp->reject(fn ($e) => $isActiveAt($e, $selectedEnd))->values();

                $activeEmployees = $activeList->count();
                $nonActiveEmployees = $inactiveList->count();
                $totalEmployees = $activeEmployees;

                // Demografi Umur (range 5 tahun) & Masa Kerja (hanya karyawan aktif terfilter)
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
                $ageDemographics = collect($ageBuckets)->map(fn ($v, $k) => ['label' => $k, 'count' => $v])->values()->all();
                $tenureDemographics = collect($tenureBuckets)->map(fn ($v, $k) => ['label' => $k, 'count' => $v])->values()->all();

                $today = Carbon::today();
                $in30Days = $today->copy()->addDays(30);
                $expiringContracts = $activeList->filter(function ($e) use ($today, $in30Days) {
                    if (empty($e->tgl_berakhir_kontrak)) {
                        return false;
                    }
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
                if ($endDate) {
                    return $endDate->gt($asOf);
                }

                return false;
            };

            // Ambil daftar divisi dari seluruh karyawan aktif sebelum filter diterapkan
            $divisions = $allEmp->filter(fn ($e) => $isActiveAt($e, $selectedEnd))
                ->pluck('divisi')->filter()->unique()->sort()->values();

            // Terapkan filter Divisi & Pencarian ke seluruh metrik, grafik, dan data
            $scopedEmp = $allEmp->filter(function ($e) use ($divFilter, $search): bool {
                if ($divFilter !== '' && strcasecmp((string) ($e->divisi ?? ''), $divFilter) !== 0) {
                    return false;
                }
                if ($search !== '') {
                    $hay = strtolower(
                        ($e->nik ?? '').' '.($e->nama ?? '').' '.($e->divisi ?? '').' '.
                        ($e->jabatan ?? '').' '.($e->posisi ?? '').' '.($e->lane ?? '').' '.
                        ($e->sub_departemen ?? '').' '.($e->keterangan ?? '')
                    );
                    if (! str_contains($hay, strtolower($search))) {
                        return false;
                    }
                }

                return true;
            })->values();

            // Hitung jumlah karyawan aktif per bulan (Jan..Des tahun terpilih) berdasarkan tanggal bergabung & tanggal non-aktif
            $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
            for ($mo = 1; $mo <= 12; $mo++) {
                $mStart = Carbon::create($year, $mo, 1)->startOfMonth();
                $mEnd = Carbon::create($year, $mo, 1)->endOfMonth();
                $activeCnt = $scopedEmp->filter(fn ($e) => $isActiveAt($e, $mEnd))->count();
                $joinedCnt = $scopedEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
                    [$joinDate] = $resolveDates($e);

                    return $joinDate && $joinDate->between($mStart, $mEnd);
                })->count();
                $leftCnt = $scopedEmp->filter(function ($e) use ($resolveDates, $mStart, $mEnd) {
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

            // Filter aktif vs non-aktif pada akhir bulan yang dipilih ($selectedEnd)
            $activeList = $scopedEmp->filter(fn ($e) => $isActiveAt($e, $selectedEnd))->values();
            $inactiveList = $scopedEmp->reject(fn ($e) => $isActiveAt($e, $selectedEnd))->values();

            $activeEmployees = $activeList->count();
            $nonActiveEmployees = $inactiveList->count();
            $totalEmployees = $activeEmployees;

            // Demografi Umur (range 5 tahun) & Masa Kerja (hanya karyawan aktif terfilter)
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
            $ageDemographics = collect($ageBuckets)->map(fn ($v, $k) => ['label' => $k, 'count' => $v])->values()->all();
            $tenureDemographics = collect($tenureBuckets)->map(fn ($v, $k) => ['label' => $k, 'count' => $v])->values()->all();

            $today = Carbon::today();
            $in30Days = $today->copy()->addDays(30);
            $expiringContracts = $activeList->filter(function ($e) use ($today, $in30Days) {
                if (empty($e->tgl_berakhir_kontrak)) {
                    return false;
                }
                try {
                    $end = Carbon::parse((string) $e->tgl_berakhir_kontrak);

                    return $end->gte($today) && $end->lte($in30Days);
                } catch (\Throwable) {
                    return false;
                }
            })->sortBy('tgl_berakhir_kontrak')->values();

            $groupByOrg = function ($items) {
                return $items->groupBy(function ($r) {
                    $div = trim((string) ($r->divisi ?: 'LAINNYA'));
                    $dept = trim((string) ($r->lane ?: '-'));
                    $bag = trim((string) ($r->sub_departemen ?: ($r->posisi ?: '-')));

                    return "{$div} › {$dept} › {$bag}";
                })->sortKeys();
            };

            if ($tab === 'employees') {
                $sourceList = $empStatus === 'inactive' ? $inactiveList : $activeList;
                $employeesGrouped = $groupByOrg($sourceList);
            }

            $applyKaryawanSqlFilter = function ($query) use ($divFilter, $search) {
                return $query
                    ->when($divFilter !== '', fn ($q) => $q->where('k.divisi', $divFilter))
                    ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                        $w->where('k.nama', 'like', "%{$search}%")
                            ->orWhere('k.nik', 'like', "%{$search}%")
                            ->orWhere('k.divisi', 'like', "%{$search}%")
                            ->orWhere('k.lane', 'like', "%{$search}%")
                            ->orWhere('k.sub_departemen', 'like', "%{$search}%")
                            ->orWhere('k.posisi', 'like', "%{$search}%");
                    }));
            };

            $cutiCountMonth = (int) $applyKaryawanSqlFilter(
                $m->table('pemakaian_cuti as pc')
                    ->leftJoin('karyawan_all as k', 'k.id', '=', 'pc.id_karyawan_all')
                    ->whereDate('pc.tgl_mulai', '>=', $minDate)
                    ->whereYear('pc.tgl_mulai', $year)
                    ->whereMonth('pc.tgl_mulai', $month)
            )->count();

            $izinCountMonth = (int) $applyKaryawanSqlFilter(
                $m->table('pemakaian_izin_sakit as pis')
                    ->leftJoin('karyawan_all as k', 'k.id', '=', 'pis.id_karyawan_all')
                    ->whereDate('pis.tgl_mulai', '>=', $minDate)
                    ->whereYear('pis.tgl_mulai', $year)
                    ->whereMonth('pis.tgl_mulai', $month)
            )->count()
                + (int) $applyKaryawanSqlFilter(
                    $m->table('izin_setengah_hari as iz')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'iz.id_karyawan_all')
                        ->whereNull('iz.deleted_at')
                        ->whereDate('iz.tanggal', '>=', $minDate)
                        ->whereYear('iz.tanggal', $year)
                        ->whereMonth('iz.tanggal', $month)
                )->count();

            $lemburCountMonth = (int) $applyKaryawanSqlFilter(
                $m->table('lembur_karyawan as lb')
                    ->leftJoin('karyawan_all as k', 'k.id', '=', 'lb.id_karyawan_all')
                    ->whereDate('lb.tgl_mulai', '>=', $minDate)
                    ->whereYear('lb.tgl_mulai', $year)
                    ->whereMonth('lb.tgl_mulai', $month)
            )->count();

            if ($tab === 'attendance') {
                $attRows = $m->table('item_schedule_karyawan as isk')
                    ->join('schedule_karyawan as sk', 'sk.id', '=', 'isk.id_schedule_karyawan')
                    ->leftJoin('karyawan_all as k', 'k.nik', '=', 'sk.nik')
                    ->whereNull('isk.deleted_at')
                    ->whereDate('isk.tanggal', $attDate)
                    ->when($divFilter !== '', fn ($q) => $q->where('k.divisi', $divFilter))
                    ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                        $w->where('sk.nama', 'like', "%{$search}%")
                            ->orWhere('sk.nik', 'like', "%{$search}%");
                    }))
                    ->orderBy('k.divisi')
                    ->orderBy('k.lane')
                    ->orderBy('sk.nama')
                    ->limit(300)
                    ->get([
                        'sk.nik', 'sk.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'k.jabatan', 'isk.tanggal',
                        'isk.jam_mulai', 'isk.jam_selesai', 'isk.absen_masuk', 'isk.absen_keluar', 'isk.keterangan',
                    ]);
                $attendanceGrouped = $groupByOrg($attRows);
            }

            if ($tab === 'leave-overtime') {
                $cRows = $applyKaryawanSqlFilter(
                    $m->table('pemakaian_cuti as pc')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'pc.id_karyawan_all')
                        ->where('pc.tgl_mulai', '>=', $rangeStart)
                        ->where('pc.tgl_mulai', '<', $rangeEndExclusive)
                )->count();

                $izinCountMonth = (int) $applyKaryawanSqlFilter(
                    $m->table('pemakaian_izin_sakit as pis')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'pis.id_karyawan_all')
                        ->where('pis.tgl_mulai', '>=', $rangeStart)
                        ->where('pis.tgl_mulai', '<', $rangeEndExclusive)
                )->count()
                    + (int) $applyKaryawanSqlFilter(
                        $m->table('izin_setengah_hari as iz')
                            ->leftJoin('karyawan_all as k', 'k.id', '=', 'iz.id_karyawan_all')
                            ->whereNull('iz.deleted_at')
                            ->where('iz.tanggal', '>=', $rangeStart)
                            ->where('iz.tanggal', '<', $rangeEndExclusive)
                    )->count();

                $lRows = $applyKaryawanSqlFilter(
                    $m->table('lembur_karyawan as lb')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'lb.id_karyawan_all')
                        ->where('lb.tgl_mulai', '>=', $rangeStart)
                        ->where('lb.tgl_mulai', '<', $rangeEndExclusive)
                )->count();

            if ($tab === 'development') {
                $mRows = $m->table('mutasi_demosi_promosi')
                    ->whereNull('deleted_at')
                    ->orderByDesc('tgl_mulai')
                    ->limit(100)
                    ->get()
                    ->map(function ($r) {
                        $r->divisi = $r->divisi_baru ?: $r->divisi_lama;
                        $r->lane = $r->departemen_baru ?: $r->departemen_lama;
                        $r->sub_departemen = $r->sub_departemen_baru ?: $r->sub_departemen_lama;

                if ($tab === 'leave-overtime') {
                    $cRows = $applyKaryawanSqlFilter(
                        $m->table('pemakaian_cuti as pc')
                            ->leftJoin('karyawan_all as k', 'k.id', '=', 'pc.id_karyawan_all')
                            ->where('pc.tgl_mulai', '>=', $rangeStart)
                            ->where('pc.tgl_mulai', '<', $rangeEndExclusive)
                    )
                        ->orderByDesc('pc.tgl_mulai')
                        ->limit(100)
                        ->get(['k.nik', 'k.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'pc.no_surat', 'pc.jenis_cuti', 'pc.tgl_mulai', 'pc.tgl_selesai', 'pc.jml_cuti', 'pc.sisa', 'pc.keterangan']);
                    $cutiGrouped = $groupByOrg($cRows);

                    $iRows = $applyKaryawanSqlFilter(
                        $m->table('izin_setengah_hari as iz')
                            ->leftJoin('karyawan_all as k', 'k.id', '=', 'iz.id_karyawan_all')
                            ->whereNull('iz.deleted_at')
                            ->where('iz.tanggal', '>=', $rangeStart)
                            ->where('iz.tanggal', '<', $rangeEndExclusive)
                    )
                        ->orderByDesc('iz.tanggal')
                        ->limit(80)
                        ->get(['k.nik', 'k.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'iz.tanggal', 'iz.jam_keluar', 'iz.jam_kembali', 'iz.total_jam', 'iz.jenis_izin', 'iz.keterangan']);
                    $izinGrouped = $groupByOrg($iRows);

                    $lRows = $applyKaryawanSqlFilter(
                        $m->table('lembur_karyawan as lb')
                            ->leftJoin('karyawan_all as k', 'k.id', '=', 'lb.id_karyawan_all')
                            ->where('lb.tgl_mulai', '>=', $rangeStart)
                            ->where('lb.tgl_mulai', '<', $rangeEndExclusive)
                    )
                        ->orderByDesc('lb.tgl_mulai')
                        ->limit(100)
                        ->get(['k.nik', 'k.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'lb.tgl_mulai', 'lb.jam_lembur_awal', 'lb.jam_lembur_akhir', 'lb.jam_lembur_non_schedule', 'lb.keterangan']);
                    $lemburGrouped = $groupByOrg($lRows);
                }

                if ($tab === 'development') {
                    $mRows = $m->table('mutasi_demosi_promosi')
                        ->whereNull('deleted_at')
                        ->orderByDesc('tgl_mulai')
                        ->limit(100)
                        ->get()
                        ->map(function ($r) {
                            $r->divisi = $r->divisi_baru ?: $r->divisi_lama;
                            $r->lane = $r->departemen_baru ?: $r->departemen_lama;
                            $r->sub_departemen = $r->sub_departemen_baru ?: $r->sub_departemen_lama;

                            return $r;
                        })
                        ->filter(function ($r) use ($divFilter, $search) {
                            if ($divFilter !== '' && strcasecmp((string) ($r->divisi ?? ''), $divFilter) !== 0) {
                                return false;
                            }
                        }

                        return true;
                    })->values();
                $mutasiGrouped = $groupByOrg($mRows);

                $pRows = $applyKaryawanSqlFilter(
                    $m->table('penilaian_karyawan as pk')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'pk.id_karyawan_all')
                        ->whereNull('pk.deleted_at')
                )
                    ->orderByDesc('pk.id')
                    ->limit(100)
                    ->get(['k.nik', 'k.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'pk.periode', 'pk.nilai_huruf', 'pk.nilai_angka']);
                $penilaianGrouped = $groupByOrg($pRows);

                    $tRows = $applyKaryawanSqlFilter(
                        $m->table('training_karyawan as tk')
                            ->leftJoin('karyawan_all as k', 'k.id', '=', 'tk.id_karyawan_all')
                            ->whereNull('tk.deleted_at')
                    )
                        ->orderByDesc('tk.id')
                        ->limit(100)
                        ->get(['k.nik', 'k.nama', 'k.divisi', 'k.lane', 'k.sub_departemen', 'k.posisi', 'tk.periode', 'tk.jenis']);
                    $trainingGrouped = $groupByOrg($tRows);
                }
            } catch (\Throwable) {
                Cache::put('epindo_master.available', false, 60);
            }
        } catch (\Throwable) {
        }

        $analysis = [];
        if ($expiringContracts->count() > 0) {
            $names = $expiringContracts->take(3)->map(fn ($e) => "{$e->nama} ({$e->tgl_berakhir_kontrak})")->implode(', ');
            $analysis[] = "Terdapat {$expiringContracts->count()} karyawan aktif dengan kontrak berakhir dalam 30 hari ke depan: {$names}. Segera proses evaluasi PKWT.";
        } else {
            $analysis[] = 'Tidak ada kontrak PKWT karyawan aktif yang berakhir dalam 30 hari ke depan.';
        }
        $curMonthHc = collect($monthlyHeadcount)->firstWhere('month', $month);
        if ($curMonthHc) {
            $analysis[] = "Perubahan SDM {$month}/{$year}: Masuk Baru +{$curMonthHc['joined']} orang, Keluar/Non-Aktif -{$curMonthHc['left']} orang → Total Aktif akhir bulan {$curMonthHc['active']} orang.";
        }

        return view('hrd.index', compact(
            'tab', 'year', 'month', 'attDate', 'divFilter', 'search', 'empStatus',
            'totalEmployees', 'activeEmployees', 'nonActiveEmployees', 'expiringContracts', 'divisions',
            'employeesGrouped', 'attendanceGrouped', 'cutiGrouped', 'izinGrouped', 'lemburGrouped',
            'mutasiGrouped', 'penilaianGrouped', 'trainingGrouped',
            'monthlyHeadcount', 'ageDemographics', 'tenureDemographics',
            'cutiCountMonth', 'izinCountMonth', 'lemburCountMonth', 'analysis'
        ));
    }

    private function isErpMasterEnabled(): bool
    {
        if (! (bool) env('EPINDO_MASTER_ENABLED', true)
            || empty(config('database.connections.epindo_master.host'))
            || empty(config('database.connections.epindo_master.database'))
            || empty(config('database.connections.epindo_master.username'))) {
            return false;
        }

        $cached = Cache::get('epindo_master.available');
        if ($cached !== null) {
            return (bool) $cached;
        }

        return true;
    }
}
