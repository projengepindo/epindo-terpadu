<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi data Dashboard Biaya Produksi vs Hasil Produksi vs Sales vs Claim vs Balance
 * (All Lines & Per Line) langsung dari server induk ERP `project_epindo` sesuai EAiSY.
 */
class EaisyFinancialDashboardService
{
    public const LINES = ['PN1', 'PBR', 'PEN', 'PZIR', 'PHC1', 'PZ6'];

    public const COST_KEYS = [
        'biaya_chemical' => ['label' => 'Biaya Chemical', 'color' => '#f472b6'],
        'biaya_alat_bantu' => ['label' => 'Biaya Alat Bantu', 'color' => '#4ade80'],
        'biaya_pp_prod' => ['label' => 'Biaya PP Prod', 'color' => '#fb923c'],
        'biaya_pp_mtc' => ['label' => 'Biaya PP Mtc', 'color' => '#facc15'],
        'biaya_pp_umum' => ['label' => 'Biaya PP Umum', 'color' => '#fde047'],
        'biaya_utility_listrik' => ['label' => 'Biaya Utility Listrik', 'color' => '#cbd5e1'],
        'biaya_utility_air' => ['label' => 'Biaya Utility Air', 'color' => '#34d399'],
        'biaya_utility_boiler' => ['label' => 'Biaya Utility Boiler', 'color' => '#d97706'],
        'biaya_mp_langsung' => ['label' => 'Biaya MP Langsung', 'color' => '#a78bfa'],
        'biaya_mp_tidak_langsung' => ['label' => 'Biaya MP Tidak Langsung', 'color' => '#4db6ac'],
        'biaya_mp_adm' => ['label' => 'Biaya MP Adm', 'color' => '#7e57c2'],
    ];

    public const LINE_COLORS = [
        'PN1' => '#ef4444',
        'PBR' => '#22c55e',
        'PEN' => '#2563eb',
        'PZIR' => '#d946ef',
        'PHC1' => '#facc15',
        'PZ6' => '#22d3ee',
    ];

    public function build(int $year, int $month, bool $fresh = false): array
    {
        $cacheKey = "eaisy_financial_dashboard:{$year}-{$month}";
        if (! $fresh && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $data = $this->compute($year, $month);
        if ($data['connected']) {
            Cache::put($cacheKey, $data, now()->addMinutes(5));
        }

        return $data;
    }

    private function compute(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->format('Y-m-d');
        $end = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');

        $perLine = [];
        foreach (self::LINES as $l) {
            $perLine[$l] = [
                'line' => $l,
                'biaya_chemical' => 0.0,
                'biaya_alat_bantu' => 0.0,
                'biaya_pp_prod' => 0.0,
                'biaya_pp_mtc' => 0.0,
                'biaya_pp_umum' => 0.0,
                'biaya_utility_listrik' => 0.0,
                'biaya_utility_air' => 0.0,
                'biaya_utility_boiler' => 0.0,
                'biaya_mp_langsung' => 0.0,
                'biaya_mp_tidak_langsung' => 0.0,
                'biaya_mp_adm' => 0.0,
                'biaya_total' => 0.0,
                'hasil_produksi' => 0.0,
                'harga_bf' => 0.0,
                'sales' => 0.0,
                'claim' => 0.0,
                'balance' => 0.0,
            ];
        }

        $connected = false;
        $mpMonthUsed = $month;
        $today = now('Asia/Jakarta')->startOfDay();
        $mpProrata = $this->computeWorkdayProrata($year, $month, $today);
        $mpFactor = $mpProrata['factor'];

        $masterAllowed = (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.database'))
            && Cache::get('epindo_master.available') !== false;

        if ($masterAllowed) {
            try {
                $db = DB::connection('epindo_master');
                $db->getPdo();
                Cache::put('epindo_master.available', true, 60);
                $connected = true;

                // 1. Hasil Produksi & Harga BF per Line (loading_*)
                $loadTables = [
                    'PN1' => 'loading_nikel',
                    'PBR' => 'loading_barrel',
                    'PEN' => 'loading_pen',
                    'PZIR' => 'loading_pzir',
                    'PHC1' => 'loading_phc',
                    'PZ6' => 'loading_pz6',
                ];
                foreach ($loadTables as $lCode => $tbl) {
                    try {
                        $row = $db->table($tbl)
                            ->whereNull('deleted_at')
                            ->whereBetween('tgl_input_loading', [$start, $end])
                            ->selectRaw('COALESCE(SUM(COALESCE(qty, 0) * COALESCE(pricetotal, 0)), 0) as hasil, COALESCE(SUM(COALESCE(qty, 0) * COALESCE(pricebf, 0)), 0) as bf')
                            ->first();
                        $perLine[$lCode]['hasil_produksi'] = round((float) ($row->hasil ?? 0), 0);
                        $perLine[$lCode]['harga_bf'] = round((float) ($row->bf ?? 0), 0);
                    } catch (\Throwable) {
                    }
                }

                // Proporsi tiap line berdasarkan Hasil Produksi (untuk alokasi biaya shared/umum)
                $totalHasil = array_sum(array_column($perLine, 'hasil_produksi'));
                $shares = [];
                foreach (self::LINES as $lCode) {
                    $shares[$lCode] = $totalHasil > 0
                        ? $perLine[$lCode]['hasil_produksi'] / $totalHasil
                        : (1 / count(self::LINES));
                }

                // 2. Sales per Line (sj_customer + item_sj_customer + part_all)
                try {
                    $salesRows = $db->table('sj_customer as s')
                        ->join('item_sj_customer as i', 'i.sj_id', '=', 's.id')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
                        ->whereNull('s.deleted_at')
                        ->whereNull('s.status_batal')
                        ->whereNull('i.deleted_at')
                        ->whereBetween('s.tgl_terbit', [$start, $end])
                        ->where('s.keterangan', 'Ditagih')
                        ->selectRaw('UPPER(COALESCE(p.processline1, "")) as line, COALESCE(SUM(COALESCE(i.qty, 0) * COALESCE(i.pricetotal, 0)), 0) as total_sales')
                        ->groupBy('line')
                        ->get();

                    $unmappedSales = 0.0;
                    foreach ($salesRows as $sr) {
                        $lCode = $this->normalizeLine((string) $sr->line);
                        $val = (float) ($sr->total_sales ?? 0);
                        if ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['sales'] += $val;
                        } else {
                            $unmappedSales += $val;
                        }
                    }
                    if ($unmappedSales > 0) {
                        foreach (self::LINES as $lCode) {
                            $perLine[$lCode]['sales'] += $unmappedSales * $shares[$lCode];
                        }
                    }
                } catch (\Throwable) {
                }

                // 3. Claim per Line (inspeksi_return + part_all)
                try {
                    $claimRows = $db->table('inspeksi_return as r')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'r.part_id')
                        ->whereBetween('r.created_at', [$start.' 00:00:00', $end.' 23:59:59'])
                        ->selectRaw('UPPER(COALESCE(p.processline1, "")) as line, COALESCE(SUM(COALESCE(r.qty, 0) * COALESCE(NULLIF(p.pricetotal, 0), p.priceplatting, 0)), 0) as total_claim')
                        ->groupBy('line')
                        ->get();

                    foreach ($claimRows as $cr) {
                        $lCode = $this->normalizeLine((string) $cr->line);
                        if ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['claim'] += (float) ($cr->total_claim ?? 0);
                        }
                    }
                } catch (\Throwable) {
                }

                // 4. Biaya Chemical (usage_chemical)
                try {
                    $chemRows = $db->table('usage_chemical')
                        ->whereNull('deleted_at')
                        ->whereBetween('tgl', [$start, $end])
                        ->selectRaw('UPPER(COALESCE(line, "")) as line, COALESCE(SUM(COALESCE(harga, 0)), 0) as total_harga')
                        ->groupBy('line')
                        ->get();

                    $sharedChem = 0.0;
                    foreach ($chemRows as $cr) {
                        $lCode = $this->normalizeLine((string) $cr->line);
                        $val = (float) ($cr->total_harga ?? 0);
                        if ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['biaya_chemical'] += $val;
                        } else {
                            $sharedChem += $val;
                        }
                    }
                    if ($sharedChem > 0) {
                        foreach (self::LINES as $lCode) {
                            $perLine[$lCode]['biaya_chemical'] += $sharedChem * $shares[$lCode];
                        }
                    }
                } catch (\Throwable) {
                }

                // 5. Biaya Alat Bantu (pemakaian_non_chemical — kolom harga sudah total Rp)
                try {
                    $abRows = $db->table('pemakaian_non_chemical')
                        ->whereBetween('tgl', [$start, $end])
                        ->selectRaw('UPPER(COALESCE(line, "")) as line, COALESCE(SUM(COALESCE(harga, 0)), 0) as total_harga')
                        ->groupBy('line')
                        ->get();

                    $sharedAb = 0.0;
                    foreach ($abRows as $ar) {
                        $lCode = $this->normalizeLine((string) $ar->line);
                        $val = (float) ($ar->total_harga ?? 0);
                        if ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['biaya_alat_bantu'] += $val;
                        } else {
                            $sharedAb += $val;
                        }
                    }
                    if ($sharedAb > 0) {
                        foreach (self::LINES as $lCode) {
                            $perLine[$lCode]['biaya_alat_bantu'] += $sharedAb * $shares[$lCode];
                        }
                    }
                } catch (\Throwable) {
                }

                // 6. Biaya PP Prod / PP Mtc / PP Umum (budget_purch disetujui + item_budget_purch)
                try {
                    $ppRows = $db->table('budget_purch as b')
                        ->join('item_budget_purch as ib', 'ib.id_budget_purch', '=', 'b.id')
                        ->whereNull('b.deleted_at')
                        ->whereNull('ib.deleted_at')
                        ->where('b.status', 'Approve Presdir')
                        ->where('b.tahun', $year)
                        ->where('b.bulan', $month)
                        ->selectRaw('UPPER(COALESCE(b.departemen, "")) as dept, UPPER(COALESCE(b.sub_departemen, "")) as sub_dept, COALESCE(SUM(COALESCE(ib.total_harga_acc, ib.total_harga, 0)), 0) as total_rp')
                        ->groupBy('dept', 'sub_dept')
                        ->get();

                    $ppProdShared = 0.0;
                    $ppMtcTotal = 0.0;
                    $ppUmumTotal = 0.0;

                    foreach ($ppRows as $pr) {
                        $dept = (string) $pr->dept;
                        $sub = (string) $pr->sub_dept;
                        $val = (float) ($pr->total_rp ?? 0);
                        $lCode = $this->normalizeLine($sub) ?: $this->normalizeLine($dept);

                        if (str_contains($dept, 'MTC') || str_contains($dept, 'MAINT')) {
                            $ppMtcTotal += $val;
                        } elseif ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['biaya_pp_prod'] += $val;
                        } elseif (str_contains($dept, 'PROD') || str_contains($dept, 'ENG') || str_contains($dept, 'QA') || str_contains($dept, 'QC')) {
                            $ppProdShared += $val;
                        } else {
                            $ppUmumTotal += $val;
                        }
                    }

                    foreach (self::LINES as $lCode) {
                        $perLine[$lCode]['biaya_pp_prod'] += $ppProdShared * $shares[$lCode];
                        $perLine[$lCode]['biaya_pp_mtc'] += $ppMtcTotal * $shares[$lCode];
                        $perLine[$lCode]['biaya_pp_umum'] += $ppUmumTotal * $shares[$lCode];
                    }
                } catch (\Throwable) {
                }

                // 7. Biaya Utility Listrik (listrik_* per line + shared chiller/depan/belakang/figc)
                $directListrik = [
                    'PN1' => 'listrik_pn1',
                    'PBR' => 'listrik_pbr',
                    'PEN' => 'listrik_pen',
                    'PHC1' => 'listrik_phc1',
                    'PZ6' => 'listrik_pz6',
                ];
                foreach ($directListrik as $lCode => $tbl) {
                    try {
                        $val = (float) $db->table($tbl)
                            ->whereBetween('tgl', [$start, $end])
                            ->selectRaw('COALESCE(SUM(COALESCE(harga_wbp, 0) + COALESCE(harga_lwbp, 0)), 0) as rp')
                            ->value('rp');
                        $perLine[$lCode]['biaya_utility_listrik'] += $val;
                    } catch (\Throwable) {
                    }
                }
                $sharedListrik = 0.0;
                foreach (['listrik_chiller', 'listrik_depan', 'listrik_belakang', 'listrik_figc'] as $tbl) {
                    try {
                        $sharedListrik += (float) $db->table($tbl)
                            ->whereBetween('tgl', [$start, $end])
                            ->selectRaw('COALESCE(SUM(COALESCE(harga_wbp, 0) + COALESCE(harga_lwbp, 0)), 0) as rp')
                            ->value('rp');
                    } catch (\Throwable) {
                    }
                }
                if ($sharedListrik > 0) {
                    foreach (self::LINES as $lCode) {
                        $perLine[$lCode]['biaya_utility_listrik'] += $sharedListrik * $shares[$lCode];
                    }
                }

                // 8. Biaya Utility Air
                try {
                    $airVol = (float) $db->table('air')
                        ->whereBetween('tgl', [$start, $end])
                        ->selectRaw('COALESCE(SUM(COALESCE(total_total, total_airkawasan, air_kawasan_lab, 0)), 0) as vol')
                        ->value('vol');
                    $airTarif = (float) ($db->table('utility_air')->avg('harga') ?: 4492);
                    $totalAirRp = $airVol * $airTarif;
                    if ($totalAirRp > 0) {
                        foreach (self::LINES as $lCode) {
                            $perLine[$lCode]['biaya_utility_air'] += $totalAirRp * $shares[$lCode];
                        }
                    }
                } catch (\Throwable) {
                }

                // 9. Biaya Utility Boiler (solar + cng dialokasikan via persentase_boiler)
                try {
                    $solarRp = (float) $db->table('solar')
                        ->whereBetween('tgl', [$start, $end])
                        ->selectRaw('COALESCE(SUM(COALESCE(harga_solar, 0)), 0) as rp')
                        ->value('rp');
                    $cngRp = (float) $db->table('cng')
                        ->whereBetween('tgl', [$start, $end])
                        ->selectRaw('COALESCE(SUM(COALESCE(harga, 0)), 0) as rp')
                        ->value('rp');
                    $totalBoiler = $solarRp + $cngRp;

                    $boilerPct = $db->table('persentase_boiler')->pluck('persentase', 'line')->mapWithKeys(function ($v, $k) {
                        $norm = $this->normalizeLine((string) $k);

                        return $norm ? [$norm => (float) $v] : [];
                    })->all();
                    $pctSum = array_sum($boilerPct) ?: 100.0;

                    if ($totalBoiler > 0) {
                        foreach (self::LINES as $lCode) {
                            $p = $boilerPct[$lCode] ?? (100.0 / count(self::LINES));
                            $perLine[$lCode]['biaya_utility_boiler'] += $totalBoiler * ($p / $pctSum);
                        }
                    }
                } catch (\Throwable) {
                }

                // 10. Biaya MP Langsung, MP Tidak Langsung, MP Adm (fallback ke bulan terakhir yg terisi di tahun yg sama)
                try {
                    $mpRows = $db->table('harga_mp')
                        ->where('tahun', $year)
                        ->where('bulan', $month)
                        ->get(['line', 'harga']);

                    if ($mpRows->isEmpty()) {
                        $latestMpMonth = (int) ($db->table('harga_mp')->where('tahun', $year)->where('bulan', '<=', $month)->max('bulan') ?: 0);
                        if ($latestMpMonth > 0) {
                            $mpMonthUsed = $latestMpMonth;
                            $mpRows = $db->table('harga_mp')
                                ->where('tahun', $year)
                                ->where('bulan', $latestMpMonth)
                                ->get(['line', 'harga']);
                        }
                    }

                    foreach ($mpRows as $mr) {
                        $lCode = $this->normalizeLine((string) $mr->line);
                        if ($lCode && isset($perLine[$lCode])) {
                            $perLine[$lCode]['biaya_mp_langsung'] += (float) ($mr->harga ?? 0) * $mpFactor;
                        }
                    }

                    $mpIndirect = (float) $db->table('harga_mp_tidak_langsung')
                        ->whereNull('deleted_at')
                        ->where('tahun', $year)
                        ->where('bulan', $mpMonthUsed)
                        ->sum('total_rp') * $mpFactor;

                    $mpAdm = (float) $db->table('harga_mp_adm')
                        ->whereNull('deleted_at')
                        ->where('tahun', $year)
                        ->where('bulan', $mpMonthUsed)
                        ->sum('total_rp') * $mpFactor;

                    foreach (self::LINES as $lCode) {
                        $perLine[$lCode]['biaya_mp_tidak_langsung'] += $mpIndirect * $shares[$lCode];
                        $perLine[$lCode]['biaya_mp_adm'] += $mpAdm * $shares[$lCode];
                    }
                } catch (\Throwable) {
                }
            } catch (\Throwable) {
                $connected = false;
                Cache::put('epindo_master.available', false, 60);
            }
        }

        // Hitung total biaya & balance per line + grand totals
        $totals = [
            'biaya_total' => 0.0,
            'hasil_produksi' => 0.0,
            'harga_bf' => 0.0,
            'sales' => 0.0,
            'claim' => 0.0,
            'balance' => 0.0,
            'costs' => [],
        ];
        foreach (array_keys(self::COST_KEYS) as $ck) {
            $totals['costs'][$ck] = 0.0;
        }

        foreach (self::LINES as $lCode) {
            $biayaLine = 0.0;
            foreach (array_keys(self::COST_KEYS) as $ck) {
                $perLine[$lCode][$ck] = round($perLine[$lCode][$ck], 0);
                $biayaLine += $perLine[$lCode][$ck];
                $totals['costs'][$ck] += $perLine[$lCode][$ck];
            }
            $perLine[$lCode]['biaya_total'] = round($biayaLine, 0);
            $perLine[$lCode]['hasil_produksi'] = round($perLine[$lCode]['hasil_produksi'], 0);
            $perLine[$lCode]['harga_bf'] = round($perLine[$lCode]['harga_bf'], 0);
            $perLine[$lCode]['sales'] = round($perLine[$lCode]['sales'], 0);
            $perLine[$lCode]['claim'] = round($perLine[$lCode]['claim'], 0);
            $perLine[$lCode]['balance'] = round($perLine[$lCode]['hasil_produksi'] - $perLine[$lCode]['biaya_total'] - $perLine[$lCode]['claim'], 0);

            $totals['biaya_total'] += $perLine[$lCode]['biaya_total'];
            $totals['hasil_produksi'] += $perLine[$lCode]['hasil_produksi'];
            $totals['harga_bf'] += $perLine[$lCode]['harga_bf'];
            $totals['sales'] += $perLine[$lCode]['sales'];
            $totals['claim'] += $perLine[$lCode]['claim'];
            $totals['balance'] += $perLine[$lCode]['balance'];
        }

        $marginPct = $totals['hasil_produksi'] > 0
            ? round(($totals['balance'] / $totals['hasil_produksi']) * 100, 1)
            : 0.0;

        return [
            'connected' => $connected,
            'year' => $year,
            'month' => $month,
            'mp_month_used' => $mpMonthUsed,
            'mp_prorata' => $mpProrata,
            'lines' => self::LINES,
            'line_colors' => self::LINE_COLORS,
            'cost_meta' => self::COST_KEYS,
            'per_line' => $perLine,
            'totals' => $totals,
            'margin_pct' => $marginPct,
        ];
    }

    /**
     * Hitung faktor prorata biaya Man Power berdasarkan hari kerja (Senin–Sabtu,
     * kecuali Minggu & hari libur nasional) sampai dengan tanggal hari ini.
     *
     * @return array{elapsed_workdays:int, total_workdays:int, factor:float, pct:float}
     */
    private function computeWorkdayProrata(int $year, int $month, Carbon $today): array
    {
        $holidays = [
            "{$year}-01-01",
            "{$year}-05-01",
            "{$year}-06-01",
            "{$year}-08-17",
            "{$year}-12-25",
        ];

        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        $totalWorkdays = 0;
        $elapsedWorkdays = 0;

        $isFutureMonth = $monthStart->gt($today);
        $isPastMonth = $monthEnd->lt($today);

        for ($d = $monthStart->copy(); $d->lte($monthEnd); $d->addDay()) {
            if ($d->isSunday() || in_array($d->format('Y-m-d'), $holidays, true)) {
                continue;
            }
            $totalWorkdays++;
            if ($isPastMonth || (! $isFutureMonth && $d->lte($today))) {
                $elapsedWorkdays++;
            }
        }

        $totalWorkdays = max(1, $totalWorkdays);
        $factor = $isFutureMonth ? 0.0 : ($isPastMonth ? 1.0 : ($elapsedWorkdays / $totalWorkdays));

        return [
            'elapsed_workdays' => $elapsedWorkdays,
            'total_workdays' => $totalWorkdays,
            'factor' => $factor,
            'pct' => round($factor * 100, 1),
        ];
    }

    private function normalizeLine(string $raw): ?string
    {
        $u = strtoupper(trim($raw));
        if ($u === '') {
            return null;
        }
        if (in_array($u, ['PHC', 'PHC1'], true)) {
            return 'PHC1';
        }
        if (in_array($u, ['PBR', 'BARREL'], true)) {
            return 'PBR';
        }
        if (in_array($u, ['PN1', 'NIKEL', 'NICKEL'], true)) {
            return 'PN1';
        }
        if (in_array($u, ['PZ6', 'PZIR', 'PEN'], true)) {
            return $u;
        }

        return null;
    }
}
