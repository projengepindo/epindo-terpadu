<?php

namespace App\Http\Controllers;

use App\Support\MasterReplica;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UtilityController extends Controller
{
    /**
     * Display utility dashboard.
     */
    public function index(Request $request): View
    {
        $lineFilter = strtoupper(trim((string) $request->query('line', '')));
        $bulan = max(1, min(12, (int) $request->query('bulan', date('n'))));
        $tahun = max(2020, (int) $request->query('tahun', date('Y')));
        $search = trim((string) $request->query('q', ''));

        $targetAir = collect();
        $targetListrik = collect();

        $totalAirRp = 0;
        $totalListrikKwh = 0;
        $totalListrikRp = 0;

        // Pemakaian bahan bakar (solar & CNG) harian + rekap bulanan.
        $solarDaily = [];
        $cngDaily = [];
        $fuelDates = [];
        $totalSolarLiter = 0;
        $totalSolarRp = 0;
        $totalCng = 0;
        $totalCngRp = 0;
        $solarDays = 0;
        $cngDays = 0;
        $lastSolarTgl = null;
        $lastCngTgl = null;

        // Data grafik garis pemakaian air harian per line (sebulan).
        $chartDates = [];
        $chartSeries = [];
        $airDailyRp = [];

        // Rekap pemakaian air sebulan penuh per line.
        $airMonthly = [];
        $totalAirMonthlyM3 = 0;
        $totalAirMonthlyRp = 0;

        // Efisiensi air per dm2 proses (dm2 dari laporan QC).
        $airPerDm = [];
        $airPerDmSeries = [];
        $airPerDmDates = [];
        $totalAirPerDmM3 = 0;
        $totalAirPerDmLiters = 0;
        $totalAirPerDmRp = 0;
        $totalAirPerDmDm2 = 0;
        $totalAirPerDmRatio = null;
        $bestAirPerDmLine = null;
        $worstAirPerDmLine = null;

        // Rekap pemakaian listrik sebulan penuh per line.
        $listrikMonthly = [];

        try {
            $m = MasterReplica::connection();

            // Ambil data air per line
            $airLines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

                // Data grafik garis pemakaian air harian per line (semua tanggal dalam bulan).
                $chartDateSet = [];
                foreach ($airLines as $line) {
                    if ($lineFilter !== '' && $lineFilter !== $line) {
                        continue;
                    }
                    $table = 'air_'.strtolower($line);
                    try {
                        $rows = $m->table($table)
                            ->whereYear('tgl', $tahun)
                            ->whereMonth('tgl', $bulan)
                            ->orderBy('tgl')
                            ->get();

                        $series = [];
                        $monthly = [
                            'line' => $line,
                            'total_m3' => 0,
                            'total_rp' => 0,
                            'days' => 0,
                            'last_tgl' => null,
                        ];

                        foreach ($rows as $row) {
                            $tglKey = substr((string) $row->tgl, 0, 10);
                            if ($tglKey === '') {
                                continue;
                            }

                            $m3 = 0;
                            $rp = 0;
                            foreach ((array) $row as $key => $val) {
                                if ((str_starts_with($key, 'airkawasan') || str_starts_with($key, 'air50')) && is_numeric($val)) {
                                    $m3 += (float) $val;
                                }
                                if (str_starts_with($key, 'harga_air_') && is_numeric($val)) {
                                    $rp += (float) $val;
                                }
                            }

                            $series[$tglKey] = round(($series[$tglKey] ?? 0) + $m3, 2);
                            $chartDateSet[$tglKey] = true;

                            $airDailyRp[$line][$tglKey] = ($airDailyRp[$line][$tglKey] ?? 0) + $rp;

                            $monthly['total_m3'] += $m3;
                            $monthly['total_rp'] += $rp;
                            $monthly['last_tgl'] = $tglKey;

                            $totalAirMonthlyM3 += $m3;
                            $totalAirMonthlyRp += $rp;
                        }

                        $monthly['days'] = count($series);
                        $monthly['total_m3'] = round($monthly['total_m3'], 2);
                        $airMonthly[$line] = $monthly;

                        $chartSeries[$line] = $series;
                    } catch (\Throwable $e) {
                        // Tabel mungkin tidak ada untuk line ini
                    }
                }
                ksort($chartDateSet);
                $chartDates = array_keys($chartDateSet);

                // Ambil data listrik per line.
                // Pemakaian kWh dihitung dari selisih meter (WBP + LWBP) dikali faktor kali
                // masing-masing line, bukan dari kolom kwh_pakaitotal_* (yang bisa tidak akurat).
                // Faktor kali = rasio meter terhadap kWh (CT ratio / meter constant) per line.
                // PHC memakai tabel listrik_phc1; PZIR tidak punya tabel listrik.
                $listrikConfig = [
                    // Meter PZ6 berskala pulsa: 69 pulsa = 1 kWh.
                    'PZ6' => ['table' => 'listrik_pz6', 'suffix' => 'pz6', 'factor' => 1 / 69],
                    'PN1' => ['table' => 'listrik_pn1', 'suffix' => 'pn1', 'factor' => 30],
                    'PBR' => ['table' => 'listrik_pbr', 'suffix' => 'pbr', 'factor' => 50],
                    'PHC' => ['table' => 'listrik_phc1', 'suffix' => 'phc1', 'factor' => 400],
                    'PEN' => ['table' => 'listrik_pen', 'suffix' => 'pen', 'factor' => 30],
                ];

                foreach ($listrikConfig as $line => $cfg) {
                    if ($lineFilter !== '' && $lineFilter !== $line) {
                        continue;
                    }
                    $table = $cfg['table'];
                    $suffix = $cfg['suffix'];
                    $factor = $cfg['factor'];
                    $mwCol = 'kwh_meteranwbp_'.$suffix;
                    $mlCol = 'kwh_meteranlwbp_'.$suffix;

                    try {
                        $rows = $m->table($table)
                            ->whereYear('tgl', $tahun)
                            ->whereMonth('tgl', $bulan)
                            ->orderBy('tgl')
                            ->get();

                        $byDate = [];
                        foreach ($rows as $row) {
                            $byDate[substr((string) $row->tgl, 0, 10)] = $row;
                        }

                        $totalKwh = 0;
                        $totalRp = 0;
                        $days = 0;
                        $lastTgl = null;

                        foreach ($rows as $row) {
                            $tglKey = substr((string) $row->tgl, 0, 10);
                            if ($tglKey === '') {
                                continue;
                            }

                            $prevKey = substr((string) $row->tgl_terakhir, 0, 10);
                            $prev = $byDate[$prevKey] ?? $m->table($table)->where('tgl', $row->tgl_terakhir)->first();
                            if (! $prev) {
                                continue;
                            }

                            $meterNowW = $row->{$mwCol} ?? null;
                            $meterNowL = $row->{$mlCol} ?? null;
                            $meterPrevW = $prev->{$mwCol} ?? null;
                            $meterPrevL = $prev->{$mlCol} ?? null;

                            if ($meterNowW === null || $meterNowL === null || $meterPrevW === null || $meterPrevL === null) {
                                continue;
                            }

                            $diffW = (float) $meterNowW - (float) $meterPrevW;
                            $diffL = (float) $meterNowL - (float) $meterPrevL;

                            // Abaikan baris dengan meter mundur (reset/ganti meter).
                            if ($diffW < 0 || $diffL < 0) {
                                continue;
                            }

                            $kwh = ($diffW + $diffL) * $factor;
                            $rp = (float) ($row->harga_wbp ?? 0) + (float) ($row->harga_lwbp ?? 0);

                            $totalKwh += $kwh;
                            $totalRp += $rp;
                            $days++;
                            $lastTgl = $tglKey;
                        }

                        $listrikMonthly[$line] = [
                            'line' => $line,
                            'factor' => $factor,
                            'total_kwh' => round($totalKwh, 2),
                            'total_rp' => $totalRp,
                            'days' => $days,
                            'last_tgl' => $lastTgl,
                        ];

                        $totalListrikKwh += $totalKwh;
                        $totalListrikRp += $totalRp;
                    } catch (\Throwable $e) {
                        // Tabel mungkin tidak ada
                    }
                }

                // Ambil data target air
                $targetAir = $m->table('target_air')
                    ->where('bulan', $bulan)
                    ->where('tahun', $tahun)
                    ->when($lineFilter !== '', fn ($q) => $q->where('line', $lineFilter))
                    ->orderBy('line')
                    ->get(['line', 'rp_dm']);

                // Ambil data target listrik
                $targetListrik = $m->table('target_listrik')
                    ->where('bulan', $bulan)
                    ->where('tahun', $tahun)
                    ->when($lineFilter !== '', fn ($q) => $q->where('line', $lineFilter))
                    ->orderBy('line')
                    ->get(['line', 'rp_dm']);

                // ============================================================
                // Efisiensi air per dm2 proses per line.
                // dm2 proses diambil dari laporan QC (inspeksi_dm) per tanggal.
                // Hanya hari yang memiliki data air DAN dm2 yang dihitung,
                // agar rasio tidak terdistorsi oleh hari yang belum lengkap.
                // ============================================================
                try {
                    $dmRows = $m->table('laporan_qc as q')
                        ->join('laporan_qc_productivity as p', 'p.id_laporan_qc', '=', 'q.id')
                        ->whereYear('q.tgl_mulai', $tahun)
                        ->whereMonth('q.tgl_mulai', $bulan)
                        ->groupBy('q.tgl_mulai', 'p.line')
                        ->selectRaw('q.tgl_mulai as tgl, p.line as line, SUM(p.inspeksi_dm) as dm2')
                        ->get();

                    $dmDaily = [];
                    $dmMonthly = [];
                    foreach ($dmRows as $dmRow) {
                        $lineName = strtoupper(trim((string) $dmRow->line));
                        // Tabel air memakai PHC, laporan QC memakai PHC1.
                        if ($lineName === 'PHC1') {
                            $lineName = 'PHC';
                        }
                        if ($lineFilter !== '' && $lineFilter !== $lineName) {
                            continue;
                        }
                        $tglKey = substr((string) $dmRow->tgl, 0, 10);
                        if ($tglKey === '') {
                            continue;
                        }
                        $dmValue = (float) $dmRow->dm2;
                        $dmDaily[$lineName][$tglKey] = ($dmDaily[$lineName][$tglKey] ?? 0) + $dmValue;
                        $dmMonthly[$lineName] = ($dmMonthly[$lineName] ?? 0) + $dmValue;
                    }

                    $ratioDateSet = [];
                    foreach ($airMonthly as $lineName => $am) {
                        $targetKey = $lineName === 'PHC' ? 'PHC1' : $lineName;
                        $targetRow = $targetAir->firstWhere('line', $targetKey);
                        $targetRpDm = $targetRow ? (float) $targetRow->rp_dm : null;

                        $matchedM3 = 0.0;
                        $matchedRp = 0.0;
                        $matchedDm2 = 0.0;
                        $matchedDays = 0;
                        $series = [];

                        foreach (($chartSeries[$lineName] ?? []) as $tglKey => $m3) {
                            $dm2 = $dmDaily[$lineName][$tglKey] ?? null;
                            if ($dm2 === null || $dm2 <= 0) {
                                continue;
                            }

                            $rp = (float) ($airDailyRp[$lineName][$tglKey] ?? 0);
                            $liters = ((float) $m3) * 1000;

                            $matchedM3 += (float) $m3;
                            $matchedRp += $rp;
                            $matchedDm2 += $dm2;
                            $matchedDays++;
                            $series[$tglKey] = round($liters / $dm2, 3);
                            $ratioDateSet[$tglKey] = true;
                        }

                        $lPerDm2 = $matchedDm2 > 0 ? ($matchedM3 * 1000) / $matchedDm2 : null;
                        $rpPerDm2 = $matchedDm2 > 0 ? $matchedRp / $matchedDm2 : null;

                        if ($matchedDays > 0) {
                            $airPerDm[$lineName] = [
                                'line' => $lineName,
                                'days' => $matchedDays,
                                'm3' => round($matchedM3, 2),
                                'dm2' => round($matchedDm2, 2),
                                'liters' => round($matchedM3 * 1000, 2),
                                'l_per_dm2' => $lPerDm2 !== null ? round($lPerDm2, 3) : null,
                                'rp' => round($matchedRp, 2),
                                'rp_per_dm2' => $rpPerDm2 !== null ? round($rpPerDm2, 2) : null,
                                'target_rp_dm' => $targetRpDm,
                                'capaian_rp' => ($targetRpDm !== null && $targetRpDm > 0 && $rpPerDm2 !== null)
                                    ? round(($rpPerDm2 / $targetRpDm) * 100, 1)
                                    : null,
                                'rank' => null,
                            ];

                            $airPerDmSeries[$lineName] = $series;

                            $totalAirPerDmM3 += $matchedM3;
                            $totalAirPerDmLiters += $matchedM3 * 1000;
                            $totalAirPerDmRp += $matchedRp;
                            $totalAirPerDmDm2 += $matchedDm2;
                        }
                    }

                    // Urutkan sesuai urutan line produksi.
                    $lineOrder = array_flip(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN']);
                    uksort($airPerDm, function ($a, $b) use ($lineOrder) {
                        return ($lineOrder[$a] ?? 99) <=> ($lineOrder[$b] ?? 99);
                    });
                    uksort($airPerDmSeries, function ($a, $b) use ($lineOrder) {
                        return ($lineOrder[$a] ?? 99) <=> ($lineOrder[$b] ?? 99);
                    });

                    $ratioDates = array_keys($ratioDateSet);
                    sort($ratioDates);
                    $airPerDmDates = $ratioDates;

                    if ($totalAirPerDmDm2 > 0) {
                        $totalAirPerDmRatio = round(($totalAirPerDmLiters / $totalAirPerDmDm2), 3);

                        $ranked = array_filter($airPerDm, fn ($row) => $row['l_per_dm2'] !== null && $row['days'] > 0);
                        usort($ranked, fn ($a, $b) => $a['l_per_dm2'] <=> $b['l_per_dm2']);
                        if (! empty($ranked)) {
                            $rank = 1;
                            foreach ($ranked as $rankedRow) {
                                $airPerDm[$rankedRow['line']]['rank'] = $rank++;
                            }
                            $bestAirPerDmLine = $ranked[0];
                            $worstAirPerDmLine = $ranked[count($ranked) - 1];
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Utility air per dm2: '.$e->getMessage());
                }

                // Ambil pemakaian solar harian (liter) + biaya per hari.
                try {
                    $rows = $m->table($table)
                        ->whereYear('tgl', $tahun)
                        ->whereMonth('tgl', $bulan)
                        ->orderBy('tgl')
                        ->get();

                    $series = [];
                    $monthly = [
                        'line' => $line,
                        'total_m3' => 0,
                        'total_rp' => 0,
                        'days' => 0,
                        'last_tgl' => null,
                    ];

                    foreach ($rows as $row) {
                        $tglKey = substr((string) $row->tgl, 0, 10);
                        if ($tglKey === '') {
                            continue;
                        }

                        $m3 = 0;
                        $rp = 0;
                        foreach ((array) $row as $key => $val) {
                            if ((str_starts_with($key, 'airkawasan') || str_starts_with($key, 'air50')) && is_numeric($val)) {
                                $m3 += (float) $val;
                            }
                            if (str_starts_with($key, 'harga_air_') && is_numeric($val)) {
                                $rp += (float) $val;
                            }
                        }

                        $series[$tglKey] = round(($series[$tglKey] ?? 0) + $m3, 2);
                        $chartDateSet[$tglKey] = true;

                        $monthly['total_m3'] += $m3;
                        $monthly['total_rp'] += $rp;
                        $monthly['last_tgl'] = $tglKey;

                        $totalAirMonthlyM3 += $m3;
                        $totalAirMonthlyRp += $rp;
                    }

                    $monthly['days'] = count($series);
                    $monthly['total_m3'] = round($monthly['total_m3'], 2);
                    $airMonthly[$line] = $monthly;

                    $chartSeries[$line] = $series;
                } catch (\Throwable $e) {
                    // Tabel mungkin tidak ada untuk line ini
                }
            }
            ksort($chartDateSet);
            $chartDates = array_keys($chartDateSet);

            // Ambil data listrik per line.
            // Pemakaian kWh dihitung dari selisih meter (WBP + LWBP) dikali faktor kali
            // masing-masing line, bukan dari kolom kwh_pakaitotal_* (yang bisa tidak akurat).
            // Faktor kali = rasio meter terhadap kWh (CT ratio / meter constant) per line.
            // PHC memakai tabel listrik_phc1; PZIR tidak punya tabel listrik.
            $listrikConfig = [
                // Meter PZ6 berskala pulsa: 69 pulsa = 1 kWh.
                'PZ6' => ['table' => 'listrik_pz6', 'suffix' => 'pz6', 'factor' => 1 / 69],
                'PN1' => ['table' => 'listrik_pn1', 'suffix' => 'pn1', 'factor' => 30],
                'PBR' => ['table' => 'listrik_pbr', 'suffix' => 'pbr', 'factor' => 50],
                'PHC' => ['table' => 'listrik_phc1', 'suffix' => 'phc1', 'factor' => 400],
                'PEN' => ['table' => 'listrik_pen', 'suffix' => 'pen', 'factor' => 30],
            ];

            foreach ($listrikConfig as $line => $cfg) {
                if ($lineFilter !== '' && $lineFilter !== $line) {
                    continue;
                }
                $table = $cfg['table'];
                $suffix = $cfg['suffix'];
                $factor = $cfg['factor'];
                $mwCol = 'kwh_meteranwbp_'.$suffix;
                $mlCol = 'kwh_meteranlwbp_'.$suffix;

                try {
                    $rows = $m->table($table)
                        ->whereYear('tgl', $tahun)
                        ->whereMonth('tgl', $bulan)
                        ->orderBy('tgl')
                        ->get();

                    $byDate = [];
                    foreach ($rows as $row) {
                        $byDate[substr((string) $row->tgl, 0, 10)] = $row;
                    }

                    $totalKwh = 0;
                    $totalRp = 0;
                    $days = 0;
                    $lastTgl = null;

                    foreach ($rows as $row) {
                        $tglKey = substr((string) $row->tgl, 0, 10);
                        if ($tglKey === '') {
                            continue;
                        }

                        $prevKey = substr((string) $row->tgl_terakhir, 0, 10);
                        $prev = $byDate[$prevKey] ?? $m->table($table)->where('tgl', $row->tgl_terakhir)->first();
                        if (! $prev) {
                            continue;
                        }

                        $meterNowW = $row->{$mwCol} ?? null;
                        $meterNowL = $row->{$mlCol} ?? null;
                        $meterPrevW = $prev->{$mwCol} ?? null;
                        $meterPrevL = $prev->{$mlCol} ?? null;

                        if ($meterNowW === null || $meterNowL === null || $meterPrevW === null || $meterPrevL === null) {
                            continue;
                        }

                        $diffW = (float) $meterNowW - (float) $meterPrevW;
                        $diffL = (float) $meterNowL - (float) $meterPrevL;

                        // Abaikan baris dengan meter mundur (reset/ganti meter).
                        if ($diffW < 0 || $diffL < 0) {
                            continue;
                        }

                        $kwh = ($diffW + $diffL) * $factor;
                        $rp = (float) ($row->harga_wbp ?? 0) + (float) ($row->harga_lwbp ?? 0);

                        $totalKwh += $kwh;
                        $totalRp += $rp;
                        $days++;
                        $lastTgl = $tglKey;
                    }

                    $listrikMonthly[$line] = [
                        'line' => $line,
                        'factor' => $factor,
                        'total_kwh' => round($totalKwh, 2),
                        'total_rp' => $totalRp,
                        'days' => $days,
                        'last_tgl' => $lastTgl,
                    ];

                    $totalListrikKwh += $totalKwh;
                    $totalListrikRp += $totalRp;
                } catch (\Throwable $e) {
                    // Tabel mungkin tidak ada
                }
            }

            // Ambil data target air
            $targetAir = $m->table('target_air')
                ->where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->when($lineFilter !== '', fn ($q) => $q->where('line', $lineFilter))
                ->orderBy('line')
                ->get(['line', 'rp_dm']);

            // Ambil data target listrik
            $targetListrik = $m->table('target_listrik')
                ->where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->when($lineFilter !== '', fn ($q) => $q->where('line', $lineFilter))
                ->orderBy('line')
                ->get(['line', 'rp_dm']);

            // Ambil pemakaian solar harian (liter) + biaya per hari.
            try {
                $solarRows = $m->table('solar')
                    ->whereYear('tgl', $tahun)
                    ->whereMonth('tgl', $bulan)
                    ->whereNotNull('tgl')
                    ->orderBy('tgl')
                    ->get(['tgl', 'solar_pakai', 'harga_solar']);

                foreach ($solarRows as $row) {
                    $tglKey = substr((string) $row->tgl, 0, 10);
                    if ($tglKey === '') {
                        continue;
                    }

                    $liter = (float) ($row->solar_pakai ?? 0);
                    $rp = (float) ($row->harga_solar ?? 0);

                    $solarDaily[$tglKey] = ['liter' => $liter, 'rp' => $rp];
                    $totalSolarLiter += $liter;
                    $totalSolarRp += $rp;
                    $solarDays++;
                    $lastSolarTgl = $tglKey;
                }
            } catch (\Throwable $e) {
                // Tabel solar mungkin tidak ada
            }

            // Ambil pemakaian CNG harian (m³) + biaya per hari.
            try {
                $cngRows = $m->table('cng')
                    ->whereYear('tgl', $tahun)
                    ->whereMonth('tgl', $bulan)
                    ->whereNotNull('tgl')
                    ->orderBy('tgl')
                    ->get(['tgl', 'cng', 'harga']);

                foreach ($cngRows as $row) {
                    $tglKey = substr((string) $row->tgl, 0, 10);
                    if ($tglKey === '') {
                        continue;
                    }

                    $pemakaian = (float) ($row->cng ?? 0);
                    $rp = (float) ($row->harga ?? 0);

                    $cngDaily[$tglKey] = ['pemakaian' => $pemakaian, 'rp' => $rp];
                    $totalCng += $pemakaian;
                    $totalCngRp += $rp;
                    $cngDays++;
                    $lastCngTgl = $tglKey;
                }
            } catch (\Throwable $e) {
                // Tabel cng mungkin tidak ada
            }

            // Tanggal gabungan untuk label grafik harian solar & CNG.
            $fuelDates = array_keys($solarDaily + $cngDaily);
            sort($fuelDates);
        } catch (\Throwable $e) {
            \Log::warning('Utility dashboard: '.$e->getMessage());
        }

        // Hitung target total
        $targetAirTotal = $targetAir->sum('rp_dm');
        $targetListrikTotal = $targetListrik->sum('rp_dm');

        // Total biaya air memakai total bulanan (kartu Total Biaya Utilitas).
        $totalAirRp = $totalAirMonthlyRp;

        // Hitung persentase capaian target (pemakaian air sebulan vs target bulanan)
        $airPct = $targetAirTotal > 0 ? round(($totalAirMonthlyRp / $targetAirTotal) * 100, 1) : 0;
        $listrikPct = $targetListrikTotal > 0 ? round(($totalListrikRp / $targetListrikTotal) * 100, 1) : 0;

        return view('utility.index', [
            'lineFilter' => $lineFilter,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'search' => $search,
            'chartDates' => $chartDates,
            'chartSeries' => $chartSeries,
            'airMonthly' => $airMonthly,
            'airPerDm' => $airPerDm,
            'airPerDmSeries' => $airPerDmSeries,
            'airPerDmDates' => $airPerDmDates,
            'totalAirPerDmM3' => round($totalAirPerDmM3, 2),
            'totalAirPerDmLiters' => round($totalAirPerDmLiters, 2),
            'totalAirPerDmRp' => round($totalAirPerDmRp, 2),
            'totalAirPerDmDm2' => round($totalAirPerDmDm2, 2),
            'totalAirPerDmRatio' => $totalAirPerDmRatio,
            'bestAirPerDmLine' => $bestAirPerDmLine,
            'worstAirPerDmLine' => $worstAirPerDmLine,
            'totalAirMonthlyM3' => round($totalAirMonthlyM3, 2),
            'totalAirMonthlyRp' => $totalAirMonthlyRp,
            'listrikMonthly' => $listrikMonthly,
            'solarDaily' => $solarDaily,
            'cngDaily' => $cngDaily,
            'fuelDates' => $fuelDates,
            'solarDays' => $solarDays,
            'cngDays' => $cngDays,
            'lastSolarTgl' => $lastSolarTgl,
            'lastCngTgl' => $lastCngTgl,
            'totalSolarLiter' => $totalSolarLiter,
            'totalSolarRp' => $totalSolarRp,
            'totalCng' => $totalCng,
            'totalCngRp' => $totalCngRp,
            'targetAir' => $targetAir,
            'targetListrik' => $targetListrik,
            'totalAirRp' => $totalAirRp,
            'totalListrikKwh' => $totalListrikKwh,
            'totalListrikRp' => $totalListrikRp,
            'targetAirTotal' => $targetAirTotal,
            'targetListrikTotal' => $targetListrikTotal,
            'airPct' => $airPct,
            'listrikPct' => $listrikPct,
        ]);
    }
}
