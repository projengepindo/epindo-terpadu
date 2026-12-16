<?php

namespace App\Services;

use App\Enums\RepairStatus;
use App\Models\MasterLineMetric;
use App\Models\OpacPlan;
use App\Models\ProductionLine;
use App\Models\RepairOrder;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Modular Per-Table REST API Service for EPINDO OEE, Performance, QCPC Quality & OPAC Analysis.
 *
 * Each table endpoint queries live `project_epindo` MySQL (`epindo_master`) when reachable,
 * and seamlessly falls back to local synchronized tables (`master_line_metrics`, `opac_items`, `repair_orders`)
 * while transparently reporting `data_source` (`epindo_master_live` vs `local_synced`).
 */
class EpindoTableApiService
{
    private ?bool $masterAvailable = null;

    /**
     * Tabel inspeksi per line. Sumber utama config/epindo.php agar sama dengan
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

        return $tables !== [] ? $tables : [
            'PZ6' => 'inspeksi_pz6',
            'PZIR' => 'inspeksi_pzir',
            'PN1' => 'inspeksi_nikel',
            'PBR' => 'inspeksi_barrel',
            'PHC' => 'inspeksi_phc',
            'PEN' => 'inspeksi_pen',
        ];
    }

    public function __construct(
        private readonly OeeCalculatorService $oeeCalculator,
    ) {}

    /**
     * Catalog of all per-table APIs powering OEE & OPAC analysis.
     */
    public function catalog(): array
    {
        $live = $this->canQueryMaster();

        return [
            'ok' => true,
            'service' => 'EPINDO OEE & QCPC Per-Table Analytics API v1',
            'data_source' => $live ? 'epindo_master_live' : 'local_synced',
            'master_host' => config('database.connections.epindo_master.host'),
            'master_database' => config('database.connections.epindo_master.database'),
            'generated_at' => now()->toIso8601String(),
            'endpoints' => [
                [
                    'key' => 'forecast-hours',
                    'label' => 'Forecast & Jam Kerja',
                    'pillar' => 'Performance',
                    'url' => route('api.v1.epindo.forecast-hours'),
                    'source_tables' => ['laporan_spv', 'isi_laporan_spv'],
                    'description' => 'Forecast DM, DMH Forecast vs Realisasi, Jam Kerja vs Standar, Lembur & Abnormality.',
                ],
                [
                    'key' => 'customer-incoming',
                    'label' => 'Material Customer (Incoming)',
                    'pillar' => 'Performance',
                    'url' => route('api.v1.epindo.customer-incoming'),
                    'source_tables' => ['laporan_cso', 'incoming_laporan_cso'],
                    'description' => 'Kedatangan material dari customer (Plan vs Aktual DM, % Pencapaian & jumlah hari lambat <85%).',
                ],
                [
                    'key' => 'production-capacity',
                    'label' => 'Kemampuan Produksi',
                    'pillar' => 'Performance',
                    'url' => route('api.v1.epindo.production-capacity'),
                    'source_tables' => ['kapasitas_mesin', 'efesiensi_per_line', 'kapasitas_target_productivity'],
                    'description' => 'Take-time, DM/Hanger, Efisiensi line, Kapasitas DM/jam & Produktivitas OPAC.',
                ],
                [
                    'key' => 'jig-availability',
                    'label' => 'Ketersediaan Jig vs Part',
                    'pillar' => 'Performance',
                    'url' => route('api.v1.epindo.jig-availability'),
                    'source_tables' => ['tipe_jig', 'rincian_tipe_jig', 'item_tipe_jig', 'repair_jig'],
                    'description' => 'Total Jig, Jig Ready vs Not Ready, Mapping Part & antrean kasus Repair Jig.',
                ],
                [
                    'key' => 'manpower',
                    'label' => 'Kehadiran Manpower',
                    'pillar' => 'Performance',
                    'url' => route('api.v1.epindo.manpower'),
                    'source_tables' => ['kapasitas_man_power', 'isi_laporan_spv', 'karyawan_all'],
                    'description' => 'MP Standar per shift vs kehadiran MP Aktual, selisih MP & headcount aktif.',
                ],
                [
                    'key' => 'maintenance-downtime',
                    'label' => 'Maintenance & SPP Downtime',
                    'pillar' => 'Availability',
                    'url' => route('api.v1.epindo.maintenance-downtime'),
                    'source_tables' => ['mtc_mesin', 'listmesin_mtc', 'repair_orders'],
                    'description' => 'Downtime Abnormality & SPP, status SPP Open/Overdue/Reschedule & Availability%.',
                ],
                [
                    'key' => 'quality-ng',
                    'label' => 'NG Internal (Inspeksi)',
                    'pillar' => 'Quality',
                    'url' => route('api.v1.epindo.quality-ng'),
                    'source_tables' => array_merge(array_values($this->inspeksiTables()), ['kapasitas_target_ng']),
                    'description' => 'Aktual NG Internal% vs Target OPAC per line & skor Quality OEE.',
                ],
                [
                    'key' => 'qcpc-chemical',
                    'label' => 'QCPC Chemical (Lab)',
                    'pillar' => 'Quality',
                    'url' => route('api.v1.epindo.qcpc-chemical'),
                    'source_tables' => ['hasil_analisa', 'item_hasil_analisa', 'analisa_dan_proses'],
                    'description' => 'Kepatuhan titrasi konsentrasi chemical larutan terhadap batas QCPC & detail OOS.',
                ],
                [
                    'key' => 'qcpc-parameters',
                    'label' => 'QCPC Temp, pH & Ampere',
                    'pillar' => 'Quality',
                    'url' => route('api.v1.epindo.qcpc-parameters'),
                    'source_tables' => ['monitor_temperatures', 'checksheet_ph', 'checksheet_ampere'],
                    'description' => 'Kepatuhan Checksheet Temperature, pH, Ampere terhadap Form 4.2-1D-4 QCPC.',
                ],
                [
                    'key' => 'oee-analytics',
                    'label' => 'OEE Unified Analytics',
                    'pillar' => 'OEE (A×P×Q)',
                    'url' => route('api.v1.epindo.oee-analytics'),
                    'source_tables' => ['all_oee_sources'],
                    'description' => 'Aggregator lengkap OEE Harian, 6-Faktor Performance, Kepatuhan QCPC & Saran Perbaikan.',
                ],
            ],
        ];
    }

    /**
     * 1. Forecast & Jam Kerja API (`laporan_spv` + `isi_laporan_spv`)
     */
    public function forecastAndHours(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $records = [];

        if ($this->canQueryMaster()) {
            try {
                $rows = $this->master()->table('laporan_spv as l')
                    ->join('isi_laporan_spv as i', 'i.id_laporan', '=', 'l.id')
                    ->selectRaw("CASE WHEN UPPER(l.line) = 'PHC1' THEN 'PHC' ELSE UPPER(l.line) END AS line_code")
                    ->selectRaw('ROUND(SUM(COALESCE(i.forecast_total, 0)), 1) AS forecast_dm')
                    ->selectRaw('ROUND(SUM(COALESCE(i.running_target, 0)), 1) AS running_target_dm')
                    ->selectRaw('ROUND(SUM(COALESCE(i.realisasi_target, 0)), 1) AS realisasi_dm')
                    ->selectRaw('ROUND(AVG(CASE WHEN i.dmh_forecast > 0 THEN i.dmh_forecast END), 1) AS forecast_dmh')
                    ->selectRaw('ROUND(AVG(CASE WHEN i.dmh_realisasi > 0 THEN i.dmh_realisasi END), 1) AS realisasi_dmh')
                    ->selectRaw('ROUND(SUM(COALESCE(i.jam_kerja, 0)), 1) AS jam_kerja')
                    ->selectRaw('ROUND(SUM(COALESCE(i.jam_lembur, 0)), 1) AS jam_lembur')
                    ->selectRaw('ROUND(SUM(COALESCE(i.abnormality_waktu, 0)) / 60, 2) AS abnormality_hours')
                    ->where('l.tgl_mulai', '>=', Carbon::create($year, $month, 1)->startOfMonth()->toDateString())
                    ->where('l.tgl_mulai', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth()->toDateString())
                    ->whereIn('l.line', $this->expandMasterLineCodes($lines))
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                if ($rows->isNotEmpty()) {
                    $source = 'epindo_master_live';
                    $localByLine = $this->localMetrics($year, $month, $lines);
                    foreach ($lines as $ln) {
                        $r = $rows->get($ln);
                        $lm = $localByLine->get($ln);
                        $stdJkBulan = round(($lm?->std_jam_kerja_hari ?: 8.0) * 22.0, 1);
                        $jk = (float) ($r->jam_kerja ?? $lm?->jam_kerja_hours ?? 0);
                        $records[] = [
                            'line' => $ln,
                            'forecast_dm' => (float) ($r->forecast_dm ?? $lm?->forecast_dm_total ?? 0),
                            'realisasi_dm' => (float) ($r->realisasi_dm ?? $lm?->realisasi_dm_total ?? 0),
                            'forecast_dmh' => (float) ($r->forecast_dmh ?? $lm?->forecast_dmh ?? 0),
                            'realisasi_dmh' => (float) ($r->realisasi_dmh ?? $lm?->realisasi_dmh ?? 0),
                            'jam_kerja' => $jk,
                            'std_jam_kerja' => $stdJkBulan,
                            'hours_adequacy_pct' => round(min(100.0, ($jk / max(1.0, $stdJkBulan)) * 100.0), 1),
                            'abnormality_hours' => (float) ($r->abnormality_hours ?? $lm?->abnormality_hours ?? 0),
                        ];
                    }
                }
            } catch (Throwable) {
                $records = [];
            }
        }

        if (empty($records)) {
            $local = $this->localMetrics($year, $month, $lines);
            foreach ($lines as $ln) {
                $m = $local->get($ln);
                $stdJk = round(($m?->std_jam_kerja_hari ?: 8.0) * 22.0, 1);
                $jk = (float) ($m?->jam_kerja_hours ?? 176.0);
                $records[] = [
                    'line' => $ln,
                    'forecast_dm' => (float) ($m?->forecast_dm_total ?? 0),
                    'realisasi_dm' => (float) ($m?->realisasi_dm_total ?? 0),
                    'forecast_dmh' => (float) ($m?->forecast_dmh ?? 0),
                    'realisasi_dmh' => (float) ($m?->realisasi_dmh ?? 0),
                    'jam_kerja' => $jk,
                    'std_jam_kerja' => $stdJk,
                    'hours_adequacy_pct' => round(min(100.0, ($jk / max(1.0, $stdJk)) * 100.0), 1),
                    'abnormality_hours' => (float) ($m?->abnormality_hours ?? 0),
                ];
            }
        }

        $col = collect($records);

        return $this->envelope(
            'forecast-hours',
            'Forecast & Jam Kerja (Laporan SPV)',
            'Performance',
            ['laporan_spv', 'isi_laporan_spv'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'total_forecast_dm' => round((float) $col->sum('forecast_dm'), 0),
                'total_jam_kerja' => round((float) $col->sum('jam_kerja'), 1),
                'avg_hours_adequacy_pct' => round((float) $col->avg('hours_adequacy_pct'), 1),
                'total_abnormality_hours' => round((float) $col->sum('abnormality_hours'), 2),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'forecast_dm', 'label' => 'Forecast (DM)', 'format' => 'int'],
                ['key' => 'forecast_dmh', 'label' => 'DMH Forecast', 'format' => 'dec1'],
                ['key' => 'realisasi_dmh', 'label' => 'DMH Realisasi', 'format' => 'dec1'],
                ['key' => 'jam_kerja', 'label' => 'Jam Kerja (j)', 'format' => 'dec1'],
                ['key' => 'std_jam_kerja', 'label' => 'Std Jam Kerja (j)', 'format' => 'dec1'],
                ['key' => 'hours_adequacy_pct', 'label' => 'Kecukupan JK', 'format' => 'pct'],
                ['key' => 'abnormality_hours', 'label' => 'Abnormality (j)', 'format' => 'dec1'],
            ],
            $records
        );
    }

    /**
     * 2. Kedatangan Material Customer API (`laporan_cso` + `incoming_laporan_cso`)
     */
    public function customerIncoming(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $records = [];

        if ($this->canQueryMaster()) {
            try {
                $rows = $this->master()->table('laporan_cso as c')
                    ->join('incoming_laporan_cso as ic', 'ic.id_laporan_cso', '=', 'c.id')
                    ->selectRaw("CASE WHEN UPPER(ic.line) = 'PHC1' THEN 'PHC' ELSE UPPER(ic.line) END AS line_code")
                    ->selectRaw('ROUND(AVG(COALESCE(ic.persentase_pencapaian, 0)), 1) AS incoming_pct')
                    ->selectRaw('ROUND(MAX(COALESCE(ic.target_akumulasi_harian, 0)), 0) AS plan_dm')
                    ->selectRaw('ROUND(MAX(COALESCE(ic.aktual_pencapaian_akumulasi_harian, 0)), 0) AS actual_dm')
                    ->selectRaw('COUNT(*) AS days_cnt')
                    ->selectRaw('SUM(CASE WHEN COALESCE(ic.persentase_pencapaian, 0) < 85 THEN 1 ELSE 0 END) AS slow_days')
                    ->whereYear('c.tgl_laporan', $year)
                    ->whereMonth('c.tgl_laporan', $month)
                    ->whereIn(DB::raw('UPPER(ic.line)'), $this->expandMasterLineCodes($lines))
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                if ($rows->isNotEmpty()) {
                    $source = 'epindo_master_live';
                    foreach ($lines as $ln) {
                        $r = $rows->get($ln);
                        $pct = (float) ($r->incoming_pct ?? 0);
                        $plan = (float) ($r->plan_dm ?? 0);
                        $act = (float) ($r->actual_dm ?? 0);
                        $days = (int) ($r->days_cnt ?? 22);
                        $slow = (int) ($r->slow_days ?? 0);
                        $records[] = $this->formatIncomingRow($ln, $pct, $plan, $act, $days, $slow);
                    }
                }
            } catch (Throwable) {
                $records = [];
            }
        }

        if (empty($records)) {
            $local = $this->localMetrics($year, $month, $lines);
            foreach ($lines as $ln) {
                $m = $local->get($ln);
                $records[] = $this->formatIncomingRow(
                    $ln,
                    (float) ($m?->incoming_achievement_pct ?? 95.0),
                    (float) ($m?->incoming_plan_dm ?? 0),
                    (float) ($m?->incoming_actual_dm ?? 0),
                    (int) ($m?->incoming_days_count ?? 22),
                    (int) ($m?->incoming_slow_days ?? 0)
                );
            }
        }

        $col = collect($records);
        $slowLinesCount = $col->where('starvation_risk', 'Tinggi (Produksi Slow)')->count();

        return $this->envelope(
            'customer-incoming',
            'Kedatangan Material Customer (Laporan CSO)',
            'Performance',
            ['laporan_cso', 'incoming_laporan_cso'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'avg_incoming_pct' => round((float) $col->avg('incoming_pct'), 1),
                'total_plan_dm' => round((float) $col->sum('plan_dm'), 0),
                'total_actual_dm' => round((float) $col->sum('actual_dm'), 0),
                'total_slow_days' => (int) $col->sum('slow_days'),
                'lines_starving_count' => $slowLinesCount,
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'plan_dm', 'label' => 'Plan Incoming (DM)', 'format' => 'int'],
                ['key' => 'actual_dm', 'label' => 'Aktual Customer (DM)', 'format' => 'int'],
                ['key' => 'incoming_pct', 'label' => 'Pencapaian %', 'format' => 'pct'],
                ['key' => 'slow_days_label', 'label' => 'Hari Lambat (<85%)'],
                ['key' => 'starvation_risk', 'label' => 'Status Pasokan Customer'],
            ],
            $records
        );
    }

    /**
     * 3. Kemampuan Produksi & Mesin API (`kapasitas_mesin` + `efesiensi_per_line` + `kapasitas_target_productivity`)
     */
    public function productionCapacity(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);
        $plan = OpacPlan::with('items')->where('year', $year)->first();
        $prodItems = $plan
            ? $plan->items->where('section_code', 'productivity')->whereNotNull('production_line')->keyBy(fn ($i) => strtoupper($i->production_line))
            : collect();

        $capLive = collect();
        $effLive = collect();
        if ($this->canQueryMaster()) {
            try {
                $capLive = $this->master()->table('kapasitas_mesin')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('ROUND(AVG(NULLIF(take_time, 0)), 2) AS take_time')
                    ->selectRaw('ROUND(AVG(NULLIF(dm_hanger, 0)), 1) AS dm_hanger')
                    ->selectRaw('ROUND(AVG(NULLIF(jam_kerja, 0)), 1) AS std_jk_hari')
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                $effLive = $this->master()->table('efesiensi_per_line')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code, MAX(efesiensi) AS eff")
                    ->groupBy('line_code')
                    ->pluck('eff', 'line_code');

                if ($capLive->isNotEmpty()) {
                    $source = 'epindo_master_live';
                }
            } catch (Throwable) {
                $capLive = collect();
            }
        }

        $records = [];
        foreach ($lines as $ln) {
            $m = $local->get($ln);
            $c = $capLive->get($ln);
            $pItem = $prodItems->get($ln);
            $tt = (float) ($c->take_time ?? $m?->take_time_min ?? 5.0);
            $dmHgr = (float) ($c->dm_hanger ?? $m?->dm_per_hanger ?? 100.0);
            $eff = (float) ($effLive[$ln] ?? $m?->capacity_efficiency_pct ?? 95.0);
            $capPerHour = $tt > 0 ? round((60.0 / $tt) * $dmHgr * ($eff / 100.0), 0) : 0.0;
            $prodTarget = $pItem?->targetForMonth($month);
            $prodActual = $pItem?->actualForMonth($month);
            $perfPct = ($prodTarget && $prodTarget > 0 && $prodActual !== null)
                ? round(min(100.0, ($prodActual / $prodTarget) * 100.0), 1)
                : 85.0;

            $records[] = [
                'line' => $ln,
                'take_time_min' => $tt,
                'dm_per_hanger' => $dmHgr,
                'efficiency_pct' => $eff,
                'capacity_dm_per_hour' => $capPerHour,
                'opac_prod_target' => $prodTarget,
                'opac_prod_actual' => $prodActual,
                'performance_pct' => $perfPct,
            ];
        }

        $col = collect($records);

        return $this->envelope(
            'production-capacity',
            'Kemampuan Produksi & Kapasitas Mesin',
            'Performance',
            ['kapasitas_mesin', 'efesiensi_per_line', 'kapasitas_target_productivity'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'total_cap_dm_per_hour' => round((float) $col->sum('capacity_dm_per_hour'), 0),
                'avg_efficiency_pct' => round((float) $col->avg('efficiency_pct'), 1),
                'avg_take_time_min' => round((float) $col->avg('take_time_min'), 2),
                'avg_performance_pct' => round((float) $col->avg('performance_pct'), 1),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'take_time_min', 'label' => 'Take-Time (mnt)', 'format' => 'dec2'],
                ['key' => 'dm_per_hanger', 'label' => 'DM / Hanger', 'format' => 'dec1'],
                ['key' => 'efficiency_pct', 'label' => 'Efisiensi Std', 'format' => 'pct'],
                ['key' => 'capacity_dm_per_hour', 'label' => 'Kapasitas (DM/j)', 'format' => 'int'],
                ['key' => 'opac_prod_actual', 'label' => 'Aktual DM2/MH', 'format' => 'dec1'],
                ['key' => 'opac_prod_target', 'label' => 'Target DM2/MH', 'format' => 'dec1'],
                ['key' => 'performance_pct', 'label' => 'Perf OPAC %', 'format' => 'pct'],
            ],
            $records
        );
    }

    /**
     * 4. Ketersediaan Jig terhadap Part API (`tipe_jig` + `rincian_tipe_jig` + `item_tipe_jig` + `repair_jig`)
     */
    public function jigAvailability(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);
        $jigLive = collect();
        $repLive = collect();

        if ($this->canQueryMaster()) {
            try {
                $jigLive = $this->master()->table('tipe_jig as tj')
                    ->leftJoin('rincian_tipe_jig as rtj', fn ($j) => $j->on('rtj.id_tipe_jig', '=', 'tj.id')->whereNull('rtj.deleted_at'))
                    ->leftJoin('item_tipe_jig as itj', 'itj.id_tipe_jig', '=', 'tj.id')
                    ->selectRaw("CASE WHEN UPPER(tj.line) = 'PHC1' THEN 'PHC' ELSE UPPER(tj.line) END AS line_code")
                    ->selectRaw('COUNT(DISTINCT rtj.id) AS total_units')
                    ->selectRaw("COUNT(DISTINCT CASE WHEN LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%repair%' AND LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%rusak%' AND LOWER(COALESCE(rtj.keterangan,'')) NOT LIKE '%riject%' THEN rtj.id END) AS ready_units")
                    ->selectRaw('COUNT(DISTINCT itj.part_id) AS mapped_parts')
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                $repLive = $this->master()->table('repair_jig as rj')
                    ->join('tipe_jig as tj', 'tj.id', '=', 'rj.id_tipe_jig')
                    ->selectRaw("CASE WHEN UPPER(tj.line) = 'PHC1' THEN 'PHC' ELSE UPPER(tj.line) END AS line_code, COUNT(*) AS cnt")
                    ->whereYear(DB::raw('COALESCE(rj.tgl_riject, rj.created_at)'), $year)
                    ->groupBy('line_code')
                    ->pluck('cnt', 'line_code');

                if ($jigLive->isNotEmpty()) {
                    $source = 'epindo_master_live';
                }
            } catch (Throwable) {
                $jigLive = collect();
            }
        }

        $records = [];
        foreach ($lines as $ln) {
            $m = $local->get($ln);
            $j = $jigLive->get($ln);
            $tot = (int) ($j->total_units ?? $m?->jig_total_units ?? 0);
            $rdy = (int) ($j->ready_units ?? $m?->jig_ready_units ?? 0);
            $notRdy = max(0, $tot - $rdy);
            $parts = (int) ($j->mapped_parts ?? $m?->parts_mapped_jig ?? 0);
            $rep = (int) ($repLive[$ln] ?? $m?->jig_repair_cases ?? 0);
            $readyPct = $tot > 0 ? round(($rdy / $tot) * 100.0, 1) : 100.0;
            $ratio = $parts > 0 ? round($rdy / $parts, 1) : 0.0;

            $records[] = [
                'line' => $ln,
                'jig_total' => $tot,
                'jig_ready' => $rdy,
                'jig_not_ready' => $notRdy,
                'ready_pct' => $readyPct,
                'parts_mapped' => $parts,
                'jig_per_part' => $ratio,
                'repair_cases_year' => $rep,
            ];
        }

        $col = collect($records);

        return $this->envelope(
            'jig-availability',
            'Ketersediaan Jig terhadap Part',
            'Performance',
            ['tipe_jig', 'rincian_tipe_jig', 'item_tipe_jig', 'repair_jig'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'total_jig_units' => (int) $col->sum('jig_total'),
                'total_jig_ready' => (int) $col->sum('jig_ready'),
                'total_jig_not_ready' => (int) $col->sum('jig_not_ready'),
                'total_parts_mapped' => (int) $col->sum('parts_mapped'),
                'total_repair_cases' => (int) $col->sum('repair_cases_year'),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'jig_total', 'label' => 'Total Jig', 'format' => 'int'],
                ['key' => 'jig_ready', 'label' => 'Jig Ready', 'format' => 'int'],
                ['key' => 'jig_not_ready', 'label' => 'Belum Ready', 'format' => 'int'],
                ['key' => 'ready_pct', 'label' => 'Kesiapan %', 'format' => 'pct'],
                ['key' => 'parts_mapped', 'label' => 'Part Aktif', 'format' => 'int'],
                ['key' => 'jig_per_part', 'label' => 'Rasio Jig/Part', 'format' => 'dec1'],
                ['key' => 'repair_cases_year', 'label' => 'Kasus Repair/Thn', 'format' => 'int'],
            ],
            $records
        );
    }

    /**
     * 5. Kehadiran Manpower API (`kapasitas_man_power` + `isi_laporan_spv` + `karyawan_all`)
     */
    public function manpower(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);
        $plan = OpacPlan::where('year', $year)->first();
        $headcount = (int) ($plan?->active_headcount ?: 292);

        $mpStdLive = collect();
        $mpActLive = collect();
        if ($this->canQueryMaster()) {
            try {
                $mpStdLive = $this->master()->table('kapasitas_man_power')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('ROUND(AVG(COALESCE(ka_line,0)+COALESCE(engineering,0)+COALESCE(leader,0)+COALESCE(inspeksi_buffing,0)+COALESCE(racking,0)+COALESCE(hoist,0)+COALESCE(loading,0)+COALESCE(inspeksi_packing,0)+COALESCE(packing,0)), 1) AS std_mp')
                    ->groupBy('line_code')
                    ->pluck('std_mp', 'line_code');

                $mpActLive = $this->master()->table('laporan_spv as l')
                    ->join('isi_laporan_spv as i', 'i.id_laporan', '=', 'l.id')
                    ->selectRaw("CASE WHEN UPPER(l.line) = 'PHC1' THEN 'PHC' ELSE UPPER(l.line) END AS line_code")
                    ->selectRaw('ROUND(AVG(NULLIF(i.mp, 0)), 1) AS avg_mp')
                    ->whereYear('l.tgl_mulai', $year)
                    ->whereMonth('l.tgl_mulai', $month)
                    ->groupBy('line_code')
                    ->pluck('avg_mp', 'line_code');

                if ($mpStdLive->isNotEmpty()) {
                    $source = 'epindo_master_live';
                }
            } catch (Throwable) {
                $mpStdLive = collect();
            }
        }

        $records = [];
        foreach ($lines as $ln) {
            $m = $local->get($ln);
            $std = (float) ($mpStdLive[$ln] ?? $m?->mp_standard ?? 10.0);
            $act = (float) ($mpActLive[$ln] ?? $m?->mp_actual_avg ?? 10.0);
            $diff = round($act - $std, 1);
            $ratio = round(($act / max(1.0, $std)) * 100.0, 1);

            $records[] = [
                'line' => $ln,
                'mp_standard' => $std,
                'mp_actual_avg' => $act,
                'mp_diff' => $diff,
                'attendance_ratio_pct' => $ratio,
                'status_label' => $diff < -0.5 ? 'Kurang '.abs($diff).' MP/shift' : 'Terpenuhi',
            ];
        }

        $col = collect($records);

        return $this->envelope(
            'manpower',
            'Kehadiran Manpower vs Standar',
            'Performance',
            ['kapasitas_man_power', 'isi_laporan_spv', 'karyawan_all'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'active_headcount' => $headcount,
                'total_mp_standard' => round((float) $col->sum('mp_standard'), 1),
                'total_mp_actual' => round((float) $col->sum('mp_actual_avg'), 1),
                'avg_attendance_pct' => round((float) $col->avg('attendance_ratio_pct'), 1),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'mp_standard', 'label' => 'MP Standar', 'format' => 'dec1'],
                ['key' => 'mp_actual_avg', 'label' => 'MP Aktual', 'format' => 'dec1'],
                ['key' => 'mp_diff', 'label' => 'Selisih (+/-)', 'format' => 'dec1'],
                ['key' => 'attendance_ratio_pct', 'label' => 'Rasio Hadir %', 'format' => 'pct'],
                ['key' => 'status_label', 'label' => 'Status'],
            ],
            $records
        );
    }

    /**
     * 6. Maintenance & Downtime SPP API (`mtc_mesin` + `listmesin_mtc` + lokal `repair_orders`)
     */
    public function maintenanceDowntime(int $year, int $month, string $line = 'ALL', ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);
        $ordersQuery = RepairOrder::with(['jobs', 'reschedules'])
            ->whereIn(DB::raw('UPPER(dari_line)'), $lines);

        if ($dateFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $ordersQuery->whereDate('tanggal_request', '>=', $dateFrom);
        }
        if ($dateTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $ordersQuery->whereDate('tanggal_request', '<=', $dateTo);
        }
        $orders = $ordersQuery->orderByDesc('tanggal_request')->get();
        $today = Carbon::now()->startOfDay();

        $mtcLive = collect();
        if ($this->canQueryMaster()) {
            try {
                $mtcLive = $this->master()->table('mtc_mesin as m')
                    ->leftJoin('listmesin_mtc as lm', 'lm.id', '=', 'm.id_mesin')
                    ->selectRaw("CASE WHEN UPPER(lm.line) = 'PHC1' THEN 'PHC' ELSE UPPER(lm.line) END AS line_code")
                    ->selectRaw("SUM(CASE WHEN m.tipe = 'Repair' THEN 1 ELSE 0 END) AS repair_cases")
                    ->selectRaw("SUM(CASE WHEN m.tipe = 'Stop Line' THEN 1 ELSE 0 END) AS stopline_cases")
                    ->whereYear('m.tgl', $year)
                    ->whereMonth('m.tgl', $month)
                    ->whereNotNull('lm.line')
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                if ($mtcLive->isNotEmpty()) {
                    $source = 'epindo_master_live';
                }
            } catch (Throwable) {
                $mtcLive = collect();
            }
        }

        $records = [];
        foreach ($lines as $ln) {
            $m = $local->get($ln);
            $ml = $mtcLive->get($ln);
            $lnOrders = $orders->filter(fn (RepairOrder $o) => strtoupper($o->dari_line) === $ln);
            $overdue = $lnOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed && $o->effective_commitment_date && $o->effective_commitment_date->lt($today))->count();
            $sppDown = round((float) $lnOrders->sum(fn (RepairOrder $o) => $o->effectiveOeeDowntimeHours()), 2);
            $abnDown = (float) ($m?->abnormality_hours ?? 0);
            $planned = (float) ($m?->jam_kerja_hours ?: 176.0);
            $totDown = round($abnDown + $sppDown, 2);
            $avail = round(max(0.0, min(100.0, (($planned - $totDown) / max(1.0, $planned)) * 100.0)), 1);

            $records[] = [
                'line' => $ln,
                'planned_hours' => $planned,
                'abnormality_hours' => $abnDown,
                'spp_downtime_hours' => $sppDown,
                'total_downtime_hours' => $totDown,
                'spp_total' => $lnOrders->count(),
                'spp_overdue' => $overdue,
                'mtc_cases' => (int) (($ml->repair_cases ?? $m?->mtc_repair_cases ?? 0) + ($ml->stopline_cases ?? $m?->mtc_stopline_cases ?? 0)),
                'availability_pct' => $avail,
            ];
        }

        $col = collect($records);

        return $this->envelope(
            'maintenance-downtime',
            'Maintenance Mesin & Downtime SPP',
            'Availability',
            ['mtc_mesin', 'listmesin_mtc', 'repair_orders'],
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line), 'date_from' => $dateFrom, 'date_to' => $dateTo],
            [
                'avg_availability_pct' => round((float) $col->avg('availability_pct'), 1),
                'total_downtime_hours' => round((float) $col->sum('total_downtime_hours'), 2),
                'total_spp_orders' => (int) $col->sum('spp_total'),
                'total_spp_overdue' => (int) $col->sum('spp_overdue'),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'planned_hours', 'label' => 'Jam Kerja (j)', 'format' => 'dec1'],
                ['key' => 'abnormality_hours', 'label' => 'Abnormality (j)', 'format' => 'dec1'],
                ['key' => 'spp_downtime_hours', 'label' => 'Downtime SPP (j)', 'format' => 'dec1'],
                ['key' => 'spp_total', 'label' => 'Total SPP', 'format' => 'int'],
                ['key' => 'spp_overdue', 'label' => 'SPP Overdue', 'format' => 'int'],
                ['key' => 'availability_pct', 'label' => 'Availability %', 'format' => 'pct'],
            ],
            $records
        );
    }

    /**
     * 7. Kualitas NG Internal API (`inspeksi_*` + `kapasitas_target_ng`)
     */
    public function qualityNg(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $plan = OpacPlan::with('items')->where('year', $year)->first();
        $ngItems = $plan
            ? $plan->items->where('section_code', 'ng_internal')->whereNotNull('production_line')->keyBy(fn ($i) => strtoupper($i->production_line))
            : collect();

        $liveNg = [];
        if ($this->canQueryMaster()) {
            try {
                foreach ($lines as $ln) {
                    $tbl = $this->inspeksiTables()[$ln] ?? null;
                    if (! $tbl) {
                        continue;
                    }
                    $r = $this->master()->table($tbl)
                        ->selectRaw('ROUND(SUM(COALESCE(dm_ok, 0)), 0) AS dm_ok')
                        ->selectRaw('ROUND(SUM(COALESCE(dm_ng, 0)), 0) AS dm_ng')
                        ->selectRaw('ROUND(SUM(COALESCE(dm_ng, 0)) / NULLIF(SUM(COALESCE(dm_ok, 0) + COALESCE(dm_ng, 0)), 0) * 100, 2) AS ng_pct')
                        ->whereYear('created_at', $year)
                        ->whereMonth('created_at', $month)
                        ->first();
                    if ($r && $r->ng_pct !== null) {
                        $liveNg[$ln] = $r;
                        $source = 'epindo_master_live';
                    }
                }
            } catch (Throwable) {
                $liveNg = [];
            }
        }

        $records = [];
        foreach ($lines as $ln) {
            $nItem = $ngItems->get($ln);
            $tgt = $nItem?->targetForMonth($month);
            $act = isset($liveNg[$ln]) ? (float) $liveNg[$ln]->ng_pct : $nItem?->actualForMonth($month);
            $qual = $act !== null ? round(max(0.0, min(100.0, 100.0 - $act)), 2) : 99.0;
            $gap = ($act !== null && $tgt !== null) ? round($act - $tgt, 2) : 0.0;

            $records[] = [
                'line' => $ln,
                'ng_target_pct' => $tgt,
                'ng_actual_pct' => $act,
                'ng_gap_pct' => $gap,
                'quality_oee_pct' => $qual,
                'dm_ok' => isset($liveNg[$ln]) ? (float) $liveNg[$ln]->dm_ok : null,
                'dm_ng' => isset($liveNg[$ln]) ? (float) $liveNg[$ln]->dm_ng : null,
                'status_label' => ($gap > 0) ? 'Melebihi Target (+'.$gap.'%)' : 'Sesuai Target OPAC',
            ];
        }

        $col = collect($records);

        return $this->envelope(
            'quality-ng',
            'Inspeksi Kualitas & NG Internal (OPAC)',
            'Quality',
            array_merge(array_values($this->inspeksiTables()), ['kapasitas_target_ng']),
            $source,
            ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
            [
                'avg_quality_oee_pct' => round((float) $col->avg('quality_oee_pct'), 2),
                'avg_ng_actual_pct' => round((float) $col->avg('ng_actual_pct'), 2),
                'lines_over_target' => $col->filter(fn ($r) => $r['ng_gap_pct'] > 0)->count(),
            ],
            [
                ['key' => 'line', 'label' => 'Line'],
                ['key' => 'ng_target_pct', 'label' => 'Target NG %', 'format' => 'pct2'],
                ['key' => 'ng_actual_pct', 'label' => 'Aktual NG %', 'format' => 'pct2'],
                ['key' => 'ng_gap_pct', 'label' => 'Selisih (+/-)', 'format' => 'dec2'],
                ['key' => 'quality_oee_pct', 'label' => 'Quality OEE %', 'format' => 'pct2'],
                ['key' => 'status_label', 'label' => 'Status Target'],
            ],
            $records
        );
    }

    /**
     * 8. QCPC Konsentrasi Chemical & Analisa Lab API (`hasil_analisa` + `item_hasil_analisa` + `analisa_dan_proses`)
     */
    public function qcpcChemical(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);
        $records = [];
        $oosItems = [];

        if ($this->canQueryMaster()) {
            try {
                $rows = $this->master()->table('item_hasil_analisa as i')
                    ->join('hasil_analisa as h', 'h.id', '=', 'i.id_hasil_analisa')
                    ->selectRaw("CASE WHEN UPPER(COALESCE(h.line, i.line)) = 'PHC1' THEN 'PHC' ELSE UPPER(COALESCE(h.line, i.line)) END AS line_code")
                    ->selectRaw('COUNT(*) AS total_checks')
                    ->selectRaw('SUM(CASE WHEN i.hasil_analisa BETWEEN i.std_min AND i.std_max THEN 1 ELSE 0 END) AS ok_checks')
                    ->whereYear('h.tgl', $year)
                    ->whereMonth('h.tgl', $month)
                    ->whereRaw("LOWER(COALESCE(i.chemical,'')) NOT LIKE '%ph%'")
                    ->whereNotNull('i.hasil_analisa')
                    ->whereNotNull('i.std_min')
                    ->where('i.std_max', '>', 0)
                    ->whereIn(DB::raw('UPPER(COALESCE(h.line, i.line))'), $this->expandMasterLineCodes($lines))
                    ->groupBy('line_code')
                    ->get()
                    ->keyBy('line_code');

                if ($rows->isNotEmpty()) {
                    $source = 'epindo_master_live';
                    foreach ($lines as $ln) {
                        $r = $rows->get($ln);
                        $tot = (int) ($r->total_checks ?? 0);
                        $ok = (int) ($r->ok_checks ?? 0);
                        $oos = max(0, $tot - $ok);
                        $pct = $tot > 0 ? round(($ok / $tot) * 100.0, 1) : 100.0;
                        $records[] = [
                            'line' => $ln,
                            'chem_checks' => $tot,
                            'chem_ok' => $ok,
                            'chem_oos' => $oos,
                            'compliance_pct' => $pct,
                            'status' => $pct >= 92 ? 'Baik' : ($pct >= 80 ? 'Waspada' : 'Kritis'),
                        ];
                    }

                    $liveOos = $this->master()->table('item_hasil_analisa as i')
                        ->join('hasil_analisa as h', 'h.id', '=', 'i.id_hasil_analisa')
                        ->selectRaw("CASE WHEN UPPER(COALESCE(h.line, i.line)) = 'PHC1' THEN 'PHC' ELSE UPPER(COALESCE(h.line, i.line)) END AS line_code")
                        ->selectRaw('i.chemical, COALESCE(i.satuan, "") AS satuan')
                        ->selectRaw('ROUND(AVG(i.std_min), 2) AS smin, ROUND(AVG(i.std_max), 2) AS smax')
                        ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN i.hasil_analisa < i.std_min OR i.hasil_analisa > i.std_max THEN 1 ELSE 0 END) AS oos, ROUND(AVG(i.hasil_analisa), 2) AS avg_val')
                        ->whereYear('h.tgl', $year)
                        ->whereMonth('h.tgl', $month)
                        ->whereRaw("LOWER(COALESCE(i.chemical,'')) NOT LIKE '%ph%'")
                        ->whereNotNull('i.hasil_analisa')
                        ->whereNotNull('i.std_min')
                        ->where('i.std_max', '>', 0)
                        ->whereIn(DB::raw('UPPER(COALESCE(h.line, i.line))'), $this->expandMasterLineCodes($lines))
                        ->groupBy('line_code', 'i.chemical', 'i.satuan')
                        ->havingRaw('oos > 0')
                        ->orderByDesc('oos')
                        ->limit(15)
                        ->get();

                    foreach ($liveOos as $lo) {
                        $oosItems[] = [
                            'line' => $lo->line_code,
                            'parameter' => $lo->chemical,
                            'standard' => "{$lo->smin} - {$lo->smax} {$lo->satuan}",
                            'actual' => "Avg {$lo->avg_val} {$lo->satuan}",
                            'oos' => (int) $lo->oos,
                            'total' => (int) $lo->total,
                        ];
                    }
                }
            } catch (Throwable) {
                $records = [];
            }
        }

        if (empty($records)) {
            foreach ($lines as $ln) {
                $m = $local->get($ln);
                $tot = (int) ($m?->qcpc_chem_checks ?? 0);
                $ok = (int) ($m?->qcpc_chem_ok ?? 0);
                $oos = max(0, $tot - $ok);
                $pct = (float) ($m?->qcpc_chem_pct ?? 95.0);
                $records[] = [
                    'line' => $ln,
                    'chem_checks' => $tot,
                    'chem_ok' => $ok,
                    'chem_oos' => $oos,
                    'compliance_pct' => $pct,
                    'status' => $pct >= 92 ? 'Baik' : ($pct >= 80 ? 'Waspada' : 'Kritis'),
                ];
                foreach (($m?->qcpc_top_violations ?? []) as $v) {
                    if (($v['category'] ?? '') === 'Chemical') {
                        $oosItems[] = array_merge(['line' => $ln], $v);
                    }
                }
            }
        }

        $col = collect($records);
        $totChecks = (int) $col->sum('chem_checks');
        $totOk = (int) $col->sum('chem_ok');

        return array_merge(
            $this->envelope(
                'qcpc-chemical',
                'QCPC Konsentrasi Chemical (Hasil Analisa Lab)',
                'Quality',
                ['hasil_analisa', 'item_hasil_analisa', 'analisa_dan_proses'],
                $source,
                ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
                [
                    'total_checks' => $totChecks,
                    'total_ok' => $totOk,
                    'total_oos' => max(0, $totChecks - $totOk),
                    'compliance_pct' => $totChecks > 0 ? round(($totOk / $totChecks) * 100.0, 1) : round((float) $col->avg('compliance_pct'), 1),
                ],
                [
                    ['key' => 'line', 'label' => 'Line'],
                    ['key' => 'chem_checks', 'label' => 'Total Titrasi', 'format' => 'int'],
                    ['key' => 'chem_ok', 'label' => 'Sesuai QCPC', 'format' => 'int'],
                    ['key' => 'chem_oos', 'label' => 'Out-of-Spec', 'format' => 'int'],
                    ['key' => 'compliance_pct', 'label' => 'Kepatuhan %', 'format' => 'pct'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                $records
            ),
            ['violations' => $oosItems]
        );
    }

    /**
     * 9. QCPC Temperature, pH & Ampere Checksheet API (`monitor_temperatures` + `checksheet_ph` + `checksheet_ampere`)
     */
    public function qcpcParameters(int $year, int $month, string $line = 'ALL'): array
    {
        $lines = $this->scopedLines($line);
        $source = 'local_synced';
        $local = $this->localMetrics($year, $month, $lines);

        $tempLive = collect();
        $phLive = collect();
        $ampLive = collect();

        if ($this->canQueryMaster()) {
            try {
                $tempLive = $this->master()->table('monitor_temperatures')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('COUNT(*) AS tot, SUM(CASE WHEN temperature BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)->whereMonth('shift', $month)
                    ->whereNull('deleted_at')->whereNotNull('std_min')->where('std_max', '>', 0)
                    ->groupBy('line_code')->get()->keyBy('line_code');

                $phLive = $this->master()->table('checksheet_ph')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('COUNT(*) AS tot, SUM(CASE WHEN pH BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)->whereMonth('shift', $month)
                    ->whereNull('deleted_at')->whereNotNull('std_min')->where('std_max', '>', 0)
                    ->groupBy('line_code')->get()->keyBy('line_code');

                $ampLive = $this->master()->table('checksheet_ampere')
                    ->selectRaw("CASE WHEN UPPER(line) = 'PHC1' THEN 'PHC' ELSE UPPER(line) END AS line_code")
                    ->selectRaw('COUNT(*) AS tot, SUM(CASE WHEN ampere BETWEEN std_min AND std_max THEN 1 ELSE 0 END) AS ok_cnt')
                    ->whereYear('shift', $year)->whereMonth('shift', $month)
                    ->whereNull('deleted_at')->whereNotNull('std_min')->where('std_max', '>', 0)
                    ->groupBy('line_code')->get()->keyBy('line_code');

                if ($tempLive->isNotEmpty() || $phLive->isNotEmpty() || $ampLive->isNotEmpty()) {
                    $source = 'epindo_master_live';
                }
            } catch (Throwable) {
                $tempLive = collect();
            }
        }

        $records = [];
        $violations = [];
        foreach ($lines as $ln) {
            $m = $local->get($ln);
            $tTot = (int) ($tempLive->get($ln)->tot ?? $m?->qcpc_temp_checks ?? 0);
            $tOk = (int) ($tempLive->get($ln)->ok_cnt ?? $m?->qcpc_temp_ok ?? 0);
            $tPct = $tTot > 0 ? round(($tOk / $tTot) * 100.0, 1) : (float) ($m?->qcpc_temp_pct ?? 95.0);

            $pTot = (int) ($phLive->get($ln)->tot ?? $m?->qcpc_ph_checks ?? 0);
            $pOk = (int) ($phLive->get($ln)->ok_cnt ?? $m?->qcpc_ph_ok ?? 0);
            $pPct = $pTot > 0 ? round(($pOk / $pTot) * 100.0, 1) : (float) ($m?->qcpc_ph_pct ?? 95.0);

            $aTot = (int) ($ampLive->get($ln)->tot ?? $m?->qcpc_amp_checks ?? 0);
            $aOk = (int) ($ampLive->get($ln)->ok_cnt ?? $m?->qcpc_amp_ok ?? 0);
            $aPct = $aTot > 0 ? round(($aOk / $aTot) * 100.0, 1) : (float) ($m?->qcpc_amp_pct ?? 96.0);

            $records[] = [
                'line' => $ln,
                'ph_pct' => $pPct,
                'ph_oos' => max(0, $pTot - $pOk),
                'temp_pct' => $tPct,
                'temp_oos' => max(0, $tTot - $tOk),
                'amp_pct' => $aPct,
                'amp_oos' => max(0, $aTot - $aOk),
                'overall_qcpc_pct' => (float) ($m?->qcpc_overall_pct ?? round(($pPct + $tPct + $aPct) / 3, 1)),
            ];

            foreach (($m?->qcpc_top_violations ?? []) as $v) {
                if (in_array($v['category'] ?? '', ['pH', 'Temperature', 'Ampere'], true)) {
                    $violations[] = array_merge(['line' => $ln], $v);
                }
            }
        }

        $col = collect($records);

        return array_merge(
            $this->envelope(
                'qcpc-parameters',
                'QCPC Temperature, pH & Ampere Checksheet (Form 4.2-1D-4)',
                'Quality',
                ['monitor_temperatures', 'checksheet_ph', 'checksheet_ampere'],
                $source,
                ['year' => $year, 'month' => $month, 'line' => $this->normalizeFilter($line)],
                [
                    'avg_ph_pct' => round((float) $col->avg('ph_pct'), 1),
                    'avg_temp_pct' => round((float) $col->avg('temp_pct'), 1),
                    'avg_amp_pct' => round((float) $col->avg('amp_pct'), 1),
                    'total_param_oos' => (int) ($col->sum('ph_oos') + $col->sum('temp_oos') + $col->sum('amp_oos')),
                ],
                [
                    ['key' => 'line', 'label' => 'Line'],
                    ['key' => 'ph_pct', 'label' => 'Kepatuhan pH %', 'format' => 'pct'],
                    ['key' => 'ph_oos', 'label' => 'pH OOS', 'format' => 'int'],
                    ['key' => 'temp_pct', 'label' => 'Kepatuhan Temp %', 'format' => 'pct'],
                    ['key' => 'temp_oos', 'label' => 'Temp OOS', 'format' => 'int'],
                    ['key' => 'amp_pct', 'label' => 'Kepatuhan Ampere %', 'format' => 'pct'],
                    ['key' => 'overall_qcpc_pct', 'label' => 'QCPC Total %', 'format' => 'pct'],
                ],
                $records
            ),
            ['violations' => $violations]
        );
    }

    /**
     * 10. Unified OEE Analytics Aggregator API (consumes all synchronized/live metrics)
     */
    public function oeeAnalytics(
        ?int $year = null,
        ?int $month = null,
        string $line = 'ALL',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?Carbon $referenceDate = null
    ): array {
        $oee = $this->oeeCalculator->calculate(
            year: $year,
            month: $month,
            lineFilter: $line,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            referenceDate: $referenceDate
        );

        return [
            'ok' => true,
            'endpoint' => 'oee-analytics',
            'data_source' => $this->canQueryMaster() ? 'epindo_master_live' : 'local_synced',
            'generated_at' => now()->toIso8601String(),
            'api_endpoints' => $this->catalog()['endpoints'],
            'oee' => $oee,
        ];
    }

    private function formatIncomingRow(string $line, float $pct, float $plan, float $act, int $days, int $slow): array
    {
        $slowRatio = ($slow / max(1, $days)) * 100.0;
        $risk = ($pct < 90.0 || $slowRatio >= 35.0)
            ? 'Tinggi (Produksi Slow)'
            : (($pct < 95.0 || $slowRatio >= 20.0) ? 'Waspada' : 'Lancar');

        return [
            'line' => $line,
            'plan_dm' => $plan,
            'actual_dm' => $act,
            'incoming_pct' => $pct,
            'days_count' => $days,
            'slow_days' => $slow,
            'slow_days_label' => "{$slow}/{$days} hr",
            'starvation_risk' => $risk,
        ];
    }

    private function envelope(
        string $endpoint,
        string $title,
        string $pillar,
        array $sourceTables,
        string $dataSource,
        array $filters,
        array $summary,
        array $columns,
        array $records
    ): array {
        return [
            'ok' => true,
            'endpoint' => $endpoint,
            'title' => $title,
            'pillar' => $pillar,
            'source_tables' => $sourceTables,
            'data_source' => $dataSource,
            'filters' => $filters,
            'generated_at' => now()->toIso8601String(),
            'summary' => $summary,
            'columns' => $columns,
            'records' => $records,
        ];
    }

    private function canQueryMaster(): bool
    {
        if ($this->masterAvailable !== null) {
            return $this->masterAvailable;
        }

        // Status lintas request: bila master mati, jangan menunggu timeout lagi.
        $cached = Cache::get('epindo_master.available');

        if ($cached !== null) {
            return $this->masterAvailable = (bool) $cached;
        }

        if (! (bool) env('EPINDO_MASTER_ENABLED', true)
            || empty(config('database.connections.epindo_master.host'))
            || empty(config('database.connections.epindo_master.database'))
            || empty(config('database.connections.epindo_master.username'))) {
            return $this->masterAvailable = false;
        }

        try {
            $this->master()->getPdo();
            Cache::put('epindo_master.available', true, 60);

            return $this->masterAvailable = true;
        } catch (Throwable) {
            Cache::put('epindo_master.available', false, 60);

            return $this->masterAvailable = false;
        }
    }

    private function master(): ConnectionInterface
    {
        return DB::connection('epindo_master');
    }

    private function localMetrics(int $year, int $month, array $lines): Collection
    {
        return MasterLineMetric::where('year', $year)
            ->where('month', $month)
            ->whereIn('line', $lines)
            ->get()
            ->keyBy(fn ($m) => strtoupper($m->line));
    }

    private function normalizeFilter(string $line): string
    {
        $u = ProductionLine::normalizeErpCode($line ?: 'ALL') ?? 'ALL';

        return in_array($u, OeeCalculatorService::STANDARD_LINES, true) ? $u : 'ALL';
    }

    /**
     * @return list<string>
     */
    private function scopedLines(string $line): array
    {
        $norm = $this->normalizeFilter($line);

        return $norm === 'ALL' ? OeeCalculatorService::STANDARD_LINES : [$norm];
    }

    /**
     * Expand kode line kanonik ke seluruh alias database induk,
     * mis. `PHC` -> `['PHC', 'PHC1']` untuk query MySQL master.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function expandMasterLineCodes(array $lines): array
    {
        $expanded = [];

        foreach ($lines as $line) {
            $expanded[] = $line;
            $config = config('epindo.lines.'.$line, []);
            $aliases = array_merge(
                [$config['erp_code'] ?? $line],
                $config['aliases'] ?? [],
            );

            foreach ($aliases as $alias) {
                $expanded[] = strtoupper(trim((string) $alias));
            }
        }

        return array_values(array_unique(array_filter($expanded)));
    }
}
