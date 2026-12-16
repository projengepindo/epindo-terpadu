<?php

namespace App\Services;

use App\Enums\RepairStatus;
use App\Models\RepairOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard Operasional GA (Armada Kendaraan, Pajak/KIR, Maintenance Kendaraan,
 * Rute & BBM, Budget GA) + Dashboard Keterlambatan SPP yang ditujukan ke GA
 * beserta analisa & rekomendasi otomatis — ditampilkan pada Departemen HSE / SHE.
 */
class GaDashboardService
{
    public function build(): array
    {
        $today = now('Asia/Jakarta')->startOfDay();
        $year = (int) $today->year;

        $vehicles = [];
        $pajakSummary = ['ok' => 0, 'soon' => 0, 'overdue' => 0, 'unknown' => 0];
        $kirSummary = ['ok' => 0, 'soon' => 0, 'overdue' => 0, 'unknown' => 0];
        $overduePajakList = [];
        $overdueKirList = [];

        $mtcRows = [];
        $mtcSummary = [
            'total' => 0,
            'done' => 0,
            'open' => 0,
            'plan_cost' => 0.0,
            'actual_cost' => 0.0,
            'variance' => 0.0,
            'history_count' => 0,
        ];

        $opsSummary = [
            'rute_count' => 0,
            'multi_drop_count' => 0,
            'bbm_count' => 0,
            'bbm_liters' => 0.0,
            'bbm_cost' => 0.0,
            'budget_ga_count' => 0,
            'budget_ga_total' => 0.0,
            'ga_headcount' => 0,
        ];

        $connected = false;

        if ((bool) env('EPINDO_MASTER_ENABLED', true) && ! empty(config('database.connections.epindo_master.database'))) {
            try {
                $db = DB::connection('epindo_master');
                $db->getPdo();
                $connected = true;

                // 1. Armada Kendaraan (kendaraan)
                $rawVehicles = $db->table('kendaraan')->orderBy('id')->get();
                foreach ($rawVehicles as $v) {
                    $pajakInfo = $this->classifyDueDate($v->tgl_pajak ?? null, $today);
                    $kirInfo = $this->classifyDueDate($v->tgl_kir ?? null, $today);

                    $pajakSummary[$pajakInfo['status']]++;
                    $kirSummary[$kirInfo['status']]++;

                    if ($pajakInfo['status'] === 'overdue' || $pajakInfo['status'] === 'soon') {
                        $overduePajakList[] = [
                            'no' => $v->no_kendaraan,
                            'nopol' => $v->no_polisi,
                            'status' => $pajakInfo['status'],
                            'label' => $pajakInfo['label'],
                        ];
                    }
                    if ($kirInfo['status'] === 'overdue' || $kirInfo['status'] === 'soon') {
                        $overdueKirList[] = [
                            'no' => $v->no_kendaraan,
                            'nopol' => $v->no_polisi,
                            'status' => $kirInfo['status'],
                            'label' => $kirInfo['label'],
                        ];
                    }

                    $vehicles[] = [
                        'id' => $v->id,
                        'no_kendaraan' => $v->no_kendaraan ?? '-',
                        'no_polisi' => $v->no_polisi ?? '-',
                        'sopir' => ($v->sopir && $v->sopir !== '-') ? $v->sopir : '-',
                        'tipe' => $v->tipe ?? '-',
                        'km_now' => (float) ($v->km_now ?? 0),
                        'rasio_bbm' => (float) ($v->rasio_bbm_km_per_liter ?? 0),
                        'pajak' => $pajakInfo,
                        'kir' => $kirInfo,
                    ];
                }

                // 2. Maintenance Kendaraan (jadwal_mtc_kendaraan + history_mtc_kendaraan)
                $vehMap = collect($vehicles)->keyBy('id');
                $rawMtc = $db->table('jadwal_mtc_kendaraan')
                    ->whereNull('deleted_at')
                    ->orderByDesc('id')
                    ->get();

                $mtcSummary['total'] = $rawMtc->count();
                foreach ($rawMtc as $m) {
                    $isDone = stripos((string) ($m->status_control ?? ''), 'selesai') !== false;
                    if ($isDone) {
                        $mtcSummary['done']++;
                    } else {
                        $mtcSummary['open']++;
                    }
                    $plan = (float) ($m->cost_plan_budget ?? 0);
                    $actual = (float) ($m->cost_actual_budget ?? 0);
                    $mtcSummary['plan_cost'] += $plan;
                    $mtcSummary['actual_cost'] += $actual;

                    if (count($mtcRows) < 12) {
                        $veh = $vehMap->get($m->kendaraan_id);
                        $mtcRows[] = [
                            'kendaraan' => $veh ? "{$veh['no_kendaraan']} ({$veh['no_polisi']})" : "Unit #{$m->kendaraan_id}",
                            'kategori' => $m->kategori ?? '-',
                            'deskripsi' => $m->desc_kerusakan ?? '-',
                            'tgl_plan' => $m->tgl_plan_budget ? Carbon::parse($m->tgl_plan_budget)->format('d/m/Y') : '-',
                            'tgl_actual' => $m->tgl_actual_budget ? Carbon::parse($m->tgl_actual_budget)->format('d/m/Y') : '-',
                            'plan_cost' => $plan,
                            'actual_cost' => $actual,
                            'status' => $m->status_control ?? 'Proses',
                            'is_done' => $isDone,
                        ];
                    }
                }
                $mtcSummary['variance'] = $mtcSummary['actual_cost'] - $mtcSummary['plan_cost'];
                $mtcSummary['history_count'] = (int) $db->table('history_mtc_kendaraan')->count();

                // 3. Rute, BBM, Budget GA & SDM GA
                $opsSummary['rute_count'] = (int) $db->table('rute_kendaraan')->count();
                $opsSummary['multi_drop_count'] = (int) $db->table('rute_multi_drop_kendaraan')->count();

                $bbmAgg = $db->table('pembelian_bbm')
                    ->whereNull('deleted_at')
                    ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(jml_liter), 0) as liters, COALESCE(SUM(total_harga), 0) as cost')
                    ->first();
                $opsSummary['bbm_count'] = (int) ($bbmAgg->cnt ?? 0);
                $opsSummary['bbm_liters'] = round((float) ($bbmAgg->liters ?? 0), 1);
                $opsSummary['bbm_cost'] = round((float) ($bbmAgg->cost ?? 0), 0);

                $budgetAgg = $db->table('budget_purch as b')
                    ->leftJoin('item_budget_purch as ib', function ($j) {
                        $j->on('ib.id_budget_purch', '=', 'b.id')->whereNull('ib.deleted_at');
                    })
                    ->whereNull('b.deleted_at')
                    ->whereRaw("UPPER(COALESCE(b.departemen, '')) LIKE '%GA%'")
                    ->where('b.tahun', $year)
                    ->selectRaw('COUNT(DISTINCT b.id) as cnt, COALESCE(SUM(COALESCE(ib.total_harga_acc, ib.total_harga, 0)), 0) as total_rp')
                    ->first();
                $opsSummary['budget_ga_count'] = (int) ($budgetAgg->cnt ?? 0);
                $opsSummary['budget_ga_total'] = round((float) ($budgetAgg->total_rp ?? 0), 0);

                $opsSummary['ga_headcount'] = (int) $db->table('karyawan_all')
                    ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                    ->where(function ($q) {
                        $q->whereRaw("UPPER(COALESCE(lane, '')) = 'GA'")
                            ->orWhereRaw("UPPER(COALESCE(sub_departemen, '')) IN ('GA', 'SECURITY')");
                    })
                    ->count();
            } catch (\Throwable) {
                $connected = false;
            }
        }

        // 4. Dashboard Keterlambatan SPP yang Ditujukan ke GA
        $gaOrders = RepairOrder::with(['reschedules'])
            ->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(COALESCE(kepada, ''))) IN ('GA', 'GENERAL AFFAIRS', 'UMUM')")
                    ->orWhereRaw("UPPER(COALESCE(kepada, '')) LIKE '%GA%'");
            })
            ->orderByDesc('tanggal_request')
            ->orderByDesc('id')
            ->get();

        $sppSummary = [
            'total' => $gaOrders->count(),
            'completed_ontime' => 0,
            'completed_late' => 0,
            'open_ontrack' => 0,
            'open_overdue' => 0,
            'sla_pct' => 100.0,
            'avg_delay_days' => 0.0,
        ];
        $delayDaysArr = [];
        $sppRows = [];

        foreach ($gaOrders as $ord) {
            $isClosed = $ord->status === RepairStatus::Completed;
            $commit = $ord->effective_commitment_date?->copy()->startOfDay();
            $endRef = $isClosed && $ord->completed_at ? $ord->completed_at->copy()->startOfDay() : $today;
            $delayDays = ($commit && $endRef->gt($commit)) ? (int) $commit->diffInDays($endRef) : 0;

            if ($isClosed) {
                if ($delayDays > 0) {
                    $sppSummary['completed_late']++;
                    $delayDaysArr[] = $delayDays;
                    $slaState = 'Selesai Terlambat';
                    $slaColor = 'amber';
                } else {
                    $sppSummary['completed_ontime']++;
                    $slaState = 'Selesai On-Time';
                    $slaColor = 'emerald';
                }
            } else {
                if ($delayDays > 0) {
                    $sppSummary['open_overdue']++;
                    $delayDaysArr[] = $delayDays;
                    $slaState = 'OVERDUE';
                    $slaColor = 'rose';
                } else {
                    $sppSummary['open_ontrack']++;
                    $slaState = 'On-Track';
                    $slaColor = 'sky';
                }
            }

            $sppRows[] = [
                'id' => $ord->id,
                'nomor' => $ord->nomor,
                'tanggal_request' => $ord->tanggal_request?->format('d/m/Y') ?? '-',
                'dari_line' => $ord->dari_line ?? '-',
                'nama_alat' => $ord->nama_alat ?? '-',
                'detail' => $ord->detail ?? '-',
                'commitment_date' => $commit?->format('d/m/Y') ?? '-',
                'status' => $ord->status?->value ?? '-',
                'delay_days' => $delayDays,
                'sla_state' => $slaState,
                'sla_color' => $slaColor,
            ];
        }

        if ($sppSummary['total'] > 0) {
            $onTimeCount = $sppSummary['completed_ontime'] + $sppSummary['open_ontrack'];
            $sppSummary['sla_pct'] = round(($onTimeCount / $sppSummary['total']) * 100, 1);
        }
        if (count($delayDaysArr) > 0) {
            $sppSummary['avg_delay_days'] = round(array_sum($delayDaysArr) / count($delayDaysArr), 1);
        }

        // Tren keterlambatan SPP GA 6 bulan terakhir
        $sppMonthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $dt = $today->copy()->subMonths($i);
            $mOrders = $gaOrders->filter(fn ($o) => $o->tanggal_request && $o->tanggal_request->year === $dt->year && $o->tanggal_request->month === $dt->month);
            $mLate = $mOrders->filter(function ($o) use ($today) {
                $c = $o->effective_commitment_date?->copy()->startOfDay();
                $ref = ($o->status === RepairStatus::Completed && $o->completed_at) ? $o->completed_at->copy()->startOfDay() : $today;

                return $c && $ref->gt($c);
            })->count();
            $sppMonthly[] = [
                'label' => $dt->translatedFormat('M y'),
                'total' => $mOrders->count(),
                'ontime' => max(0, $mOrders->count() - $mLate),
                'late' => $mLate,
            ];
        }

        // 5. Analisa & Rekomendasi Otomatis (GA + Keterlambatan SPP GA)
        $insights = $this->buildInsights(
            count($vehicles),
            $pajakSummary,
            $kirSummary,
            $overduePajakList,
            $overdueKirList,
            $mtcSummary,
            $sppSummary,
            $opsSummary,
            $year
        );

        return [
            'connected' => $connected,
            'today' => $today->format('d/m/Y'),
            'year' => $year,
            'vehicles' => $vehicles,
            'pajak_summary' => $pajakSummary,
            'kir_summary' => $kirSummary,
            'mtc_summary' => $mtcSummary,
            'mtc_rows' => $mtcRows,
            'ops_summary' => $opsSummary,
            'spp_summary' => $sppSummary,
            'spp_rows' => $sppRows,
            'spp_monthly' => $sppMonthly,
            'insights' => $insights,
        ];
    }

    private function classifyDueDate(?string $rawDate, Carbon $today): array
    {
        if (! $rawDate) {
            return ['date' => '-', 'days' => null, 'status' => 'unknown', 'label' => 'Belum Diisi'];
        }
        try {
            $dt = Carbon::parse($rawDate)->startOfDay();
            $diff = (int) $today->diffInDays($dt, false); // negatif = sudah lewat
            if ($diff < 0) {
                return ['date' => $dt->format('d/m/Y'), 'days' => $diff, 'status' => 'overdue', 'label' => 'Lewat '.abs($diff).' hr'];
            }
            if ($diff <= 30) {
                return ['date' => $dt->format('d/m/Y'), 'days' => $diff, 'status' => 'soon', 'label' => "H-{$diff}"];
            }

            return ['date' => $dt->format('d/m/Y'), 'days' => $diff, 'status' => 'ok', 'label' => 'Aktif'];
        } catch (\Throwable) {
            return ['date' => '-', 'days' => null, 'status' => 'unknown', 'label' => 'Format Salah'];
        }
    }

    private function buildInsights(
        int $vehicleCount,
        array $pajakSummary,
        array $kirSummary,
        array $overduePajakList,
        array $overdueKirList,
        array $mtcSummary,
        array $sppSummary,
        array $opsSummary,
        int $year
    ): array {
        $items = [];

        // Analisa 1: Kepatuhan Pajak STNK & Uji KIR Armada
        if ($pajakSummary['overdue'] > 0 || $kirSummary['overdue'] > 0) {
            $sampleUnits = collect($overduePajakList)->merge($overdueKirList)
                ->where('status', 'overdue')
                ->pluck('no')
                ->unique()
                ->take(5)
                ->implode(', ');
            $items[] = [
                'level' => 'danger',
                'title' => 'Risiko Legalitas Armada (STNK & KIR)',
                'text' => "Dari {$vehicleCount} unit armada, terdapat {$pajakSummary['overdue']} unit Pajak STNK lewat jatuh tempo dan {$kirSummary['overdue']} unit Uji KIR lewat jatuh tempo ({$sampleUnits}). Segera proses perpanjangan STNK/KIR agar operasional pengiriman & kepatuhan HSE tetap aman.",
            ];
        } elseif ($pajakSummary['soon'] > 0 || $kirSummary['soon'] > 0) {
            $items[] = [
                'level' => 'warning',
                'title' => 'Pengingat Jatuh Tempo H-30',
                'text' => "Terdapat {$pajakSummary['soon']} unit Pajak STNK dan {$kirSummary['soon']} unit Uji KIR yang jatuh tempo dalam 30 hari ke depan. Siapkan berkas perpanjangan lebih awal.",
            ];
        } else {
            $items[] = [
                'level' => 'success',
                'title' => 'Legalitas Armada Terjaga',
                'text' => "Seluruh {$vehicleCount} unit armada memiliki status Pajak STNK dan Uji KIR dalam kondisi aktif.",
            ];
        }

        // Analisa 2: Biaya Maintenance Kendaraan
        if ($mtcSummary['total'] > 0) {
            $planFmt = 'Rp '.number_format($mtcSummary['plan_cost'], 0, ',', '.');
            $actFmt = 'Rp '.number_format($mtcSummary['actual_cost'], 0, ',', '.');
            if ($mtcSummary['variance'] > 0) {
                $varFmt = 'Rp '.number_format($mtcSummary['variance'], 0, ',', '.');
                $items[] = [
                    'level' => 'warning',
                    'title' => 'Realisasi Biaya Servis Melebihi Rencana',
                    'text' => "Dari {$mtcSummary['total']} jadwal servis ({$mtcSummary['done']} selesai, {$mtcSummary['open']} proses), realisasi biaya mencapai {$actFmt} vs rencana {$planFmt} (selisih +{$varFmt}). Evaluasi pekerjaan perbaikan tidak terduga dan perketat jadwal servis preventif berbasis KM.",
                ];
            } else {
                $items[] = [
                    'level' => 'success',
                    'title' => 'Kontrol Biaya Servis Kendaraan Terkendali',
                    'text' => "Dari {$mtcSummary['total']} jadwal servis ({$mtcSummary['done']} selesai), realisasi biaya ({$actFmt}) masih berada dalam batas rencana budget ({$planFmt}).",
                ];
            }
        }

        // Analisa 3: Keterlambatan SPP Ditujukan ke GA
        if ($sppSummary['total'] === 0) {
            $items[] = [
                'level' => 'info',
                'title' => 'Keterlambatan SPP GA (0 Tiket Aktif)',
                'text' => 'Belum ada Surat Permintaan Perbaikan (SPP) yang ditujukan ke bagian GA. Gunakan tombol "+ Buat SPP ke GA" untuk mencatat permintaan perbaikan fasilitas/armada agar SLA keterlambatan termonitor otomatis.',
            ];
        } elseif ($sppSummary['open_overdue'] > 0 || $sppSummary['completed_late'] > 0) {
            $totalLate = $sppSummary['open_overdue'] + $sppSummary['completed_late'];
            $items[] = [
                'level' => 'danger',
                'title' => "Keterlambatan SPP GA (SLA {$sppSummary['sla_pct']}%)",
                'text' => "Dari {$sppSummary['total']} SPP ke GA, terdapat {$sppSummary['open_overdue']} SPP masih OVERDUE dan {$sppSummary['completed_late']} selesai terlambat (total {$totalLate} terlambat, rata-rata telat {$sppSummary['avg_delay_days']} hari). Prioritaskan penutupan SPP overdue dan lakukan reschedule terverifikasi bila ada kendala vendor/sparepart.",
            ];
        } else {
            $items[] = [
                'level' => 'success',
                'title' => "SLA SPP GA Sangat Baik ({$sppSummary['sla_pct']}%)",
                'text' => "Seluruh {$sppSummary['total']} SPP yang ditujukan ke GA berjalan tepat waktu tanpa keterlambatan.",
            ];
        }

        // Analisa 4: Operasional Rute & Anggaran GA
        $budgetFmt = 'Rp '.number_format($opsSummary['budget_ga_total'], 0, ',', '.');
        $items[] = [
            'level' => 'info',
            'title' => "Operasional & Anggaran GA {$year}",
            'text' => "Tercatat {$opsSummary['budget_ga_count']} pengajuan budget GA senilai {$budgetFmt}, {$opsSummary['rute_count']} rute kendaraan ({$opsSummary['multi_drop_count']} log multi-drop), serta {$opsSummary['ga_headcount']} personel aktif GA & Security.",
        ];

        return $items;
    }
}
