<?php

namespace App\Services;

use App\Enums\ActualStatus;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\MasterLineMetric;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class SystemKpiSyncService
{
    public function __construct(
        private readonly PreventiveMaintenanceService $pmService,
    ) {}

    /**
     * Sinkronkan seluruh KPI yang memiliki sumber data sistem (ERP project_epindo & modul lokal)
     * untuk satu tahun penuh (bulan 1..12) dan tandai `data_source = 'erp'`.
     *
     * @return array<string, mixed>
     */
    public function syncYear(int $year = 2026): array
    {
        $periods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $kpis = Kpi::active()->get()->keyBy(fn (Kpi $k) => strtoupper($k->code));

        $computedByCodeMonth = $this->computeAllMetrics($year, $kpis);
        $updatedKpiCodes = [];
        $rowsWritten = 0;

        foreach ($computedByCodeMonth as $code => $monthlyValues) {
            $kpi = $kpis->get($code);
            if (! $kpi) {
                continue;
            }

            if ($kpi->data_source !== 'erp') {
                $kpi->update(['data_source' => 'erp']);
            }
            $updatedKpiCodes[$code] = true;

            foreach ($monthlyValues as $month => $val) {
                if ($val === null) {
                    continue;
                }
                $period = $periods->get((int) $month);
                if (! $period) {
                    continue;
                }

                $existing = KpiActual::where('kpi_id', $kpi->id)
                    ->where('kpi_period_id', $period->id)
                    ->first();

                // Jangan menimpa data yang sudah diinput manual secara eksplisit oleh user.
                if ($existing && $existing->source === 'manual') {
                    continue;
                }

                KpiActual::updateOrCreate(
                    [
                        'kpi_id' => $kpi->id,
                        'kpi_period_id' => $period->id,
                    ],
                    [
                        'actual_value' => round((float) $val, 2),
                        'note' => 'Sinkron otomatis dari data sistem (ERP/Lokal) '.now()->format('d-m-Y H:i'),
                        'source' => 'erp',
                        'status' => ActualStatus::Approved,
                        'submitted_at' => now(),
                    ]
                );
                $rowsWritten++;
            }
        }

        // Pastikan seluruh KPI Produksi Plating yang ditangani OpacReportService bertanda 'erp'.
        foreach ($kpis as $code => $kpi) {
            if (preg_match('/^(PRD|NG|QCPC|OEE|5S|SS)-/', $code) && $kpi->data_source !== 'erp') {
                $kpi->update(['data_source' => 'erp']);
                $updatedKpiCodes[$code] = true;
            }
        }

        return [
            'year' => $year,
            'kpis_automated' => count($updatedKpiCodes),
            'actual_rows_written' => $rowsWritten,
            'codes' => array_keys($updatedKpiCodes),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<string, Kpi>  $kpis
     * @return array<string, array<int, float|null>>
     */
    private function computeAllMetrics(int $year, $kpis): array
    {
        $out = [];
        $master = $this->masterConnection();

        $lineMetricsByMonth = MasterLineMetric::where('year', $year)->get()->groupBy('month');
        $plan = OpacPlan::where('year', $year)->first();

        // 1. Marketing (MKT-01, MKT-02, MKT-03, MKT-04, MKT-08)
        if ($master) {
            $salesByMonth = $this->safe(fn () => $master->table('invoice')
                ->whereNull('deleted_at')
                ->whereYear('tgl_invoice', $year)
                ->selectRaw('MONTH(tgl_invoice) as m, SUM(COALESCE(dpp, 0)) as total_dpp')
                ->groupBy('m')
                ->pluck('total_dpp', 'm')
                ->all(), []);

            $targetSalesByMonth = $this->safe(fn () => $master->table('kapasitas_target_sales')
                ->where('tahun', $year)
                ->pluck('target_sales', 'bulan')
                ->all(), []);

            $newCustByMonth = $this->safe(fn () => $master->table('mstcustomer')
                ->whereYear('created_at', $year)
                ->selectRaw('MONTH(created_at) as m, COUNT(*) as cnt')
                ->groupBy('m')
                ->pluck('cnt', 'm')
                ->all(), []);

            $spvForecastByMonth = $this->safe(fn () => $master->table('laporan_spv as l')
                ->join('isi_laporan_spv as i', 'i.id_laporan', '=', 'l.id')
                ->whereYear('l.tgl_mulai', $year)
                ->selectRaw('MONTH(l.tgl_mulai) as m, SUM(COALESCE(i.forecast_total,0)) as fc, SUM(COALESCE(i.running_target,0)) as rt, SUM(COALESCE(i.realisasi_target,0)) as rl')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $totalLineCapacity = (float) $this->safe(fn () => $master->table('kapasitas_per_line')->sum('kapasitas'), 0);
            $forecastLoadByMonth = $this->safe(fn () => $master->table('forecast as f')
                ->join('item_forecast as it', 'it.id_forecast', '=', 'f.id')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'it.part_id')
                ->whereNull('it.deleted_at')
                ->where('f.forecast_thn', $year)
                ->selectRaw('f.forecast_bln as m, MAX(COALESCE(f.hari_kerja_bulan, 22)) as hk, SUM(COALESCE(it.qty,0) * COALESCE(p.wide, 1)) as total_dm')
                ->groupBy('f.forecast_bln')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $poStatsByMonth = $this->safe(fn () => $master->table('po_customer as po')
                ->join('item_po_customer as ip', 'ip.po_id', '=', 'po.id')
                ->whereNull('po.deleted_at')
                ->whereNull('ip.deleted_at')
                ->where('po.po_thn', $year)
                ->selectRaw('po.po_bln as m, SUM(COALESCE(ip.qty_po,0)) as qty_po, SUM(COALESCE(ip.sisa_qty,0)) as sisa_qty')
                ->groupBy('po.po_bln')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $csoSlowByMonth = $this->safe(fn () => $master->table('laporan_cso as c')
                ->join('incoming_laporan_cso as ic', 'ic.id_laporan_cso', '=', 'c.id')
                ->whereYear('c.tgl_laporan', $year)
                ->selectRaw('MONTH(c.tgl_laporan) as m, AVG(COALESCE(ic.persentase_pencapaian,0)) as avg_pct, SUM(CASE WHEN COALESCE(ic.persentase_pencapaian,0) < 85 THEN 1 ELSE 0 END) as slow_cnt')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $airByMonth = $this->safe(fn () => $master->table('air')
                ->whereYear('tgl', $year)
                ->selectRaw('MONTH(tgl) as m, SUM(COALESCE(total_total,0)) as total_air')
                ->groupBy('m')
                ->pluck('total_air', 'm')
                ->all(), []);

            $listrikTables = [
                'listrik_pz6' => 'kwh_pakaitotal_pz6',
                'listrik_pbr' => 'kwh_pakaitotal_pbr',
                'listrik_pn1' => 'kwh_pakaitotal_pn1',
                'listrik_phc1' => 'kwh_pakaitotal_phc1',
                'listrik_pen' => 'kwh_pakaitotal_pen',
                'listrik_chiller' => 'kwh_pakaitotal_chiller',
                'listrik_figc' => 'kwh_pakaitotal_figc',
            ];
            $kwhByMonth = [];
            foreach ($listrikTables as $tbl => $col) {
                $rows = $this->safe(fn () => $master->table($tbl)
                    ->whereYear('tgl', $year)
                    ->selectRaw("MONTH(tgl) as m, SUM(COALESCE({$col}, 0)) as kwh")
                    ->groupBy('m')
                    ->pluck('kwh', 'm')
                    ->all(), []);
                foreach ($rows as $m => $val) {
                    $kwhByMonth[(int) $m] = ($kwhByMonth[(int) $m] ?? 0) + (float) $val;
                }
            }

            $wwtByMonth = $this->safe(fn () => $master->table('wwt')
                ->whereYear('tgl', $year)
                ->selectRaw('MONTH(tgl) as m, COUNT(*) as total, SUM(CASE WHEN COALESCE(olahan_ro,0) > 0 OR COALESCE(total_pakai,0) > 0 THEN 1 ELSE 0 END) as ok_cnt')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $claimByMonth = $this->safe(fn () => $master->table('laporan_qc_delivery_claim as dc')
                ->join('laporan_qc as lq', 'lq.id', '=', 'dc.id_laporan_qc')
                ->whereYear('lq.tgl_mulai', $year)
                ->selectRaw('MONTH(lq.tgl_mulai) as m, SUM(COALESCE(dc.delivery_harian_dm,0)) as deliv, SUM(COALESCE(dc.claim_dm,0)) as claim')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $shippedOkByMonth = $this->safe(fn () => $master->table('sj_customer as s')
                ->join('item_sj_customer as i', 'i.sj_id', '=', 's.id')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
                ->whereNull('s.deleted_at')
                ->whereNull('s.status_batal')
                ->whereNull('i.deleted_at')
                ->whereYear('s.tgl_terbit', $year)
                ->selectRaw('MONTH(s.tgl_terbit) as m, SUM(COALESCE(i.qty, 0) * COALESCE(p.wide, 0)) as dm_ok')
                ->groupBy('m')
                ->pluck('dm_ok', 'm')
                ->all(), []);

            $returnCustByMonth = $this->safe(fn () => $master->table('inspeksi_return as r')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'r.part_id')
                ->whereYear('r.created_at', $year)
                ->selectRaw('MONTH(r.created_at) as m, SUM(COALESCE(r.qty, 0) * COALESCE(p.wide, 0)) as dm_return')
                ->groupBy('m')
                ->pluck('dm_return', 'm')
                ->all(), []);

            $subconByMonth = $this->safe(fn () => $master->table('inspeksi_incoming_subcon')
                ->whereNull('deleted_at')
                ->whereYear('tgl_sj', $year)
                ->selectRaw('MONTH(tgl_sj) as m, SUM(COALESCE(qty_sj,0)) as qty_sj, SUM(COALESCE(jml_ng,0)) as jml_ng')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $budgetByMonth = $this->safe(fn () => $master->table('budget_purch as b')
                ->join('item_budget_purch as ib', 'ib.id_budget_purch', '=', 'b.id')
                ->whereNull('b.deleted_at')
                ->whereNull('ib.deleted_at')
                ->where('b.tahun', $year)
                ->selectRaw('b.bulan as m, SUM(COALESCE(ib.total_harga_acc,0)) as acc, SUM(COALESCE(ib.sisa_total_harga_acc,0)) as sisa')
                ->groupBy('b.bulan')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $dsoByMonth = $this->safe(fn () => $master->table('invoice')
                ->whereNull('deleted_at')
                ->whereYear('tgl_invoice', $year)
                ->selectRaw("MONTH(tgl_invoice) as m, COUNT(*) as total, AVG(CASE WHEN tgl_terima IS NOT NULL THEN GREATEST(0, DATEDIFF(tgl_terima, tgl_invoice)) END) as avg_dso, SUM(CASE WHEN tgl_terima IS NULL AND LOWER(COALESCE(status,'')) NOT IN ('lunas','paid') THEN 1 ELSE 0 END) as unpaid")
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $activeHeadcount = max(1, (int) $this->safe(fn () => $master->table('karyawan_all')
                ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                ->count(), 1));

            $absenByMonth = $this->safe(fn () => $master->table('absensi_x100c')
                ->whereYear('waktu', $year)
                ->selectRaw('MONTH(waktu) as m, COUNT(DISTINCT DATE(waktu)) as workdays, COUNT(DISTINCT CONCAT(user_id, "-", DATE(waktu))) as hadir_pairs')
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $mtcByMonth = $this->safe(fn () => $master->table('mtc_mesin')
                ->whereYear('tgl', $year)
                ->selectRaw("MONTH(tgl) as m, COUNT(*) as cases, SUM(CASE WHEN UPPER(TRIM(COALESCE(tipe, ''))) IN ('STOP LINE', 'STOP') AND tgl_mulai IS NOT NULL AND jam_mulai IS NOT NULL AND tgl_selesai IS NOT NULL AND jam_selesai IS NOT NULL THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, CONCAT(tgl_mulai,' ',jam_mulai), CONCAT(tgl_selesai,' ',jam_selesai))/60) ELSE 0 END) as stop_hours, SUM(CASE WHEN tgl_mulai IS NOT NULL AND jam_mulai IS NOT NULL AND tgl_selesai IS NOT NULL AND jam_selesai IS NOT NULL THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, CONCAT(tgl_mulai,' ',jam_mulai), CONCAT(tgl_selesai,' ',jam_selesai))/60) ELSE 0 END) as dt_hours")
                ->groupBy('m')
                ->get()
                ->keyBy('m')
                ->all(), []);

            $supplierCount = (float) $this->safe(fn () => $master->table('supplier')->count(), 0);
        } else {
            $salesByMonth = $targetSalesByMonth = $newCustByMonth = $spvForecastByMonth = [];
            $forecastLoadByMonth = $poStatsByMonth = $csoSlowByMonth = $airByMonth = $kwhByMonth = [];
            $wwtByMonth = $claimByMonth = $subconByMonth = $budgetByMonth = $dsoByMonth = [];
            $absenByMonth = $mtcByMonth = $shippedOkByMonth = $returnCustByMonth = [];
            $totalLineCapacity = 0.0;
            $activeHeadcount = 1;
            $supplierCount = 0.0;
        }

        // Data lokal (SQLite epindo-terpadu)
        $newPartsByMonth = DB::table('marketing_new_parts')
            ->whereYear('tgl_penawaran', $year)
            ->selectRaw('strftime("%m", tgl_penawaran) as m, COUNT(*) as total, SUM(CASE WHEN tgl_approval_customer IS NOT NULL THEN 1 ELSE 0 END) as approved')
            ->groupBy('m')
            ->get()
            ->keyBy(fn ($r) => (int) $r->m);

        $costDownByMonth = OpacCostDown::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))
            ->get()
            ->groupBy('month');
        $fiveSByMonth = OpacFiveSAudit::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))
            ->get()
            ->groupBy('month');
        $safetyByMonth = OpacSafetyRecord::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))
            ->get()
            ->groupBy('month');

        $incomingLocalByMonth = DB::table('incoming_receipts')
            ->whereYear('tgl_input', $year)
            ->selectRaw('strftime("%m", tgl_input) as m, COUNT(*) as total, SUM(CASE WHEN is_late_input = 0 THEN 1 ELSE 0 END) as ontime')
            ->groupBy('m')
            ->get()
            ->keyBy(fn ($r) => (int) $r->m);

        $partReturnsByMonth = DB::table('part_returns')
            ->whereYear('return_date', $year)
            ->selectRaw('strftime("%m", return_date) as m, COUNT(*) as total')
            ->groupBy('m')
            ->pluck('total', 'm')
            ->all();

        $sparepartTotal = DB::table('machine_spareparts')->count();
        $sparepartReady = DB::table('machine_spareparts')->whereColumn('stock_qty', '>=', 'min_stock')->count();

        for ($m = 1; $m <= 12; $m++) {
            $lm = $lineMetricsByMonth->get($m) ?? collect();

            // MKT
            $sales = (float) ($salesByMonth[$m] ?? 0);
            $targetSales = (float) ($targetSalesByMonth[$m] ?? 0);
            $out['MKT-01'][$m] = ($sales > 0 && $targetSales > 0) ? round(($sales / $targetSales) * 100, 2) : null;
            $out['MKT-02'][$m] = isset($newCustByMonth[$m]) ? (float) $newCustByMonth[$m] : null;
            if (isset($spvForecastByMonth[$m]) && (float) $spvForecastByMonth[$m]->fc > 0) {
                $out['MKT-03'][$m] = round(((float) $spvForecastByMonth[$m]->rl / (float) $spvForecastByMonth[$m]->fc) * 100, 2);
            }
            if ($newPartsByMonth->has($m) && (int) $newPartsByMonth->get($m)->total > 0) {
                $np = $newPartsByMonth->get($m);
                $out['MKT-04'][$m] = round(((int) $np->approved / (int) $np->total) * 100, 2);
            }
            if (isset($forecastLoadByMonth[$m]) && $totalLineCapacity > 0) {
                $fl = $forecastLoadByMonth[$m];
                $cap = $totalLineCapacity * max(1, (int) $fl->hk);
                $out['MKT-08'][$m] = round(min(120, ((float) $fl->total_dm / $cap) * 100), 2);
            }

            // CSO & IFD
            $otd = $lm->isNotEmpty() ? round((float) $lm->avg('otd_pct'), 2) : null;
            $out['CSO-01'][$m] = $otd;
            $out['IFD-01'][$m] = $otd;
            if (isset($spvForecastByMonth[$m]) && (float) $spvForecastByMonth[$m]->rt > 0) {
                $out['CSO-02'][$m] = round(((float) $spvForecastByMonth[$m]->rl / (float) $spvForecastByMonth[$m]->rt) * 100, 2);
            }
            if (isset($csoSlowByMonth[$m])) {
                $out['CSO-06'][$m] = (float) $csoSlowByMonth[$m]->slow_cnt;
                $out['IFD-06'][$m] = (float) $csoSlowByMonth[$m]->slow_cnt;
            }
            if (isset($poStatsByMonth[$m]) && (float) $poStatsByMonth[$m]->qty_po > 0) {
                $po = $poStatsByMonth[$m];
                $out['CSO-08'][$m] = round((((float) $po->qty_po - (float) $po->sisa_qty) / (float) $po->qty_po) * 100, 2);
            }
            if ($incomingLocalByMonth->has($m) && (int) $incomingLocalByMonth->get($m)->total > 0) {
                $ir = $incomingLocalByMonth->get($m);
                $out['IFD-02'][$m] = round(((int) $ir->ontime / (int) $ir->total) * 100, 2);
            }
            $prKey = str_pad((string) $m, 2, '0', STR_PAD_LEFT);
            if (isset($partReturnsByMonth[$prKey])) {
                $out['IFD-03'][$m] = 100.0;
            }

            // ENG
            if ($lm->isNotEmpty()) {
                $out['ENG-01'][$m] = round((float) $lm->avg(fn ($r) => $r->jam_kerja_hours > 0 ? max(0, (($r->jam_kerja_hours - $r->mtc_downtime_hours) / $r->jam_kerja_hours) * 100) : 100), 2);
            }
            if (isset($wwtByMonth[$m]) && (int) $wwtByMonth[$m]->total > 0) {
                $w = $wwtByMonth[$m];
                $wwtPct = round(((int) $w->ok_cnt / (int) $w->total) * 100, 2);
                $out['ENG-05'][$m] = $wwtPct;
                $out['SHE-02'][$m] = $wwtPct;
            }

            // QA: Customer Claim PPM dalam dm² (utama dari laporan_qc_delivery_claim, fallback qty*wide)
            if (isset($claimByMonth[$m]) && (float) $claimByMonth[$m]->deliv > 0) {
                $cl = $claimByMonth[$m];
                $ppm = round(((float) $cl->claim / (float) $cl->deliv) * 1000000, 0);
                $out['QA-07'][$m] = $ppm;
                $out['QA-01'][$m] = $ppm;
            } else {
                $shipOkDm = (float) ($shippedOkByMonth[$m] ?? 0);
                $retCustDm = (float) ($returnCustByMonth[$m] ?? 0);
                if ($shipOkDm > 0) {
                    $out['QA-01'][$m] = round(($retCustDm / $shipOkDm) * 1000000, 0);
                }
            }
            if ($lm->isNotEmpty()) {
                $out['QA-02'][$m] = round((float) $lm->avg('ng_internal_pct'), 2);
                $out['QA-03'][$m] = round((float) $lm->avg('qcpc_overall_pct'), 2);
            }

            // PUR & FIN
            $cdRows = $costDownByMonth->get($m) ?? collect();
            if ($cdRows->isNotEmpty()) {
                $out['PUR-01'][$m] = round((float) $cdRows->sum('saving_amount') / 1000000, 2);
                $out['FIN-08'][$m] = 100.0;
            }
            if (isset($subconByMonth[$m]) && (float) $subconByMonth[$m]->qty_sj > 0) {
                $sb = $subconByMonth[$m];
                $out['PUR-02'][$m] = round(max(0, 100 - (((float) $sb->jml_ng / (float) $sb->qty_sj) * 100)), 2);
            }
            if (isset($budgetByMonth[$m]) && (float) $budgetByMonth[$m]->acc > 0) {
                $bg = $budgetByMonth[$m];
                $out['FIN-01'][$m] = round((((float) $bg->acc - (float) $bg->sisa) / (float) $bg->acc) * 100, 2);
            }
            if (isset($dsoByMonth[$m]) && (int) $dsoByMonth[$m]->total > 0) {
                $ds = $dsoByMonth[$m];
                if ($ds->avg_dso !== null) {
                    $out['FIN-02'][$m] = round((float) $ds->avg_dso, 1);
                }
                $out['FIN-03'][$m] = round(((int) $ds->unpaid / (int) $ds->total) * 100, 2);
            }

            // HRD & SHE
            if (isset($absenByMonth[$m]) && (int) $absenByMonth[$m]->workdays > 0) {
                $ab = $absenByMonth[$m];
                $expected = $activeHeadcount * (int) $ab->workdays;
                $absentPct = max(0, min(100, (1 - ((int) $ab->hadir_pairs / $expected)) * 100));
                $out['HRD-05'][$m] = round($absentPct, 2);
            }
            $fsRows = $fiveSByMonth->get($m) ?? collect();
            if ($fsRows->isNotEmpty()) {
                $out['HRD-09'][$m] = round((float) $fsRows->avg('score'), 1);
            }
            $sfRows = $safetyByMonth->get($m) ?? collect();
            if ($sfRows->isNotEmpty()) {
                $out['SHE-01'][$m] = round((float) $sfRows->avg('ltifr'), 2);
                $out['SHE-05'][$m] = round((float) $sfRows->avg('compliance_pct'), 1);
                $out['SHE-08'][$m] = (float) $sfRows->sum('near_miss_count');
            }

            // MNT
            $pm = $this->pmService->summary(null, $year, $m);
            if ($pm['scheduled_total'] > 0 && $pm['done_total'] > 0) {
                $out['MNT-01'][$m] = (float) $pm['completion_pct'];
            }
            if (isset($mtcByMonth[$m])) {
                $mt = $mtcByMonth[$m];
                $stopHours = (float) ($mt->stop_hours ?? 0);
                $repairTotalHours = (float) ($mt->dt_hours ?? 0);
                $out['MNT-02'][$m] = round($stopHours, 2);
                if ((int) $mt->cases > 0) {
                    $out['MNT-03'][$m] = round($repairTotalHours / (int) $mt->cases, 2);
                    $opHours = (float) $lm->sum('jam_kerja_hours');
                    if ($opHours > 0) {
                        $out['MNT-04'][$m] = round(max(0, ($opHours - $stopHours) / (int) $mt->cases), 1);
                    }
                }
            }
            if ($sparepartTotal > 0 && $m <= (int) now()->month) {
                $out['MNT-05'][$m] = round(($sparepartReady / $sparepartTotal) * 100, 1);
            }
        }

        return $out;
    }

    private function masterConnection()
    {
        if (! (bool) env('EPINDO_MASTER_ENABLED', true) || empty(config('database.connections.epindo_master.host'))) {
            return null;
        }
        try {
            $conn = DB::connection('epindo_master');
            $conn->getPdo();

            return $conn;
        } catch (Throwable) {
            return null;
        }
    }

    private function safe(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
