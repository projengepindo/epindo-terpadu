<?php

namespace App\Services;

use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\LoadingItem;
use App\Models\LoadingShift;
use App\Models\MasterLineMetric;
use App\Models\MasterSyncLog;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class EpindoMasterSyncService
{
    private const INSPEKSI_TABLES = [
        'PZ6' => 'inspeksi_pz6',
        'PZIR' => 'inspeksi_pzir',
        'PN1' => 'inspeksi_nikel',
        'PBR' => 'inspeksi_barrel',
        'PHC' => 'inspeksi_phc',
        'PEN' => 'inspeksi_pen',
    ];

    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly DummyDataCleanerService $dummyCleaner,
    ) {}

    public function isConfigured(): bool
    {
        return (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));
    }

    /**
     * Synchronize real monthly Targets, Productivity, NG Internal, Budgeting,
     * Maintenance Downtime & Employee Headcount from master MySQL `project_epindo`.
     *
     * @return array{ok: bool, status: string, message: string, details: array}
     */
    public function syncFromMaster(int $year = 2026): array
    {
        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $minYear = (int) date('Y', strtotime($minDate));
        if ($year < $minYear) {
            return ['ok' => false, 'status' => 'skipped', 'message' => "Sinkronisasi dibatasi mulai tanggal {$minDate}.", 'details' => []];
        }

        $plan = OpacPlan::with('items')->where('year', $year)->first();
        if (! $plan) {
            return ['ok' => false, 'status' => 'failed', 'message' => "OPAC Plan tahun {$year} belum tersedia.", 'details' => []];
        }

        if (! $this->isConfigured()) {
            $this->recalculateLocalSubsystems($plan);
            $msg = 'Kredensial server induk (EPINDO_MASTER_USERNAME / PASSWORD) belum diisi di .env. Data KPI lokal (Cost Down, 5S, Safety, SS) tetap disinkronkan.';
            $this->logSync($year, 'partial', $msg, ['master_connected' => false]);

            return ['ok' => false, 'status' => 'partial', 'message' => $msg, 'details' => ['master_connected' => false]];
        }

        $details = [];

        try {
            $master = DB::connection('epindo_master');
            $master->getPdo();

            // 1. Active Employee Headcount (karyawan_all — hanya keterangan = 'AKTIF')
            $headcount = (int) ($master->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->count());

            if ($headcount > 0) {
                $plan->update(['active_headcount' => $headcount]);
                $details['active_headcount'] = $headcount;
            }

            // 2. Productivity Targets (kapasitas_target_productivity)
            $prodTargets = $master->table('kapasitas_target_productivity')
                ->where('tahun', $year)
                ->get()
                ->groupBy(fn ($r) => $this->normalizeLine($r->line));

            // 3. Productivity Actuals, Forecast, Operating Hours & Manpower (laporan_spv + isi_laporan_spv)
            $spvStats = $master->table('laporan_spv as l')
                ->join('isi_laporan_spv as i', 'i.id_laporan', '=', 'l.id')
                ->selectRaw("CASE WHEN UPPER(l.line) = 'PHC1' THEN 'PHC' ELSE UPPER(l.line) END AS line_code")
                ->selectRaw('MONTH(l.tgl_mulai) AS bulan')
                ->selectRaw('ROUND(AVG(CASE WHEN i.dmh_realisasi > 0 THEN i.dmh_realisasi END), 1) AS avg_dmh')
                ->selectRaw('ROUND(AVG(CASE WHEN i.dmh_forecast > 0 THEN i.dmh_forecast END), 1) AS avg_dmh_forecast')
                ->selectRaw('ROUND(SUM(COALESCE(i.forecast_total, 0)), 1) AS forecast_total')
                ->selectRaw('ROUND(SUM(COALESCE(i.running_target, 0)), 1) AS running_target')
                ->selectRaw('ROUND(SUM(COALESCE(i.realisasi_target, 0)), 1) AS realisasi_target')
                ->selectRaw('ROUND(SUM(COALESCE(i.jam_kerja, 0)), 2) AS jam_kerja')
                ->selectRaw('ROUND(SUM(COALESCE(i.jam_lembur, 0)), 2) AS jam_lembur')
                ->selectRaw('ROUND(AVG(NULLIF(i.mp, 0)), 1) AS avg_mp')
                ->selectRaw('ROUND(SUM(COALESCE(i.abnormality_waktu, 0)) / 60, 2) AS abnormal_hours')
                ->whereYear('l.tgl_mulai', $year)
                ->whereIn(DB::raw('UPPER(l.line)'), ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC1', 'PHC', 'PEN'])
                ->groupBy('line_code', 'bulan')
                ->get();

            // 3b. Customer Material Incoming Achievement & Delay Days (laporan_cso + incoming_laporan_cso)
            $incomingByKey = $master->table('laporan_cso as c')
                ->join('incoming_laporan_cso as ic', 'ic.id_laporan_cso', '=', 'c.id')
                ->selectRaw("CASE WHEN UPPER(ic.line) = 'PHC1' THEN 'PHC' ELSE UPPER(ic.line) END AS line_code")
                ->selectRaw('MONTH(c.tgl_laporan) AS bulan')
                ->selectRaw('ROUND(AVG(COALESCE(ic.persentase_pencapaian, 0)), 1) AS incoming_pct')
                ->selectRaw('ROUND(MAX(COALESCE(ic.target_akumulasi_harian, 0)), 1) AS plan_dm')
                ->selectRaw('ROUND(MAX(COALESCE(ic.aktual_pencapaian_akumulasi_harian, 0)), 1) AS actual_dm')
                ->selectRaw('COUNT(*) AS days_cnt')
                ->selectRaw('SUM(CASE WHEN COALESCE(ic.persentase_pencapaian, 0) < 85 THEN 1 ELSE 0 END) AS slow_days')
                ->whereYear('c.tgl_laporan', $year)
                ->groupBy('line_code', 'bulan')
                ->get()
                ->keyBy(fn ($r) => $r->line_code.'-'.(int) $r->bulan);

            // 3b-QCPC. QCPC Parameter Compliance (item_hasil_analisa, monitor_temperatures, checksheet_ph, checksheet_ampere)
            $labQcpcByKey = $master->table('item_hasil_analisa as i')
                ->join('hasil_analisa as h', 'h.id', '=', 'i.id_hasil_analisa')
                ->selectRaw("CASE WHEN UPPER(COALESCE(h.line, i.line)) = 'PHC1' THEN 'PHC' ELSE UPPER(COALESCE(h.line, i.line)) END AS line_code")
                ->selectRaw('MONTH(h.tgl) AS bulan')
                ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(i.chemical,'')) NOT LIKE '%ph%' THEN 1 ELSE 0 END) AS chem_tot")
                ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(i.chemical,'')) NOT LIKE '%ph%' AND i.hasil_analisa BETWEEN i.std_min AND i.std_max THEN 1 ELSE 0 END) AS chem_ok")
                ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(i.chemical,'')) LIKE '%ph%' THEN 1 ELSE 0 END) AS ph_tot")
                ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(i.chemical,'')) LIKE '%ph%' AND i.hasil_analisa BETWEEN i.std_min AND i.std_max THEN 1 ELSE 0 END) AS ph_ok")
                ->whereYear('h.tgl', $year)
                ->whereNotNull('i.hasil_analisa')
                ->whereNotNull('i.std_min')
                ->whereNotNull('i.std_max')
                ->where('i.std_max', '>', 0)
                ->groupBy('line_code', 'bulan')
                ->get()
                ->keyBy(fn ($r) => $r->line_code.'-'.(int) $r->bulan);

            try {
                $tempQcpcByKey = $master->table('monitor_temperatures')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('MONTH(shift) AS bulan')
                    ->selectRaw('COUNT(*) AS tot')
                    ->selectRaw('SUM(CASE WHEN std_min IS NOT NULL AND std_max IS NOT NULL AND std_max > 0 AND temperature BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)
                    ->whereNull('deleted_at')
                    ->whereNotNull('std_min')
                    ->where('std_max', '>', 0)
                    ->groupBy('line_code', 'bulan')
                    ->get()
                    ->keyBy(fn ($r) => $r->line_code.'-'.(int) $r->bulan);
            } catch (Throwable) {
                $tempQcpcByKey = collect();
            }

            try {
                $csPhQcpcByKey = $master->table('checksheet_ph')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('MONTH(shift) AS bulan')
                    ->selectRaw('COUNT(*) AS tot')
                    ->selectRaw('SUM(CASE WHEN std_min IS NOT NULL AND std_max IS NOT NULL AND std_max > 0 AND pH BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)
                    ->whereNull('deleted_at')
                    ->whereNotNull('std_min')
                    ->where('std_max', '>', 0)
                    ->groupBy('line_code', 'bulan')
                    ->get()
                    ->keyBy(fn ($r) => $r->line_code.'-'.(int) $r->bulan);
            } catch (Throwable) {
                $csPhQcpcByKey = collect();
            }

            try {
                $ampQcpcByKey = $master->table('checksheet_ampere')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('MONTH(shift) AS bulan')
                    ->selectRaw('COUNT(*) AS tot')
                    ->selectRaw('SUM(CASE WHEN std_min IS NOT NULL AND std_max IS NOT NULL AND std_max > 0 AND ampere BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)
                    ->whereNull('deleted_at')
                    ->whereNotNull('std_min')
                    ->where('std_max', '>', 0)
                    ->groupBy('line_code', 'bulan')
                    ->get()
                    ->keyBy(fn ($r) => $r->line_code.'-'.(int) $r->bulan);
            } catch (Throwable) {
                $ampQcpcByKey = collect();
            }

            // 3c. Line Capacity, Manpower Standard & Jig Availability (kapasitas_mesin, efesiensi_per_line, kapasitas_man_power, tipe_jig, rincian_tipe_jig, repair_jig)
            $capByLine = $master->table('kapasitas_mesin')
                ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                ->selectRaw('ROUND(AVG(NULLIF(take_time, 0)), 2) AS take_time')
                ->selectRaw('ROUND(AVG(NULLIF(dm_hanger, 0)), 1) AS dm_hanger')
                ->selectRaw('ROUND(AVG(NULLIF(jam_kerja, 0)), 1) AS std_jk_hari')
                ->groupBy('line_code')
                ->get()
                ->keyBy('line_code');

            $effByLine = $master->table('efesiensi_per_line')
                ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code, MAX(efesiensi) AS eff")
                ->groupBy('line_code')
                ->pluck('eff', 'line_code');

            $mpStdByLine = $master->table('kapasitas_man_power')
                ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                ->selectRaw('ROUND(AVG(COALESCE(ka_line,0)+COALESCE(engineering,0)+COALESCE(leader,0)+COALESCE(inspeksi_buffing,0)+COALESCE(racking,0)+COALESCE(hoist,0)+COALESCE(loading,0)+COALESCE(inspeksi_packing,0)+COALESCE(packing,0)), 1) AS std_mp')
                ->groupBy('line_code')
                ->pluck('std_mp', 'line_code');

            $jigByLine = $master->table('tipe_jig as tj')
                ->leftJoin('rincian_tipe_jig as rtj', fn ($j) => $j->on('rtj.id_tipe_jig', '=', 'tj.id')->whereNull('rtj.deleted_at'))
                ->leftJoin('item_tipe_jig as itj', 'itj.id_tipe_jig', '=', 'tj.id')
                ->selectRaw("CASE WHEN UPPER(tj.line) = 'PHC1' THEN 'PHC' ELSE UPPER(tj.line) END AS line_code")
                ->selectRaw('COUNT(DISTINCT rtj.id) AS total_units')
                ->selectRaw("COUNT(DISTINCT CASE WHEN LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%repair%' AND LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%rusak%' AND LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%riject%' THEN rtj.id END) AS ready_units")
                ->selectRaw('COUNT(DISTINCT itj.part_id) AS mapped_parts')
                ->groupBy('line_code')
                ->get()
                ->keyBy('line_code');

            $jigRepairByLine = $master->table('repair_jig as rj')
                ->join('tipe_jig as tj', 'tj.id', '=', 'rj.id_tipe_jig')
                ->selectRaw("CASE WHEN UPPER(tj.line) = 'PHC1' THEN 'PHC' ELSE UPPER(tj.line) END AS line_code, COUNT(*) AS cnt")
                ->whereYear(DB::raw('COALESCE(rj.tgl_riject, rj.created_at)'), $year)
                ->groupBy('line_code')
                ->pluck('cnt', 'line_code');

            $prodActualByLine = [];
            foreach ($spvStats as $row) {
                $ln = $row->line_code;
                $m = (int) $row->bulan;
                if ($row->avg_dmh !== null) {
                    $prodActualByLine[$ln][(string) $m] = (float) round($row->avg_dmh);
                }
                $inc = $incomingByKey->get($ln.'-'.$m);
                $cap = $capByLine->get($ln);
                $jig = $jigByLine->get($ln);
                $labQ = $labQcpcByKey->get($ln.'-'.$m);
                $tmpQ = $tempQcpcByKey->get($ln.'-'.$m);
                $csPh = $csPhQcpcByKey->get($ln.'-'.$m);
                $ampQ = $ampQcpcByKey->get($ln.'-'.$m);

                $chemTot = (int) ($labQ->chem_tot ?? 0);
                $chemOk = (int) ($labQ->chem_ok ?? 0);
                $chemPct = $chemTot > 0 ? round(($chemOk / $chemTot) * 100, 1) : 95.0;

                $phTot = (int) ($labQ->ph_tot ?? 0) + (int) ($csPh->tot ?? 0);
                $phOk = (int) ($labQ->ph_ok ?? 0) + (int) ($csPh->ok_cnt ?? 0);
                $phPct = $phTot > 0 ? round(($phOk / $phTot) * 100, 1) : 95.0;

                $tempTot = (int) ($tmpQ->tot ?? 0);
                $tempOk = (int) ($tmpQ->ok_cnt ?? 0);
                $tempPct = $tempTot > 0 ? round(($tempOk / $tempTot) * 100, 1) : 95.0;

                $ampTot = (int) ($ampQ->tot ?? 0);
                $ampOk = (int) ($ampQ->ok_cnt ?? 0);
                $ampPct = $ampTot > 0 ? round(($ampOk / $ampTot) * 100, 1) : 96.0;

                $allTot = $chemTot + $phTot + $tempTot + $ampTot;
                $allOk = $chemOk + $phOk + $tempOk + $ampOk;
                $overallQcpcPct = $allTot > 0 ? round(($allOk / $allTot) * 100, 1) : round(($chemPct + $phPct + $tempPct + $ampPct) / 4, 1);

                MasterLineMetric::updateOrCreate(
                    ['year' => $year, 'month' => $m, 'line' => $ln],
                    [
                        'jam_kerja_hours' => max(1, (float) $row->jam_kerja),
                        'abnormality_hours' => max(0, (float) $row->abnormal_hours),
                        'forecast_dm_total' => (float) ($row->forecast_total ?? 0),
                        'running_target_dm' => (float) ($row->running_target ?? 0),
                        'forecast_dmh' => (float) ($row->avg_dmh_forecast ?? 0),
                        'std_jam_kerja_hari' => (float) ($cap->std_jk_hari ?? 8.0),
                        'incoming_achievement_pct' => (float) ($inc->incoming_pct ?? 100.0),
                        'incoming_plan_dm' => (float) ($inc->plan_dm ?? 0),
                        'incoming_actual_dm' => (float) ($inc->actual_dm ?? 0),
                        'incoming_days_count' => (int) ($inc->days_cnt ?? 22),
                        'incoming_slow_days' => (int) ($inc->slow_days ?? 0),
                        'realisasi_dm_total' => (float) ($row->realisasi_target ?? 0),
                        'realisasi_dmh' => (float) ($row->avg_dmh ?? 0),
                        'take_time_min' => (float) ($cap->take_time ?? 5.0),
                        'dm_per_hanger' => (float) ($cap->dm_hanger ?? 100.0),
                        'capacity_efficiency_pct' => (float) ($effByLine[$ln] ?? 95.0),
                        'jig_total_units' => (int) ($jig->total_units ?? 0),
                        'jig_ready_units' => (int) ($jig->ready_units ?? 0),
                        'jig_repair_cases' => (int) ($jigRepairByLine[$ln] ?? 0),
                        'parts_mapped_jig' => (int) ($jig->mapped_parts ?? 0),
                        'mp_actual_avg' => (float) ($row->avg_mp ?? 0),
                        'mp_standard' => (float) ($mpStdByLine[$ln] ?? 10.0),
                        'jam_lembur_hours' => (float) ($row->jam_lembur ?? 0),
                        'qcpc_chem_checks' => $chemTot,
                        'qcpc_chem_ok' => $chemOk,
                        'qcpc_chem_pct' => $chemPct,
                        'qcpc_ph_checks' => $phTot,
                        'qcpc_ph_ok' => $phOk,
                        'qcpc_ph_pct' => $phPct,
                        'qcpc_temp_checks' => $tempTot,
                        'qcpc_temp_ok' => $tempOk,
                        'qcpc_temp_pct' => $tempPct,
                        'qcpc_amp_checks' => $ampTot,
                        'qcpc_amp_ok' => $ampOk,
                        'qcpc_amp_pct' => $ampPct,
                        'qcpc_overall_pct' => $overallQcpcPct,
                    ]
                );
            }

            // 4. Maintenance Cases & Downtime (mtc_mesin + listmesin_mtc)
            $mtcRows = $master->table('mtc_mesin as m')
                ->leftJoin('listmesin_mtc as lm', 'lm.id', '=', 'm.id_mesin')
                ->selectRaw("CASE WHEN UPPER(lm.line) = 'PHC1' THEN 'PHC' ELSE UPPER(lm.line) END AS line_code")
                ->selectRaw('MONTH(m.tgl) AS bulan')
                ->selectRaw("SUM(CASE WHEN m.tipe = 'Repair' THEN 1 ELSE 0 END) AS repair_cases")
                ->selectRaw("SUM(CASE WHEN m.tipe = 'Stop Line' THEN 1 ELSE 0 END) AS stopline_cases")
                ->selectRaw("ROUND(SUM(CASE WHEN UPPER(TRIM(COALESCE(m.tipe, ''))) IN ('STOP LINE', 'STOP') AND m.tgl_mulai IS NOT NULL AND m.jam_mulai IS NOT NULL AND m.tgl_selesai IS NOT NULL AND m.jam_selesai IS NOT NULL THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, CONCAT(m.tgl_mulai,' ',m.jam_mulai), CONCAT(m.tgl_selesai,' ',m.jam_selesai))) ELSE 0 END) / 60, 2) AS mtc_hours")
                ->whereYear('m.tgl', $year)
                ->whereNotNull('lm.line')
                ->groupBy('line_code', 'bulan')
                ->get();

            foreach ($mtcRows as $mr) {
                if (! in_array($mr->line_code, OeeCalculatorService::STANDARD_LINES, true)) {
                    continue;
                }
                MasterLineMetric::updateOrCreate(
                    ['year' => $year, 'month' => (int) $mr->bulan, 'line' => $mr->line_code],
                    [
                        'mtc_repair_cases' => (int) $mr->repair_cases,
                        'mtc_stopline_cases' => (int) $mr->stopline_cases,
                        'mtc_downtime_hours' => (float) $mr->mtc_hours,
                    ]
                );
            }
            $details['mtc_synced_rows'] = $mtcRows->count();

            // 5. NG Internal Targets (kapasitas_target_ng) & Actuals (inspeksi_*)
            $ngTargets = $master->table('kapasitas_target_ng')
                ->where('tahun', $year)
                ->get()
                ->groupBy(fn ($r) => $this->normalizeLine($r->line));

            $ngActualByLine = [];
            $totalDmNgByMonth = array_fill(1, 12, 0.0);
            foreach ($this->inspeksiTables() as $lineCode => $tableName) {
                $rows = $master->table($tableName)
                    ->selectRaw('MONTH(created_at) AS bulan')
                    ->selectRaw('ROUND(SUM(COALESCE(dm_ng, 0)) / NULLIF(SUM(COALESCE(dm_ok, 0) + COALESCE(dm_ng, 0)), 0) * 100, 2) AS ng_pct')
                    ->selectRaw('ROUND(SUM(COALESCE(dm_ng, 0)) / 1000, 3) AS dm_ng_k')
                    ->whereYear('created_at', $year)
                    ->groupBy('bulan')
                    ->get();

                foreach ($rows as $r) {
                    $m = (int) $r->bulan;
                    if ($m >= 1 && $m <= 12) {
                        $ngActualByLine[$lineCode][(string) $m] = (float) ($r->ng_pct ?? 0);
                        $totalDmNgByMonth[$m] += (float) ($r->dm_ng_k ?? 0);
                    }
                }
            }

            // 6. Budgeting Actuals (budget_purch + item_budget_purch)
            $budgetRows = $master->table('budget_purch as b')
                ->join('item_budget_purch as ib', 'ib.id_budget_purch', '=', 'b.id')
                ->selectRaw('b.bulan')
                ->selectRaw("ROUND(SUM(CASE WHEN b.departemen IN ('PBR','PEN','PHC1','PN1','PZ6','PZIR') THEN COALESCE(ib.total_harga_acc, ib.total_harga, 0) ELSE 0 END) / 1000000, 2) AS prod_juta")
                ->selectRaw("ROUND(SUM(CASE WHEN b.departemen IN ('MTC & UTILITY','REPAIR AND CORRECTIV','PREVENTIVE DAN PREDI') THEN COALESCE(ib.total_harga_acc, ib.total_harga, 0) ELSE 0 END) / 1000000, 2) AS mtc_juta")
                ->where('b.tahun', $year)
                ->whereNull('b.deleted_at')
                ->whereNull('ib.deleted_at')
                ->groupBy('b.bulan')
                ->get()
                ->keyBy('bulan');

            // Apply synced metrics into OPAC items
            DB::transaction(function () use ($plan, $prodTargets, $prodActualByLine, $ngTargets, $ngActualByLine, $totalDmNgByMonth, $budgetRows) {
                $prodHeaderActuals = [];

                foreach ($plan->items as $item) {
                    /** @var OpacItem $item */
                    $targets = $item->monthly_targets ?? [];
                    $actuals = $item->monthly_actuals ?? [];

                    if ($item->section_code === 'productivity' && $item->production_line) {
                        $ln = strtoupper($item->production_line);
                        foreach ($prodTargets->get($ln, collect()) as $tr) {
                            $targets[(string) $tr->bulan] = (float) $tr->target_productivity;
                        }
                        foreach ($prodActualByLine[$ln] ?? [] as $mKey => $val) {
                            $actuals[$mKey] = $val;
                            $prodHeaderActuals[(int) $mKey][] = $val;
                        }
                        $item->update(['monthly_targets' => $targets, 'monthly_actuals' => $actuals]);
                    } elseif ($item->section_code === 'ng_internal' && $item->production_line) {
                        $ln = strtoupper($item->production_line);
                        foreach ($ngTargets->get($ln, collect()) as $tr) {
                            $targets[(string) $tr->bulan] = (float) $tr->target_ng;
                        }
                        foreach ($ngActualByLine[$ln] ?? [] as $mKey => $val) {
                            $actuals[$mKey] = $val;
                        }
                        $item->update(['monthly_targets' => $targets, 'monthly_actuals' => $actuals]);
                    } elseif ($item->section_code === 'ng_internal' && $item->is_header_row) {
                        for ($m = 1; $m <= 12; $m++) {
                            if ($totalDmNgByMonth[$m] > 0) {
                                $actuals[(string) $m] = round($totalDmNgByMonth[$m], 3);
                            }
                        }
                        $item->update(['monthly_actuals' => $actuals]);
                    } elseif ($item->section_code === 'budgeting') {
                        for ($m = 1; $m <= 12; $m++) {
                            $br = $budgetRows->get($m);
                            if (! $br) {
                                continue;
                            }
                            if ($item->is_header_row) {
                                $actuals[(string) $m] = round((float) $br->prod_juta + (float) $br->mtc_juta, 2);
                            } elseif (strtoupper($item->theme) === 'REGULAR') {
                                $actuals[(string) $m] = round((float) $br->prod_juta, 2);
                            } elseif (strtoupper($item->theme) === 'IRREGULAR') {
                                $actuals[(string) $m] = round((float) $br->mtc_juta, 2);
                            }
                        }
                        $item->update(['monthly_actuals' => $actuals]);
                    }
                }

                // Update Productivity Header Average across the 6 lines
                $prodHeader = $plan->items->first(fn ($i) => $i->section_code === 'productivity' && $i->is_header_row);
                if ($prodHeader) {
                    $hActuals = $prodHeader->monthly_actuals ?? [];
                    foreach ($prodHeaderActuals as $m => $vals) {
                        if (! empty($vals)) {
                            $hActuals[(string) $m] = round(array_sum($vals) / count($vals), 2);
                        }
                    }
                    $prodHeader->update(['monthly_actuals' => $hActuals]);
                }

                $plan->update(['last_synced_at' => now()]);
            });

            // Also recalculate the 4 local subsystems (Cost Down, 5S, Safety, SS)
            $this->recalculateLocalSubsystems($plan->fresh('items'));

            // Selaraskan KPI PRD-03 (Internal Reject Rate dalam dm²) & PRD-04 (Customer Claim)
            $this->syncProductionQualityKpis($plan->fresh('items'), $year);

            // Sync Data Shift Loading & Inspeksi semua 6 line dari server induk
            $details['line_shifts_synced'] = $this->syncLineShiftsFromMaster($year);

            // Hapus seluruh data dummy ERP/KPI setelah sinkronisasi live berhasil
            if (config('epindo.auto_purge_dummy_on_sync', true)) {
                $details['dummy_purged'] = $this->dummyCleaner->purge("Live sync {$year}");
            }

            $msg = "Sinkronisasi live dari server induk project_epindo (Tahun {$year}) berhasil! Productivity, NG Internal, Budgeting, Maintenance Downtime & Headcount ({$headcount} org) diperbarui.";
            $this->logSync($year, 'success', $msg, $details);
            $this->audit->record($msg);

            return ['ok' => true, 'status' => 'success', 'message' => $msg, 'details' => $details];
        } catch (Throwable $e) {
            $this->recalculateLocalSubsystems($plan);
            $msg = 'Gagal menghubungi server induk project_epindo ('.$e->getMessage().'). Data KPI lokal tetap disinkronkan.';
            $this->logSync($year, 'failed', $msg, ['error' => $e->getMessage()]);

            return ['ok' => false, 'status' => 'failed', 'message' => $msg, 'details' => ['error' => $e->getMessage()]];
        }
    }

    /**
     * Sinkronkan data shift loading & item dari server induk `project_epindo`
     * ke tabel lokal `loading_shifts` dan `loading_items` untuk semua 6 line.
     *
     * @return array<string, int>
     */
    public function syncLineShiftsFromMaster(int $year = 2026, ?int $month = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $master = DB::connection('epindo_master');
        $partsMap = $master->table('part_all')->pluck('partname', 'part_id');
        $cusMap = $master->table('mstcustomer')->pluck('cus_code', 'cus_id');

        $synced = [];
        foreach (config('epindo.lines', []) as $lineCode => $cfg) {
            $shiftTbl = $cfg['tables']['shift'] ?? null;
            $loadTbl = $cfg['tables']['loading'] ?? null;
            $inspTbl = $cfg['tables']['inspeksi'] ?? null;
            if (! $shiftTbl || ! $loadTbl) {
                continue;
            }

            try {
                $loadCols = $master->getSchemaBuilder()->getColumnListing($loadTbl);
                $hasHanger = in_array('id_hanger', $loadCols, true);

                $shifts = $master->table($shiftTbl)
                    ->whereYear('tgl_shift', $year)
                    ->when($month, fn ($q) => $q->whereMonth('tgl_shift', $month))
                    ->orderByDesc('tgl_shift')
                    ->get();

                $loadAggMap = $master->table($loadTbl)
                    ->whereYear('tgl_input_loading', $year)
                    ->whereNull('deleted_at')
                    ->selectRaw('id_shift, COUNT(*) as row_cnt, SUM(COALESCE(total_luas_permukaan, 0)) as dm, SUM(COALESCE(mikron_loading, 0)) as mikron')
                    ->groupBy('id_shift')
                    ->get()
                    ->keyBy('id_shift');

                // Hitung jumlah hanger/barrel yang naik setiap takt time (transisi hanger 1 ke hanger berikutnya)
                $hangerCountMap = [];
                if ($hasHanger && $shifts->isNotEmpty()) {
                    $shiftIds = $shifts->pluck('id_shift')->filter()->unique()->values()->all();
                    if (! empty($shiftIds)) {
                        $hRows = $master->table($loadTbl)
                            ->whereIn('id_shift', $shiftIds)
                            ->whereNull('deleted_at')
                            ->orderBy('id_shift')
                            ->orderBy('id')
                            ->get(['id_shift', 'id_hanger']);
                        $prevByShift = [];
                        foreach ($hRows as $hr) {
                            $sid = (string) $hr->id_shift;
                            $hVal = (int) ($hr->id_hanger ?? 0);
                            if (! isset($hangerCountMap[$sid])) {
                                $hangerCountMap[$sid] = 0;
                                $prevByShift[$sid] = null;
                            }
                            if ($hVal > 0) {
                                if ($prevByShift[$sid] !== $hVal) {
                                    $hangerCountMap[$sid]++;
                                    $prevByShift[$sid] = $hVal;
                                }
                            } else {
                                $hangerCountMap[$sid]++;
                                $prevByShift[$sid] = null;
                            }
                        }
                    }
                }

                $inspAggMap = collect();
                if ($inspTbl) {
                    try {
                        $inspCols = $master->getSchemaBuilder()->getColumnListing($inspTbl);
                        if (in_array('id_shift', $inspCols, true)) {
                            // Gabungkan hasil inspeksi langsung (id_input_loading) & inspeksi setelah baking (id_baking) via id_shift
                            $shiftIds = $shifts->pluck('id_shift')->filter()->unique()->values()->all();
                            if (! empty($shiftIds)) {
                                $inspAggMap = $master->table("{$inspTbl} as ins")
                                    ->leftJoin("{$loadTbl} as ld", 'ld.id', '=', 'ins.id_input_loading')
                                    ->where(function ($q) use ($shiftIds) {
                                        $q->whereIn('ins.id_shift', $shiftIds)
                                            ->orWhereIn('ld.id_shift', $shiftIds);
                                    })
                                    ->selectRaw("COALESCE(NULLIF(ld.id_shift, ''), ins.id_shift) as eff_shift, SUM(COALESCE(ins.dm_ok, 0)) as ok_dm, SUM(COALESCE(ins.dm_ng, 0)) as ng_dm")
                                    ->groupBy('eff_shift')
                                    ->get()
                                    ->keyBy('eff_shift');
                            }
                        } else {
                            $inspAggMap = $master->table("{$inspTbl} as ins")
                                ->join("{$loadTbl} as ld", 'ld.id', '=', 'ins.id_input_loading')
                                ->whereYear('ld.tgl_input_loading', $year)
                                ->whereNull('ld.deleted_at')
                                ->selectRaw('ld.id_shift, SUM(COALESCE(ins.dm_ok, 0)) as ok_dm, SUM(COALESCE(ins.dm_ng, 0)) as ng_dm')
                                ->groupBy('ld.id_shift')
                                ->get()
                                ->keyBy('id_shift');
                        }
                    } catch (Throwable) {
                        $inspAggMap = collect();
                    }
                }
            } catch (Throwable) {
                continue;
            }

            $count = 0;
            foreach ($shifts as $s) {
                $shiftCode = (string) ($s->id_shift ?: "{$lineCode}-{$s->id}");

                $loadAgg = $loadAggMap->get($s->id_shift);
                $inspAgg = $inspAggMap->get($s->id_shift);

                $okDm = (float) ($inspAgg->ok_dm ?? 0);
                $ngDm = (float) ($inspAgg->ng_dm ?? 0);
                $totInsp = $okDm + $ngDm;
                $ngPct = $totInsp > 0 ? round(($ngDm / $totInsp) * 100, 2) : 0.0;
                $loadDm = (float) ($loadAgg->dm ?? 0);
                $hgr = $hasHanger
                    ? (int) ($hangerCountMap[$s->id_shift] ?? 0)
                    : (int) ($loadAgg->row_cnt ?? 0);

                $operators = collect([$s->loading ?? null, $s->plating ?? null, $s->unloading ?? null])
                    ->filter()
                    ->implode(', ');

                $localShift = LoadingShift::updateOrCreate(
                    ['line' => $lineCode, 'shift_code' => $shiftCode],
                    [
                        'shift_date' => $s->tgl_shift,
                        'shift_time' => $s->jam_shift ?? '06:00:00',
                        'leader_name' => (string) ($s->name_leader ?? '-'),
                        'operators_list' => $operators ?: null,
                        'jam_kerja' => (float) ($s->jam_kerja ?? 8),
                        'jumlah_mp' => (int) ($s->jumlah_mp ?? 0),
                        'hasil_loading_hanger' => $hgr,
                        'hasil_loading_dm' => $loadDm,
                        'hasil_unloading_dm' => $totInsp > 0 ? $totInsp : $loadDm,
                        'loading_mikron' => (float) ($loadAgg->mikron ?? 0),
                        'inspeksi_total_dm' => $totInsp,
                        'inspeksi_ok_dm' => $okDm,
                        'inspeksi_ng_dm' => $ngDm,
                        'ng_pct' => $ngPct,
                        'catatan_loading' => $s->catatan_loading ?? null,
                        'catatan_inspeksi' => $s->catatan_inspeksi ?? null,
                        'status' => $totInsp > 0 ? 'Sudah Diinspeksi' : 'Belum Diinspeksi',
                    ]
                );

                // Sinkronkan item loading untuk shift terbaru / bulan berjalan agar cepat & ringan
                if ((int) date('Y', strtotime((string) $s->tgl_shift)) === $year && (int) date('n', strtotime((string) $s->tgl_shift)) >= 11) {
                    $rawItems = $master->table($loadTbl)
                        ->where('id_shift', $s->id_shift)
                        ->whereNull('deleted_at')
                        ->get();

                    if ($rawItems->isNotEmpty()) {
                        LoadingItem::where('loading_shift_id', $localShift->id)->delete();
                        $rows = [];
                        $now = now();
                        foreach ($rawItems as $it) {
                            $jns = strtolower((string) ($it->jns_material ?? ''));
                            $mType = str_contains($jns, 'trial') ? 'Trial'
                                : (str_contains($jns, 'replat') ? 'Replatting'
                                : (str_contains($jns, 'buff') ? 'Striping Buffing'
                                : (str_contains($jns, 'strip') ? 'Striping' : 'Raw')));
                            $luas = (float) ($it->total_luas_permukaan ?? 0);
                            $mikronLoad = (float) ($it->mikron_loading ?? 0);
                            $mikronUnit = $luas > 0 ? round($mikronLoad / $luas, 1) : 0;
                            $rows[] = [
                                'loading_shift_id' => $localShift->id,
                                'line' => $lineCode,
                                'material_type' => $mType,
                                'is_planned' => true,
                                'id_hanger' => (int) ($it->id_hanger ?? 0),
                                'cus_code' => (string) ($cusMap[$it->cus_id ?? 0] ?? $it->cus_id ?? '-'),
                                'nama_part' => (string) ($partsMap[$it->part_id ?? 0] ?? "Part #{$it->part_id}"),
                                'warna' => (string) ($it->color ?? '-'),
                                'mikron' => $mikronUnit,
                                'tipe_jig' => (string) ($it->tipe_jig ?? '-'),
                                'id_tipe_jig' => isset($it->id_tipe_jig) ? (string) $it->id_tipe_jig : null,
                                'no_lot' => isset($it->no_lot) ? (string) $it->no_lot : null,
                                'waktu_input_loading' => $it->jam_input_loading ?? null,
                                'qty_pcs' => (float) ($it->qty ?? 0),
                                'luas_dm' => $luas,
                                'mikron_total' => $mikronLoad,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                        foreach (array_chunk($rows, 200) as $chunk) {
                            LoadingItem::insert($chunk);
                        }
                    }
                }
                $count++;
            }
            $synced[$lineCode] = $count;
        }

        return $synced;
    }

    /**
     * Automatically aggregate the 4 built-in KPI subsystems into OPAC monthly_actuals:
     *  - Cost Down (Row 3)
     *  - Audit 5S (Row 4)
     *  - Safety K3 (Row 5)
     *  - Suggestion System (Row 6)
     */
    public function recalculateLocalSubsystems(OpacPlan $plan): void
    {
        $plan->loadMissing(['items', 'costDowns', 'fiveSAudits', 'safetyRecords', 'suggestions']);
        $headcount = max(1, (int) ($plan->active_headcount ?: 292));

        // 3. Cost Down (SUM saving_juta per month)
        $costItem = $plan->items->firstWhere('section_code', 'cost_down');
        if ($costItem && $plan->costDowns->isNotEmpty()) {
            $actuals = $costItem->monthly_actuals ?? [];
            foreach ($plan->costDowns->groupBy('month') as $m => $rows) {
                $actuals[(string) $m] = round((float) $rows->sum('saving_juta'), 2);
            }
            $costItem->update(['monthly_actuals' => $actuals]);
        }

        // 4. 5S (AVG avg_score per month)
        $fiveSItem = $plan->items->firstWhere('section_code', '5s');
        if ($fiveSItem && $plan->fiveSAudits->isNotEmpty()) {
            $actuals = $fiveSItem->monthly_actuals ?? [];
            foreach ($plan->fiveSAudits->groupBy('month') as $m => $rows) {
                $actuals[(string) $m] = round((float) $rows->avg('avg_score'), 2);
            }
            $fiveSItem->update(['monthly_actuals' => $actuals]);
        }

        // 5. Safety (%) (AVG safety_score_pct per month)
        $safetyItem = $plan->items->firstWhere('section_code', 'safety');
        if ($safetyItem && $plan->safetyRecords->isNotEmpty()) {
            $actuals = $safetyItem->monthly_actuals ?? [];
            foreach ($plan->safetyRecords->groupBy('month') as $m => $rows) {
                $actuals[(string) $m] = round((float) $rows->avg('safety_score_pct'), 1);
            }
            $safetyItem->update(['monthly_actuals' => $actuals]);
        }

        // 6. Suggestion System (SUM idea_count of Approved/Implemented / active_headcount)
        $ssItem = $plan->items->firstWhere('section_code', 'ss');
        if ($ssItem && $plan->suggestions->isNotEmpty()) {
            $actuals = $ssItem->monthly_actuals ?? [];
            $valid = $plan->suggestions->whereIn('status', ['Approved', 'Implemented']);
            foreach ($valid->groupBy('month') as $m => $rows) {
                $ideas = (int) $rows->sum('idea_count');
                $actuals[(string) $m] = round($ideas / $headcount, 2);
            }
            $ssItem->update(['monthly_actuals' => $actuals]);
        }
    }

    /**
     * Tabel inspeksi per line, dibaca dari config/epindo.php agar sesuai
     * penamaan tabel eksisting project_epindo.
     *
     * @return array<string, string>
     */
    private function inspeksiTables(): array
    {
        $tables = [];

        foreach (config('epindo.lines', []) as $code => $line) {
            $table = $line['tables']['inspeksi'] ?? null;

            if (is_string($table) && $table !== '') {
                $tables[$code] = $table;
            }
        }

        return $tables !== [] ? $tables : self::INSPEKSI_TABLES;
    }

    private function normalizeLine(string $line): string
    {
        $u = strtoupper(trim($line));

        foreach (config('epindo.lines', []) as $code => $lineConfig) {
            $aliases = array_map('strtoupper', $lineConfig['aliases'] ?? []);
            $erpCode = strtoupper((string) ($lineConfig['erp_code'] ?? ''));

            if (in_array($u, $aliases, true) || ($erpCode !== '' && $u === $erpCode)) {
                return $code;
            }
        }

        return $u;
    }

    private function syncProductionQualityKpis(OpacPlan $plan, int $year): void
    {
        $ngHeader = $plan->items->first(fn (OpacItem $i) => $i->section_code === 'ng_internal' && $i->is_header_row);
        $ngTargets = $ngHeader?->monthly_targets ?? [];

        $prd03 = Kpi::where('code', 'PRD-03')->first();
        if ($prd03) {
            $prd03->update([
                'unit' => 'dm²',
                'default_target' => 7262,
                'data_source' => 'erp',
                'formula' => 'Total NG internal seluruh line (dm²) dari inspeksi ERP',
            ]);

            for ($m = 1; $m <= 12; $m++) {
                $kTarget = $ngTargets[(string) $m] ?? null;
                if ($kTarget === null) {
                    continue;
                }
                $period = KpiPeriod::forDate($year, $m);
                KpiTarget::updateOrCreate(
                    ['kpi_id' => $prd03->id, 'kpi_period_id' => $period->id],
                    ['target_value' => round((float) $kTarget * 1000, 0)]
                );
            }
        }

        $prd04 = Kpi::where('code', 'PRD-04')->first();
        if ($prd04) {
            $prd04->update([
                'name' => 'Customer Claim',
                'unit' => 'ppm',
                'default_target' => 2000,
                'data_source' => 'erp',
                'formula' => 'Akumulasi Customer Claim dari laporan QC ERP (project_epindo)',
            ]);

            for ($m = 1; $m <= 12; $m++) {
                $period = KpiPeriod::forDate($year, $m);
                $existing = KpiTarget::where('kpi_id', $prd04->id)
                    ->where('kpi_period_id', $period->id)
                    ->first();
                if (! $existing || (float) $existing->target_value <= 10) {
                    KpiTarget::updateOrCreate(
                        ['kpi_id' => $prd04->id, 'kpi_period_id' => $period->id],
                        ['target_value' => 2000]
                    );
                }
            }
        }
    }

    private function logSync(int $year, string $status, string $message, array $details = []): void
    {
        MasterSyncLog::create([
            'source' => config('database.connections.epindo_master.host').'/'.config('database.connections.epindo_master.database'),
            'year' => $year,
            'status' => $status,
            'message' => $message,
            'details' => $details,
            'synced_by' => Auth::id(),
            'synced_at' => now(),
        ]);
    }
}
