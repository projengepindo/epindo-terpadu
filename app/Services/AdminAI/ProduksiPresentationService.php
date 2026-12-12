<?php

namespace App\Services\AdminAI;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Membuat deck PowerPoint (PPTX) laporan produksi dari data lokal EPINDO:
 * output per line, NG/rework, produktivitas, QCPC, manpower, dan tindak lanjut.
 *
 * Render PPTX dilakukan oleh skrip Python (python-pptx) agar hasilnya rapi
 * dan bisa diedit kembali di PowerPoint.
 */
class ProduksiPresentationService
{
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * @return array{ok:bool,filename?:string,url?:string,path?:string,data?:array,message?:string}
     */
    public function generate(int $year, int $month): array
    {
        try {
            $data = $this->buildData($year, $month);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Gagal membaca data produksi: ' . $e->getMessage(),
            ];
        }

        $dir = Storage::disk('local')->path('presentasi');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $slug = 'Laporan_Produksi_NG_Performa_' . $year . '_' . sprintf('%02d', $month);
        $jsonPath = $dir . DIRECTORY_SEPARATOR . $slug . '.json';
        $pptxPath = $dir . DIRECTORY_SEPARATOR . $slug . '.pptx';

        file_put_contents($jsonPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $script = base_path('scripts/generate_produksi_ppt.py');
        if (!is_file($script)) {
            return [
                'ok' => false,
                'message' => 'Skrip generator PPT tidak ditemukan: ' . $script,
            ];
        }

        $python = PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
        $cmd = $python
            . ' ' . escapeshellarg($script)
            . ' ' . escapeshellarg($jsonPath)
            . ' ' . escapeshellarg($pptxPath)
            . ' 2>&1';

        set_time_limit(180);
        $output = shell_exec($cmd);

        if (!is_file($pptxPath) || filesize($pptxPath) < 1000) {
            return [
                'ok' => false,
                'message' => 'Generator PPT gagal dijalankan. ' . trim((string) $output),
            ];
        }

        return [
            'ok' => true,
            'filename' => basename($pptxPath),
            'url' => route('admin-ai.presentasi.download', ['file' => basename($pptxPath)]),
            'path' => $pptxPath,
            'data' => $data,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildData(int $year, int $month): array
    {
        $kpi = [];
        $rows = DB::table('kpi_actuals as a')
            ->join('kpis as k', 'k.id', '=', 'a.kpi_id')
            ->join('kpi_periods as p', 'p.id', '=', 'a.kpi_period_id')
            ->leftJoin('kpi_targets as t', function ($join) {
                $join->on('t.kpi_id', '=', 'a.kpi_id')
                    ->on('t.kpi_period_id', '=', 'a.kpi_period_id');
            })
            ->where('p.year', $year)
            ->where('p.month', $month)
            ->select('k.code', 'k.name', 'k.unit', 'a.actual_value', 't.target_value')
            ->get();

        foreach ($rows as $r) {
            $kpi[$r->code] = [
                'actual' => (float) $r->actual_value,
                'target' => $r->target_value === null ? null : (float) $r->target_value,
                'unit' => (string) $r->unit,
                'name' => (string) $r->name,
            ];
        }

        $lineCodes = DB::table('production_lines')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->pluck('code')
            ->all();

        $metricRows = DB::table('master_line_metrics')
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('line')
            ->get()
            ->keyBy('line');

        if (empty($lineCodes)) {
            $lineCodes = $metricRows->keys()->all();
        }

        $lines = [];
        foreach ($lineCodes as $code) {
            $m = $metricRows->get($code);
            if (!$m) {
                continue;
            }

            $kp = $kpi['PRD-' . $code] ?? null;

            $lines[] = [
                'code' => $code,
                'output_dm2' => (float) $m->realisasi_dm_total,
                'output_dmh' => (float) $m->realisasi_dmh,
                'incoming_plan' => (float) ($m->incoming_plan_dm ?? 0),
                'incoming_actual' => (float) ($m->incoming_actual_dm ?? 0),
                'incoming_pct' => (float) ($m->incoming_achievement_pct ?? 0),
                'capacity_pct' => (float) ($m->capacity_efficiency_pct ?? 0),
                'manpower_actual' => (float) ($m->mp_actual_avg ?? 0),
                'manpower_standard' => (float) ($m->mp_standard ?? 0),
                'abnormality_hours' => (float) ($m->abnormality_hours ?? 0),
                'qcpc_pct' => (float) ($m->qcpc_overall_pct ?? 0),
                'downtime_hours' => (float) ($m->mtc_downtime_hours ?? 0),
                'productivity' => $kp['actual'] ?? 0,
                'productivity_target' => $kp['target'] ?? 0,
            ];
        }

        if (empty($lines)) {
            throw new \RuntimeException("Data master_line_metrics untuk {$month}/{$year} tidak ditemukan.");
        }

        $summary = [
            'oee' => $kpi['PRD-01'] ?? ['actual' => 0, 'target' => 85, 'unit' => '%'],
            'ng' => $kpi['PRD-03'] ?? ['actual' => 0, 'target' => 2, 'unit' => '%'],
            'rework' => $kpi['PRD-04'] ?? ['actual' => 0, 'target' => 1.5, 'unit' => '%'],
            'otd' => $kpi['CSO-01'] ?? ['actual' => 0, 'target' => 98, 'unit' => '%'],
            'opac' => $kpi['PRD-07'] ?? ['actual' => 0, 'target' => 100, 'unit' => '%'],
            'sop' => $kpi['PRD-05'] ?? ['actual' => 0, 'target' => 100, 'unit' => '%'],
            'qcpc_avg' => round(array_sum(array_column($lines, 'qcpc_pct')) / max(1, count($lines)), 1),
            'total_output' => array_sum(array_column($lines, 'output_dm2')),
        ];

        $belowIncoming = array_values(array_filter($lines, fn ($l) => $l['incoming_pct'] < 100));
        usort($belowIncoming, fn ($a, $b) => $a['incoming_pct'] <=> $b['incoming_pct']);

        $lowQcpc = array_values(array_filter($lines, fn ($l) => $l['qcpc_pct'] < 80));
        usort($lowQcpc, fn ($a, $b) => $a['qcpc_pct'] <=> $b['qcpc_pct']);

        $manpowerOver = array_values(array_filter($lines, fn ($l) => $l['manpower_actual'] > $l['manpower_standard']));
        usort($manpowerOver, function ($a, $b) {
            $ga = $a['manpower_standard'] > 0 ? $a['manpower_actual'] / $a['manpower_standard'] - 1 : 0;
            $gb = $b['manpower_standard'] > 0 ? $b['manpower_actual'] / $b['manpower_standard'] - 1 : 0;
            return $gb <=> $ga;
        });

        $belowProd = array_values(array_filter($lines, function ($l) {
            return $l['productivity_target'] > 0 && $l['productivity'] < $l['productivity_target'];
        }));
        usort($belowProd, function ($a, $b) {
            $ga = $a['productivity_target'] > 0 ? $a['productivity'] / $a['productivity_target'] - 1 : 0;
            $gb = $b['productivity_target'] > 0 ? $b['productivity'] / $b['productivity_target'] - 1 : 0;
            return $ga <=> $gb;
        });

        $findings = [];
        if ($belowIncoming) {
            $findings[] = count($belowIncoming) . ' line masih di bawah rencana incoming: '
                . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['incoming_pct'], 1) . '%', array_slice($belowIncoming, 0, 4))) . '.';
        }
        if ($lowQcpc) {
            $findings[] = 'QCPC terendah: '
                . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['qcpc_pct'], 1) . '%', array_slice($lowQcpc, 0, 3)))
                . ' — parameter proses perlu distabilkan.';
        }
        if ($belowProd) {
            $findings[] = 'Produktivitas di bawah target: '
                . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['productivity'], 1) . ' vs ' . number_format($l['productivity_target'], 0), array_slice($belowProd, 0, 4))) . '.';
        }
        if ($manpowerOver) {
            $findings[] = count($manpowerOver) . ' line memakai manpower di atas standar, terbesar: '
                . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['manpower_actual'], 1) . ' vs ' . number_format($l['manpower_standard'], 1), array_slice($manpowerOver, 0, 3))) . '.';
        }
        $findings[] = 'Rework ' . number_format($summary['rework']['actual'], 2) . '% vs target '
            . number_format((float) $summary['rework']['target'], 2) . '%, dan kepatuhan SOP '
            . number_format($summary['sop']['actual'], 1) . '% vs target 100% — perlu perhatian.';
        $findings[] = 'OEE tercatat ' . number_format($summary['oee']['actual'], 2)
            . '% (target ' . number_format((float) $summary['oee']['target'], 0) . '%) — validasi formula & sumber data sebelum dipublikasikan.';

        $actions = [
            ['prioritas' => 1, 'aksi' => 'Stabilkan parameter proses di line QCPC rendah (' . implode('/', array_map(fn ($l) => $l['code'], array_slice($lowQcpc, 0, 3))) . ')', 'pic' => 'Produksi + QA', 'target' => '2 minggu'],
            ['prioritas' => 2, 'aksi' => 'Review loading, shift, dan standar manpower di ' . implode('/', array_map(fn ($l) => $l['code'], array_slice($manpowerOver, 0, 3))), 'pic' => 'Produksi + HRD', 'target' => '1 bulan'],
            ['prioritas' => 3, 'aksi' => 'RCA & standard work untuk mengejar produktivitas ' . implode('/', array_map(fn ($l) => $l['code'], array_slice($belowProd, 0, 3))), 'pic' => 'Produksi + Engineering', 'target' => '1 bulan'],
            ['prioritas' => 4, 'aksi' => 'Turunkan rework dari ' . number_format($summary['rework']['actual'], 2) . '% ke ≤ ' . number_format((float) $summary['rework']['target'], 2) . '%', 'pic' => 'QA + Produksi', 'target' => '1 bulan'],
            ['prioritas' => 5, 'aksi' => 'Naikkan kepatuhan SOP dari ' . number_format($summary['sop']['actual'], 1) . '% ke 100% (audit + training)', 'pic' => 'QA', 'target' => '2 minggu'],
            ['prioritas' => 6, 'aksi' => 'Validasi data OEE ' . number_format($summary['oee']['actual'], 2) . '% (formula, downtime, output)', 'pic' => 'Produksi + Tim KPI', 'target' => '1 minggu'],
        ];

        return [
            'periode' => self::BULAN[$month] . ' ' . $year,
            'tahun' => $year,
            'bulan' => $month,
            'generated' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
            'summary' => $summary,
            'lines' => $lines,
            'findings' => $findings,
            'actions' => $actions,
        ];
    }
}
