<?php

namespace App\Http\Controllers;

use App\Models\Kpi;
use App\Models\LoadingItem;
use App\Models\LoadingShift;
use App\Models\MasterLineMetric;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\RepairOrder;
use App\Services\AuditTrailService;
use App\Services\KpiScoringService;
use App\Services\LineWorkspaceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LineLoadingController extends Controller
{
    public function __construct(
        private readonly LineWorkspaceService $workspaceService,
        private readonly AuditTrailService $audit,
    ) {}

    /**
     * Level 2: Data Shift List (`/supervisor/cari/loading_{line}`)
     * Supports `?uninspected=1` for "Loading Belum Diinspeksi".
     */
    public function shifts(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = $request->filled('month') ? max(1, min(12, (int) $request->input('month'))) : 12;
        $uninspected = $request->boolean('uninspected');
        $search = trim($request->string('q')->toString());

        $query = LoadingShift::where('line', $lineCode)
            ->whereYear('shift_date', $year)
            ->whereMonth('shift_date', $month)
            ->orderByDesc('shift_date')
            ->orderByDesc('shift_time');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('leader_name', 'like', "%{$search}%")
                    ->orWhere('shift_code', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%");
            });
        }

        $shifts = $query->get();

        if ($uninspected) {
            $shifts = $shifts->filter(fn (LoadingShift $s) => $s->isUninspected())->values();
        }

        // === 2 GRAFIK PRODUCTIVITY: 12 BULAN TERAKHIR & HARIAN BULAN BERJALAN + NILAI KPI ===
        $prdKpi = Kpi::where('code', 'PRD-'.$lineCode)->first();
        $scoring = app(KpiScoringService::class);
        $defaultTarget = $prdKpi?->default_target !== null ? (float) $prdKpi->default_target : 475.0;

        // 1. Grafik 12 Bulan Terakhir (berakhir di $year-$month)
        $endMonth = Carbon::create($year, $month, 1);
        $neededYears = [];
        for ($i = 11; $i >= 0; $i--) {
            $neededYears[$endMonth->copy()->subMonths($i)->year] = true;
        }
        $opacByYear = [];
        foreach (array_keys($neededYears) as $yrKey) {
            $plan = OpacPlan::where('year', $yrKey)->first();
            $opacByYear[$yrKey] = $plan
                ? OpacItem::where('opac_plan_id', $plan->id)
                    ->where('section_code', 'productivity')
                    ->whereRaw('UPPER(production_line) = ?', [$lineCode])
                    ->first()
                : null;
        }
        $metricsMap = MasterLineMetric::whereIn('year', array_keys($neededYears))
            ->whereRaw('UPPER(line) = ?', [$lineCode])
            ->get()
            ->keyBy(fn ($m) => $m->year.'-'.$m->month);

        $prod12Months = [];
        for ($i = 11; $i >= 0; $i--) {
            $dt = $endMonth->copy()->subMonths($i);
            $yr = (int) $dt->year;
            $mo = (int) $dt->month;
            $opacItem = $opacByYear[$yr] ?? null;
            $mm = $metricsMap->get($yr.'-'.$mo);

            $tgt = $opacItem?->targetForMonth($mo) ?? $defaultTarget;
            $act = $mm && (float) $mm->realisasi_dmh > 0
                ? round((float) $mm->realisasi_dmh, 2)
                : ($opacItem?->actualForMonth($mo));

            if ($act === null) {
                $mShifts = LoadingShift::where('line', $lineCode)->whereYear('shift_date', $yr)->whereMonth('shift_date', $mo)->get();
                if ($mShifts->isNotEmpty()) {
                    $mh = $mShifts->sum(fn ($s) => max(1.0, (float) $s->jam_kerja) * max(1, (int) $s->jumlah_mp));
                    if ($mh > 0) {
                        $act = round((float) $mShifts->sum('hasil_loading_dm') / $mh, 2);
                    }
                }
            }

            $ach = ($prdKpi && $tgt > 0 && $act !== null) ? $scoring->achievement($prdKpi, $tgt, $act) : ($tgt > 0 && $act !== null ? $act / $tgt : null);
            $score = ($prdKpi && $ach !== null) ? $scoring->score($prdKpi, $ach) : null;

            $prod12Months[] = [
                'label' => $dt->translatedFormat('M y'),
                'target' => $tgt,
                'actual' => $act,
                'ach_pct' => $ach !== null ? round($ach * 100, 1) : null,
                'score' => $score,
            ];
        }

        // 2. Grafik Harian Bulan Berjalan + Catatan Penyebab & Saran Hari Tidak Tercapai KPI
        $curOpac = $opacByYear[$year] ?? null;
        $curTarget = $curOpac?->targetForMonth($month) ?? $defaultTarget;
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $monthShiftsAll = LoadingShift::where('line', $lineCode)
            ->whereYear('shift_date', $year)
            ->whereMonth('shift_date', $month)
            ->orderBy('shift_date')
            ->get()
            ->groupBy(fn (LoadingShift $s) => (int) $s->shift_date->day);

        $monthOrdersByDay = RepairOrder::whereRaw('UPPER(dari_line) = ?', [$lineCode])
            ->whereYear('tanggal_request', $year)
            ->whereMonth('tanggal_request', $month)
            ->get()
            ->groupBy(fn (RepairOrder $o) => (int) $o->tanggal_request->day);

        // Ambil dmh_realisasi harian resmi dari laporan_spv + isi_laporan_spv & jam aktif per jam dari epindo_master
        $spvDailyDmh = collect();
        $activeHoursByDay = collect();
        $stdMpPerHour = (float) (MasterLineMetric::where('year', $year)->where('month', $month)->whereRaw('UPPER(line) = ?', [$lineCode])->value('mp_standard') ?: 0);
        if ((bool) env('EPINDO_MASTER_ENABLED', true) && ! empty(config('database.connections.epindo_master.database'))) {
            try {
                $m = \Illuminate\Support\Facades\DB::connection('epindo_master');
                $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));
                $spvDailyDmh = $m->table('laporan_spv as l')
                    ->join('isi_laporan_spv as i', 'i.id_laporan', '=', 'l.id')
                    ->whereYear('l.tgl_mulai', $year)
                    ->whereMonth('l.tgl_mulai', $month)
                    ->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(l.line)'), $aliases)
                    ->where('i.dmh_realisasi', '>', 0)
                    ->selectRaw('DAY(l.tgl_mulai) as d, ROUND(AVG(i.dmh_realisasi), 2) as dmh')
                    ->groupBy('d')
                    ->pluck('dmh', 'd');

                $loadTbl = config("epindo.lines.{$lineCode}.tables.loading");
                if ($loadTbl) {
                    $activeHoursByDay = $m->table($loadTbl)
                        ->whereYear('tgl_input_loading', $year)
                        ->whereMonth('tgl_input_loading', $month)
                        ->whereNull('deleted_at')
                        ->selectRaw('DAY(tgl_input_loading) as d, COUNT(DISTINCT HOUR(jam_input_loading)) as hrs')
                        ->groupBy('d')
                        ->pluck('hrs', 'd');
                }
            } catch (\Throwable) {
            }
        }

        $prodDaily = [];
        $missedDays = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayShifts = $monthShiftsAll->get($d);
            $act = null;
            $achPct = null;
            $score = null;

            if ($dayShifts && $dayShifts->isNotEmpty()) {
                $totDm = (float) $dayShifts->sum('hasil_loading_dm');
                $totHgr = (int) $dayShifts->sum('hasil_loading_hanger');

                if ($spvDailyDmh->has($d) && (float) $spvDailyDmh->get($d) > 0) {
                    $act = round((float) $spvDailyDmh->get($d), 2);
                } else {
                    // Hitung man-hour berdasarkan jumlah orang per jam produksi aktif (bukan jumlah orang per shift)
                    $activeHrs = (float) ($activeHoursByDay->get($d) ?: 0);
                    if ($activeHrs <= 0) {
                        $activeHrs = (float) LoadingItem::whereIn('loading_shift_id', $dayShifts->pluck('id'))
                            ->get(['waktu_input_loading'])
                            ->map(fn ($it) => substr((string) $it->waktu_input_loading, 0, 2))
                            ->filter()
                            ->unique()
                            ->count();
                    }
                    if ($activeHrs <= 0) {
                        $activeHrs = (float) $dayShifts->sum(fn (LoadingShift $s) => max(1.0, (float) $s->jam_kerja));
                    }
                    $mpPerHour = $stdMpPerHour > 0
                        ? $stdMpPerHour
                        : max(1.0, (float) $dayShifts->avg(fn (LoadingShift $s) => max(1, (int) $s->jumlah_mp)));
                    $totMh = max(1.0, $activeHrs * $mpPerHour);
                    $act = round($totDm / $totMh, 2);
                }
                $ach = ($prdKpi && $curTarget > 0) ? $scoring->achievement($prdKpi, $curTarget, $act) : ($curTarget > 0 ? $act / $curTarget : null);
                $achPct = $ach !== null ? round($ach * 100, 1) : null;
                $score = ($prdKpi && $ach !== null) ? $scoring->score($prdKpi, $ach) : null;

                if ($curTarget > 0 && $act < $curTarget) {
                    $dayOrders = $monthOrdersByDay->get($d) ?? collect();
                    $downHours = round((float) $dayOrders->sum(fn ($o) => $o->effectiveOeeDowntimeHours()), 2);
                    $notesText = $dayShifts->pluck('catatan_loading')->filter()->implode('; ');
                    $causes = [];
                    $suggestions = [];

                    if ($downHours > 0) {
                        $topOrd = $dayOrders->sortByDesc(fn ($o) => $o->effectiveOeeDowntimeHours())->first();
                        $causes[] = "Downtime mesin {$downHours} jam ({$topOrd?->nama_alat}: {$topOrd?->detail})";
                        $suggestions[] = 'Lakukan preventive check mesin & percepat respon perbaikan SPP agar jam jalan efektif terjaga.';
                    }
                    if ($totHgr > 0 && ($totDm / max(1, $totHgr)) < 85) {
                        $causes[] = "Utilisasi luas per hanger rendah (".round($totDm / $totHgr, 1)." dm²/hanger dari {$totHgr} hanger)";
                        $suggestions[] = 'Optimalkan isi part per jig/hanger dan prioritaskan part dengan luas DM besar pada jam puncak.';
                    }
                    if ($notesText !== '') {
                        $causes[] = "Catatan shift: {$notesText}";
                    }
                    if (empty($causes)) {
                        $gapPct = round((($curTarget - $act) / $curTarget) * 100, 1);
                        $causes[] = "Output loading ({$act} dm²/MH) di bawah target ({$curTarget} dm²/MH, gap {$gapPct}%) — kemungkinan takt time loading melambat atau pergantian lot.";
                        $suggestions[] = 'Jaga konsistensi takt time naik hanger, siapkan part di area staging sebelum shift mulai, dan seimbangkan beban MP loading-unloading.';
                    }
                    if (empty($suggestions)) {
                        $suggestions[] = 'Evaluasi ritme loading tiap jam terhadap target shift dan pastikan ketersediaan part & jig siap sebelum proses.';
                    }

                    $missedDays[] = [
                        'date' => Carbon::create($year, $month, $d)->format('d M Y'),
                        'actual' => $act,
                        'target' => $curTarget,
                        'ach_pct' => $achPct,
                        'score' => $score,
                        'hanger' => $totHgr,
                        'dm' => $totDm,
                        'penyebab' => implode(' | ', $causes),
                        'saran' => implode(' ', array_unique($suggestions)),
                    ];
                }
            }

            $prodDaily[] = [
                'day' => str_pad((string) $d, 2, '0', STR_PAD_LEFT),
                'target' => $curTarget,
                'actual' => $act,
                'ach_pct' => $achPct,
                'score' => $score,
            ];
        }

        $uninspectedParts = $uninspected
            ? $this->fetchUninspectedLoadingParts($lineCode, $year, $month, $search)
            : collect();

        $uninspectedChart = $uninspected
            ? $this->fetchUninspectedChartSeries($lineCode, $year, $month, $search)
            : ['months' => [], 'daily' => [], 'days_over_target' => 0];

        return view('lines.loading-shifts', [
            'profile' => $profile,
            'allLines' => LineWorkspaceService::LINE_PROFILES,
            'modules' => LineWorkspaceService::SIDEBAR_MODULES,
            'shifts' => $shifts,
            'uninspectedParts' => $uninspectedParts,
            'uninspected12Months' => $uninspectedChart['months'],
            'uninspectedDaily' => $uninspectedChart['daily'],
            'uninspectedDaysOverTarget' => $uninspectedChart['days_over_target'],
            'year' => $year,
            'month' => $month,
            'uninspected' => $uninspected,
            'search' => $search,
            'prdKpi' => $prdKpi,
            'prod12Months' => $prod12Months,
            'prodDaily' => $prodDaily,
            'missedDays' => $missedDays,
        ]);
    }

    /**
     * Ambil daftar part yang sudah di-loading namun belum diinspeksi dari `project_epindo`
     * untuk seluruh 6 line produksi (cepat via whereBetween + chunked whereIn).
     */
    private function fetchUninspectedLoadingParts(string $lineCode, int $year, int $month, string $search = ''): \Illuminate\Support\Collection
    {
        $map = [
            'PZ6' => ['loading_pz6', 'inspeksi_pz6', true, null],
            'PZIR' => ['loading_pzir', 'inspeksi_pzir', false, null],
            'PBR' => ['loading_barrel', 'inspeksi_barrel', true, 'item_baking_barrel'],
            'PN1' => ['loading_nikel', 'inspeksi_nikel', true, null],
            'PHC' => ['loading_phc', 'inspeksi_phc', true, 'item_baking_phc'],
            'PEN' => ['loading_pen', 'inspeksi_pen', true, 'item_baking_pen'],
        ];
        if (! isset($map[$lineCode])) {
            return collect();
        }

        [$lt, $it, $hasHanger, $itemBakingTbl] = $map[$lineCode];
        $start = Carbon::create($year, $month, 1)->format('Y-m-d');
        $end = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');

        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $hangerSel = $hasHanger ? 'l.id_hanger' : \Illuminate\Support\Facades\DB::raw('NULL as id_hanger');

            $q = $db->table("{$lt} as l")
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'l.cus_id')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'l.part_id')
                ->whereNull('l.deleted_at')
                ->whereBetween('l.tgl_input_loading', [$start, $end])
                ->select([
                    'l.id',
                    'c.cus_code',
                    'p.partname',
                    $hangerSel,
                    'l.tgl_input_loading',
                    'l.jam_input_loading',
                    'l.qty',
                    'l.total_luas_permukaan',
                    'l.color',
                ])
                ->orderByDesc('l.tgl_input_loading')
                ->orderByDesc('l.jam_input_loading');

            if ($search !== '') {
                $like = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(COALESCE(c.cus_code, "")) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(p.partname, "")) LIKE ?', [$like]);
                });
            }

            $rows = $q->get();
            if ($rows->isEmpty()) {
                return collect();
            }

            $minId = (int) $rows->min('id');
            $maxId = (int) $rows->max('id');
            $inspectedIds = $this->collectInspectedLoadingIds($db, $it, $itemBakingTbl, $minId, $maxId);

            return $rows->reject(fn ($r) => isset($inspectedIds[(int) $r->id]))->values();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Kumpulkan set ID `loading_*` yang sudah diinspeksi — mencakup:
     * 1) Non-baking (langsung via `inspeksi_*.id_input_loading`), dan
     * 2) Baking (via `item_baking_*.id_loading` -> `inspeksi_*.id_baking` untuk PBR, PHC, PEN).
     * Memakai single-table scan + hash lookup O(1) agar tidak memicu Block Nested Loop.
     *
     * @return array<int, true>
     */
    private function collectInspectedLoadingIds(
        \Illuminate\Database\ConnectionInterface $db,
        string $inspTable,
        ?string $itemBakingTable,
        int $minLoadId,
        int $maxLoadId
    ): array {
        $inspectedIds = [];

        // 1. Non-baking: langsung di tabel inspeksi via id_input_loading
        foreach ($db->table($inspTable)->whereBetween('id_input_loading', [$minLoadId, $maxLoadId])->pluck('id_input_loading') as $idVal) {
            if ((int) $idVal > 0) {
                $inspectedIds[(int) $idVal] = true;
            }
        }

        // 2. Baking: loading.id -> item_baking_*.id_loading -> item_baking_*.id_baking -> inspeksi_*.id_baking
        if ($itemBakingTable !== null) {
            $bakingItems = $db->table($itemBakingTable)
                ->whereBetween('id_loading', [$minLoadId, $maxLoadId])
                ->get(['id_loading', 'id_baking']);

            if ($bakingItems->isNotEmpty()) {
                $minBakeId = (int) $bakingItems->min('id_baking');
                $maxBakeId = (int) $bakingItems->max('id_baking');

                $inspectedBakeIds = [];
                foreach ($db->table($inspTable)->whereBetween('id_baking', [$minBakeId, $maxBakeId])->pluck('id_baking') as $bId) {
                    if ((int) $bId > 0) {
                        $inspectedBakeIds[(int) $bId] = true;
                    }
                }

                foreach ($bakingItems as $bi) {
                    if (isset($inspectedBakeIds[(int) $bi->id_baking])) {
                        $inspectedIds[(int) $bi->id_loading] = true;
                    }
                }
            }
        }

        return $inspectedIds;
    }

    /**
     * Hitung seri grafik 12 bulan terakhir & harian untuk Part Belum Diinspeksi (Target = 0).
     */
    private function fetchUninspectedChartSeries(string $lineCode, int $year, int $month, string $search = ''): array
    {
        $map = [
            'PZ6' => ['loading_pz6', 'inspeksi_pz6', null],
            'PZIR' => ['loading_pzir', 'inspeksi_pzir', null],
            'PBR' => ['loading_barrel', 'inspeksi_barrel', 'item_baking_barrel'],
            'PN1' => ['loading_nikel', 'inspeksi_nikel', null],
            'PHC' => ['loading_phc', 'inspeksi_phc', 'item_baking_phc'],
            'PEN' => ['loading_pen', 'inspeksi_pen', 'item_baking_pen'],
        ];

        $endMonth = Carbon::create($year, $month, 1);
        $start12 = $endMonth->copy()->subMonths(11)->startOfMonth()->format('Y-m-d');
        $end12 = $endMonth->copy()->endOfMonth()->format('Y-m-d');
        $currentYm = $endMonth->format('Y-m');
        $daysInMonth = $endMonth->daysInMonth;

        $monthlyAgg = [];
        $dailyAgg = [];
        $queriedMaster = false;

        if (isset($map[$lineCode]) && (bool) env('EPINDO_MASTER_ENABLED', true) && ! empty(config('database.connections.epindo_master.database'))) {
            [$lt, $it, $itemBakingTbl] = $map[$lineCode];
            try {
                $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
                $q = $db->table("{$lt} as l")
                    ->whereNull('l.deleted_at')
                    ->whereBetween('l.tgl_input_loading', [$start12, $end12]);

                if ($search !== '') {
                    $like = '%'.mb_strtolower($search).'%';
                    $q->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'l.cus_id')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'l.part_id')
                        ->where(function ($sub) use ($like) {
                            $sub->whereRaw('LOWER(COALESCE(c.cus_code, "")) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(p.partname, "")) LIKE ?', [$like]);
                        });
                }

                // Hindari LEFT JOIN langsung ke tabel inspeksi (id_input_loading tidak terindeks
                // sehingga memicu Block Nested Loop O(N*M)). Pakai 2 single-table scan + hash lookup O(1).
                $loadRows = $q->select(['l.id', 'l.tgl_input_loading', 'l.qty', 'l.total_luas_permukaan'])->get();

                if ($loadRows->isNotEmpty()) {
                    $minId = (int) $loadRows->min('id');
                    $maxId = (int) $loadRows->max('id');
                    $inspectedIds = $this->collectInspectedLoadingIds($db, $it, $itemBakingTbl, $minId, $maxId);

                    foreach ($loadRows as $row) {
                        if (isset($inspectedIds[(int) $row->id])) {
                            continue;
                        }
                        $dateStr = (string) $row->tgl_input_loading;
                        $ym = substr($dateStr, 0, 7);
                        $d = (int) substr($dateStr, 8, 2);
                        $qty = (float) ($row->qty ?? 0);
                        $dm = (float) ($row->total_luas_permukaan ?? 0);

                        if (! isset($monthlyAgg[$ym])) {
                            $monthlyAgg[$ym] = ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
                        }
                        $monthlyAgg[$ym]['count'] += 1;
                        $monthlyAgg[$ym]['qty'] += $qty;
                        $monthlyAgg[$ym]['dm'] += $dm;

                        if ($ym === $currentYm) {
                            if (! isset($dailyAgg[$d])) {
                                $dailyAgg[$d] = ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
                            }
                            $dailyAgg[$d]['count'] += 1;
                            $dailyAgg[$d]['qty'] += $qty;
                            $dailyAgg[$d]['dm'] += $dm;
                        }
                    }

                    foreach ($monthlyAgg as $k => $v) {
                        $monthlyAgg[$k]['qty'] = round($v['qty'], 0);
                        $monthlyAgg[$k]['dm'] = round($v['dm'], 1);
                    }
                    foreach ($dailyAgg as $k => $v) {
                        $dailyAgg[$k]['qty'] = round($v['qty'], 0);
                        $dailyAgg[$k]['dm'] = round($v['dm'], 1);
                    }
                }
                $queriedMaster = true;
            } catch (\Throwable) {
                $queriedMaster = false;
            }
        }

        if (! $queriedMaster) {
            $localShifts = LoadingShift::where('line', $lineCode)
                ->whereBetween('shift_date', [$start12, $end12])
                ->get()
                ->filter(fn (LoadingShift $s) => $s->isUninspected());

            foreach ($localShifts as $s) {
                $ym = $s->shift_date->format('Y-m');
                $d = (int) $s->shift_date->day;
                if (! isset($monthlyAgg[$ym])) {
                    $monthlyAgg[$ym] = ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
                }
                $monthlyAgg[$ym]['count'] += 1;
                $monthlyAgg[$ym]['dm'] += (float) $s->hasil_loading_dm;

                if ($ym === $currentYm) {
                    if (! isset($dailyAgg[$d])) {
                        $dailyAgg[$d] = ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
                    }
                    $dailyAgg[$d]['count'] += 1;
                    $dailyAgg[$d]['dm'] += (float) $s->hasil_loading_dm;
                }
            }
        }

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $dt = $endMonth->copy()->subMonths($i);
            $ym = $dt->format('Y-m');
            $agg = $monthlyAgg[$ym] ?? ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
            $months[] = [
                'label' => $dt->translatedFormat('M y'),
                'target' => 0,
                'count' => (int) $agg['count'],
                'qty' => (int) round($agg['qty']),
                'dm' => round($agg['dm'], 1),
            ];
        }

        $daily = [];
        $daysOverTarget = 0;
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $agg = $dailyAgg[$d] ?? ['count' => 0, 'qty' => 0.0, 'dm' => 0.0];
            if ($agg['count'] > 0) {
                $daysOverTarget++;
            }
            $daily[] = [
                'day' => str_pad((string) $d, 2, '0', STR_PAD_LEFT),
                'target' => 0,
                'count' => (int) $agg['count'],
                'qty' => (int) round($agg['qty']),
                'dm' => round($agg['dm'], 1),
            ];
        }

        return [
            'months' => $months,
            'daily' => $daily,
            'days_over_target' => $daysOverTarget,
        ];
    }

    /**
     * Level 3: Shift Loading Detail (`/supervisor_{line}/{shift}`)
     * Shows 5 tabs (Raw, Trial, Replatting, Striping, Striping Buffing),
     * Target vs Loading vs Unloading Matrix, % Planning vs Realisasi bar,
     * Warna breakdown table & Catatan Loading / Inspeksi.
     */
    public function showShift(Request $request, string $line, LoadingShift $shift): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode || strtoupper($shift->line) !== $lineCode, 404);

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $activeType = $request->string('type')->toString() ?: 'Raw';
        if (! in_array($activeType, LoadingShift::MATERIAL_TYPES, true)) {
            $activeType = 'Raw';
        }

        $shift->load('items');
        $typedItems = $shift->items->where('material_type', $activeType)->values();

        // Build per-Warna breakdown (matching Screenshot 3: Black / Blue / Yellow -> Jumlah Hanger, Qty, Luas, Mikron)
        $colorRows = [];
        $grouped = $typedItems->groupBy('warna');
        $totHgr = 0;
        $totQty = 0.0;
        $totLuas = 0.0;
        $totMikron = 0.0;

        // If Raw tab on seeded shift, scale proportionally to shift header summary so totals match 100%
        $rawItemsLuasSum = max(0.01, (float) $typedItems->sum('luas_dm'));
        $scaleFactor = ($activeType === 'Raw' && $shift->hasil_loading_dm > $rawItemsLuasSum * 1.5)
            ? ($shift->hasil_loading_dm / $rawItemsLuasSum)
            : 1.0;

        foreach ($grouped as $warna => $items) {
            $hgr = $scaleFactor > 1.0
                ? max(1, (int) round($shift->hasil_loading_hanger * ((float) $items->sum('luas_dm') / $rawItemsLuasSum)))
                : $items->pluck('id_hanger')->unique()->count();
            $qty = round((float) $items->sum('qty_pcs') * $scaleFactor, 0);
            $luas = round((float) $items->sum('luas_dm') * $scaleFactor, 2);
            $mikron = round((float) $items->sum('mikron_total') * $scaleFactor, 2);

            $colorRows[] = [
                'warna' => $warna,
                'hanger' => $hgr,
                'qty' => $qty,
                'luas' => $luas,
                'mikron' => $mikron,
            ];
            $totHgr += $hgr;
            $totQty += $qty;
            $totLuas += $luas;
            $totMikron += $mikron;
        }

        $targetHgr = max(1.0, (float) $shift->target_hanger);
        $targetDm = max(1.0, (float) $shift->target_dm);
        $loadHgr = $activeType === 'Raw' ? (float) $shift->hasil_loading_hanger : (float) $totHgr;
        $unloadHgr = $activeType === 'Raw' ? (float) $shift->hasil_unloading_hanger : (float) $totHgr;
        $loadDm = $activeType === 'Raw' ? (float) $shift->hasil_loading_dm : round($totLuas, 2);
        $unloadDm = $activeType === 'Raw' ? (float) $shift->hasil_unloading_dm : round($totLuas, 2);

        $matrix = [
            'target_hgr' => $targetHgr,
            'load_hgr' => $loadHgr,
            'unload_hgr' => $unloadHgr,
            'load_hgr_pct' => round(($loadHgr / $targetHgr) * 100, 1),
            'target_dm' => $targetDm,
            'load_dm' => $loadDm,
            'unload_dm' => $unloadDm,
            'load_dm_pct' => round(($loadDm / $targetDm) * 100, 1),
            'avg_dm_hgr_target' => round($targetDm / $targetHgr, 2),
            'avg_dm_hgr_actual' => $loadHgr > 0 ? round($loadDm / $loadHgr, 1) : 0,
            'insp_total' => (float) $shift->inspeksi_total_dm,
            'insp_ok' => (float) $shift->inspeksi_ok_dm,
            'insp_ng' => (float) $shift->inspeksi_ng_dm,
            'ng_pct' => (float) $shift->ng_pct,
        ];

        return view('lines.loading-shift-detail', [
            'profile' => $profile,
            'allLines' => LineWorkspaceService::LINE_PROFILES,
            'modules' => LineWorkspaceService::SIDEBAR_MODULES,
            'shift' => $shift,
            'activeType' => $activeType,
            'materialTypes' => LoadingShift::MATERIAL_TYPES,
            'matrix' => $matrix,
            'colorRows' => $colorRows,
            'totals' => ['hanger' => $totHgr, 'qty' => $totQty, 'luas' => $totLuas, 'mikron' => $totMikron],
        ]);
    }

    /**
     * Level 4: All Loading Items Detail (`/supervisor_{line}/detail/all_item`)
     * Tabs: `All Loading`, `Planning vs Loading`, `Loading Tidak Diplanning`, `Catatan Planning`.
     */
    public function allItems(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404);

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $shiftId = $request->integer('shift_id');
        $shift = $shiftId
            ? LoadingShift::with('items')->where('line', $lineCode)->findOrFail($shiftId)
            : LoadingShift::with('items')->where('line', $lineCode)->orderByDesc('shift_date')->firstOrFail();

        $tab = $request->string('tab')->toString() ?: 'all';
        $warnaFilter = $request->string('warna')->toString();
        $typeFilter = $request->string('type')->toString();

        $allShiftItems = $shift->items->sortBy(['id_hanger', 'waktu_input_loading'])->values();
        $items = $allShiftItems;

        if ($typeFilter !== '' && in_array($typeFilter, LoadingShift::MATERIAL_TYPES, true)) {
            $items = $items->where('material_type', $typeFilter)->values();
        }
        if ($warnaFilter !== '') {
            $items = $items->where('warna', $warnaFilter)->values();
        }
        if ($tab === 'planned') {
            $items = $items->where('is_planned', true)->values();
        } elseif ($tab === 'unplanned') {
            $items = $items->where('is_planned', false)->values();
        }

        return view('lines.loading-all-items', [
            'profile' => $profile,
            'allLines' => LineWorkspaceService::LINE_PROFILES,
            'modules' => LineWorkspaceService::SIDEBAR_MODULES,
            'shift' => $shift,
            'items' => $items,
            'allItemsCount' => $allShiftItems->count(),
            'plannedCount' => $allShiftItems->where('is_planned', true)->count(),
            'unplannedCount' => $allShiftItems->where('is_planned', false)->count(),
            'tab' => $tab,
            'warnaFilter' => $warnaFilter,
            'typeFilter' => $typeFilter,
            'distinctCus' => $allShiftItems->pluck('cus_code')->unique()->sort()->values(),
            'distinctParts' => $allShiftItems->pluck('nama_part')->unique()->sort()->values(),
            'distinctColors' => $allShiftItems->pluck('warna')->unique()->sort()->values(),
            'distinctMikron' => $allShiftItems->pluck('mikron')->unique()->sort()->values(),
            'distinctHangers' => $allShiftItems->pluck('id_hanger')->unique()->sort()->values(),
            'distinctTimes' => $allShiftItems->pluck('waktu_input_loading')->filter()->unique()->sort()->values(),
        ]);
    }

    /**
     * Export All Loading Items to CSV/Excel (`/supervisor_{line}/detail/export`).
     */
    public function exportItems(Request $request, string $line): StreamedResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404);

        $shiftId = $request->integer('shift_id');
        $shift = $shiftId
            ? LoadingShift::with('items')->where('line', $lineCode)->findOrFail($shiftId)
            : LoadingShift::with('items')->where('line', $lineCode)->orderByDesc('shift_date')->firstOrFail();

        $filename = "loading_{$lineCode}_{$shift->shift_date->format('Ymd')}_{$shift->shift_code}.csv";

        return response()->streamDownload(function () use ($shift) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID Hanger', 'Cus Code', 'Nama Part', 'Warna', 'Mikron', 'Tipe Jig', 'ID Tipe Jig', 'No LOT', 'Waktu Input Loading', 'Qty (pcs)', 'Luas (dm)', 'Subcon', 'Tipe Material', 'Status Planning']);
            foreach ($shift->items->sortBy(['id_hanger', 'waktu_input_loading']) as $it) {
                fputcsv($out, [
                    $it->id_hanger,
                    $it->cus_code,
                    $it->nama_part,
                    $it->warna,
                    $it->mikron,
                    $it->tipe_jig ?: '-',
                    $it->id_tipe_jig ?: '-',
                    $it->no_lot ?: '-',
                    $it->waktu_input_loading,
                    $it->qty_pcs,
                    $it->luas_dm,
                    $it->subcon ?: '-',
                    $it->material_type,
                    $it->is_planned ? 'Sesuai Planning' : 'Tidak Diplanning',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Save/Update Catatan Loading, Catatan Inspeksi & Catatan Planning on a Shift.
     */
    public function updateNotes(Request $request, string $line, LoadingShift $shift): RedirectResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode || strtoupper($shift->line) !== $lineCode, 404);

        $validated = $request->validate([
            'catatan_loading' => ['nullable', 'string', 'max:1000'],
            'catatan_inspeksi' => ['nullable', 'string', 'max:1000'],
            'catatan_planning' => ['nullable', 'string', 'max:1000'],
        ]);

        $shift->update($validated);
        $this->audit->record("Memperbarui catatan shift {$shift->shift_code} ({$shift->leader_name}) Line {$lineCode}");

        return back()->with('success', 'Catatan Loading / Inspeksi / Planning berhasil diperbarui.');
    }

    /**
     * Add a new Loading Item directly to a shift & update shift realization totals.
     */
    public function storeItem(Request $request, string $line, LoadingShift $shift): RedirectResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode || strtoupper($shift->line) !== $lineCode, 404);

        $validated = $request->validate([
            'material_type' => ['required', 'in:Raw,Trial,Replatting,Striping,Striping Buffing'],
            'is_planned' => ['nullable', 'boolean'],
            'id_hanger' => ['required', 'integer', 'min:1'],
            'cus_code' => ['required', 'string', 'max:30'],
            'nama_part' => ['required', 'string', 'max:200'],
            'warna' => ['required', 'string', 'max:50'],
            'mikron' => ['required', 'numeric', 'min:1'],
            'tipe_jig' => ['nullable', 'string', 'max:50'],
            'id_tipe_jig' => ['nullable', 'string', 'max:30'],
            'no_lot' => ['nullable', 'string', 'max:60'],
            'qty_pcs' => ['required', 'numeric', 'min:1'],
            'luas_dm' => ['required', 'numeric', 'min:0.01'],
            'subcon' => ['nullable', 'string', 'max:60'],
        ]);

        $mikronTotal = round((float) $validated['luas_dm'] * (float) $validated['mikron'], 2);

        LoadingItem::create([
            'loading_shift_id' => $shift->id,
            'line' => $lineCode,
            'material_type' => $validated['material_type'],
            'is_planned' => $request->boolean('is_planned', true),
            'id_hanger' => (int) $validated['id_hanger'],
            'cus_code' => strtoupper(trim($validated['cus_code'])),
            'nama_part' => trim($validated['nama_part']),
            'warna' => trim($validated['warna']),
            'mikron' => (float) $validated['mikron'],
            'tipe_jig' => $validated['tipe_jig'] ?: '-',
            'id_tipe_jig' => $validated['id_tipe_jig'] ?: '-',
            'no_lot' => $validated['no_lot'] ?: '-',
            'waktu_input_loading' => now()->format('H:i:s'),
            'qty_pcs' => (float) $validated['qty_pcs'],
            'luas_dm' => (float) $validated['luas_dm'],
            'mikron_total' => $mikronTotal,
            'subcon' => $validated['subcon'] ?: '-',
        ]);

        $shift->increment('hasil_loading_dm', (float) $validated['luas_dm']);
        $shift->increment('loading_mikron', $mikronTotal);
        $this->audit->record("Menambahkan item loading {$validated['nama_part']} pada shift {$shift->shift_code} Line {$lineCode}");

        return back()->with('success', "Item loading {$validated['nama_part']} berhasil ditambahkan ke shift {$shift->shift_code}.");
    }
}
