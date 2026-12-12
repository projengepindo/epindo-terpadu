<?php

namespace App\Services\AdminAI;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

/**
 * Membuat deck presentasi KPI per divisi (satu PPTX per divisi)
 * dari tabel divisions, departments, kpis, kpi_targets, dan kpi_actuals.
 *
 * Render PPTX dilakukan oleh scripts/generate_divisi_ppt.py (python-pptx).
 */
class DivisiPresentationService
{
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Generate satu deck untuk semua divisi aktif.
     *
     * @return array{ok:bool,files?:array<int,array<string,mixed>>,message?:string}
     */
    public function generateAll(int $year, int $month): array
    {
        $divisions = DB::table('divisions')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        if ($divisions->isEmpty()) {
            return ['ok' => false, 'message' => 'Data divisi tidak ditemukan.'];
        }

        $files = [];
        $errors = [];

        foreach ($divisions as $division) {
            $res = $this->generateOne((int) $division->id, $year, $month);
            if ($res['ok'] ?? false) {
                $files[] = [
                    'division' => $division->name,
                    'code' => $division->code,
                    'filename' => $res['filename'],
                    'url' => $res['url'],
                    'score' => $res['data']['score'] ?? 0,
                    'kpi_total' => $res['data']['kpi_total'] ?? 0,
                    'achieved' => $res['data']['achieved'] ?? 0,
                    'below' => $res['data']['below'] ?? 0,
                ];
            } else {
                $errors[] = $division->name . ': ' . ($res['message'] ?? 'gagal');
            }
        }

        if (empty($files)) {
            return ['ok' => false, 'message' => 'Semua deck divisi gagal dibuat. ' . implode(' | ', $errors)];
        }

        return ['ok' => true, 'files' => $files, 'errors' => $errors];
    }

    /**
     * Generate deck untuk satu divisi.
     *
     * @return array{ok:bool,filename?:string,url?:string,path?:string,data?:array,message?:string}
     */
    public function generateOne(int $divisionId, int $year, int $month): array
    {
        try {
            $data = $this->buildData($divisionId, $year, $month);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal membaca data: ' . $e->getMessage()];
        }

        $dir = Storage::disk('local')->path('presentasi');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $slug = 'Laporan_Divisi_' . $data['division']['code'] . '_' . $year . '_' . sprintf('%02d', $month);
        $jsonPath = $dir . DIRECTORY_SEPARATOR . $slug . '.json';
        $pptxPath = $dir . DIRECTORY_SEPARATOR . $slug . '.pptx';

        file_put_contents($jsonPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $script = base_path('scripts/generate_divisi_ppt.py');
        if (! is_file($script)) {
            return ['ok' => false, 'message' => 'Skrip generator divisi tidak ditemukan: ' . $script];
        }

        $python = PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
        $cmd = $python
            . ' ' . escapeshellarg($script)
            . ' ' . escapeshellarg($jsonPath)
            . ' ' . escapeshellarg($pptxPath)
            . ' 2>&1';

        @set_time_limit(300);
        $output = shell_exec($cmd);

        if (! is_file($pptxPath) || filesize($pptxPath) < 1000) {
            Log::warning('Admin AI divisi PPT gagal', ['division' => $divisionId, 'output' => $output]);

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
    private function buildData(int $divisionId, int $year, int $month): array
    {
        $division = DB::table('divisions')->where('id', $divisionId)->first();
        if (! $division) {
            throw new \RuntimeException('Divisi tidak ditemukan.');
        }

        $departments = DB::table('departments')
            ->where('division_id', $divisionId)
            ->orderBy('sort_order')
            ->get();

        $deptIds = $departments->pluck('id')->all();

        $rows = DB::table('kpi_actuals as a')
            ->join('kpis as k', 'k.id', '=', 'a.kpi_id')
            ->join('kpi_periods as p', 'p.id', '=', 'a.kpi_period_id')
            ->leftJoin('kpi_targets as t', function ($join) {
                $join->on('t.kpi_id', '=', 'a.kpi_id')
                    ->on('t.kpi_period_id', '=', 'a.kpi_period_id');
            })
            ->where('p.year', $year)
            ->where('p.month', $month)
            ->whereIn('k.department_id', $deptIds)
            ->select(
                'k.code', 'k.name', 'k.unit', 'k.polarity', 'k.weight',
                'k.department_id', 'a.actual_value',
                DB::raw('COALESCE(t.target_value, k.default_target) as target_value')
            )
            ->orderBy('k.department_id')
            ->orderBy('k.sort_order')
            ->get();

        if ($rows->isEmpty()) {
            throw new \RuntimeException('Belum ada data KPI untuk divisi ini pada periode tersebut.');
        }

        $deptMap = $departments->keyBy('id');
        $kpis = [];
        $deptAgg = [];

        foreach ($rows as $r) {
            $actual = (float) $r->actual_value;
            $target = $r->target_value === null ? null : (float) $r->target_value;
            $polarity = $r->polarity === 'min' ? 'min' : 'max';
            $weight = (float) ($r->weight ?: 1);
            $achievement = $this->achievement($actual, $target, $polarity);
            $status = $achievement >= 100 ? 'Tercapai' : ($achievement >= 90 ? 'Perlu Perhatian' : 'Di Bawah Target');

            $deptId = (int) $r->department_id;
            $dept = $deptMap->get($deptId);

            $item = [
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'unit' => (string) $r->unit,
                'polarity' => $polarity,
                'weight' => $weight,
                'actual' => $actual,
                'target' => $target,
                'achievement' => round($achievement, 1),
                'status' => $status,
                'department' => $dept->name ?? '-',
                'dept_code' => $dept->code ?? '-',
                'dept_head' => $dept->head_name ?? '-',
            ];
            $kpis[] = $item;

            if (! isset($deptAgg[$deptId])) {
                $deptAgg[$deptId] = [
                    'code' => $dept->code ?? '-',
                    'name' => $dept->name ?? '-',
                    'head' => $dept->head_name ?? '-',
                    'weight' => 0.0,
                    'score' => 0.0,
                    'kpi_count' => 0,
                    'achieved' => 0,
                    'below' => 0,
                ];
            }
            $deptAgg[$deptId]['weight'] += $weight;
            $deptAgg[$deptId]['score'] += $achievement * $weight;
            $deptAgg[$deptId]['kpi_count']++;
            if ($achievement >= 100) {
                $deptAgg[$deptId]['achieved']++;
            }
            if ($achievement < 90) {
                $deptAgg[$deptId]['below']++;
            }
        }

        $departmentsOut = [];
        $scoreWeighted = 0.0;
        $weightTotal = 0.0;
        foreach ($deptAgg as $d) {
            $score = $d['weight'] > 0 ? $d['score'] / $d['weight'] : 0;
            $d['score'] = round($score, 1);
            unset($d['weight']);
            $departmentsOut[] = $d;
        }
        usort($departmentsOut, fn ($a, $b) => $b['score'] <=> $a['score']);

        $totalWeight = 0.0;
        $weightedSum = 0.0;
        foreach ($kpis as $k) {
            $totalWeight += $k['weight'];
            $weightedSum += min(120, $k['achievement']) * $k['weight'];
        }
        $score = $totalWeight > 0 ? round($weightedSum / $totalWeight, 1) : 0;

        $achieved = array_values(array_filter($kpis, fn ($k) => $k['achievement'] >= 100));
        $warning = array_values(array_filter($kpis, fn ($k) => $k['achievement'] >= 90 && $k['achievement'] < 100));
        $below = array_values(array_filter($kpis, fn ($k) => $k['achievement'] < 90));

        usort($achieved, fn ($a, $b) => $b['achievement'] <=> $a['achievement']);
        usort($below, fn ($a, $b) => $a['achievement'] <=> $b['achievement']);

        $highlights = [];
        foreach (array_slice($achieved, 0, 4) as $k) {
            $highlights[] = $k['code'] . ' ' . $k['name'] . ' — ' . $this->fmt($k['actual'], $k['unit'])
                . ' (target ' . $this->fmt($k['target'], $k['unit']) . ', capaian ' . number_format($k['achievement'], 0, ',', '.') . '%)';
        }
        if (empty($highlights)) {
            $highlights[] = 'Belum ada KPI yang melampaui target; fokus pada perbaikan dasar terlebih dahulu.';
        }

        $attention = array_merge($below, $warning);
        usort($attention, fn ($a, $b) => $a['achievement'] <=> $b['achievement']);

        $gapList = [];
        foreach (array_slice($attention, 0, 6) as $k) {
            $gapList[] = $k['code'] . ' ' . $k['name'] . ' — ' . $this->fmt($k['actual'], $k['unit'])
                . ' vs target ' . $this->fmt($k['target'], $k['unit'])
                . ' (' . number_format($k['achievement'], 0, ',', '.') . '%)';
        }
        if (empty($gapList)) {
            $gapList[] = 'Tidak ada KPI di bawah 90% — pertahankan konsistensi pencapaian.';
        }

        $actions = [];
        $prioritas = 1;
        foreach (array_slice($attention, 0, 6) as $k) {
            $verb = $k['polarity'] === 'min' ? 'Turunkan' : 'Kejar';
            $targetText = $k['polarity'] === 'min'
                ? '≤ ' . $this->fmt($k['target'], $k['unit'])
                : $this->fmt($k['target'], $k['unit']);
            $actions[] = [
                'prioritas' => $prioritas++,
                'aksi' => $verb . ' ' . $k['name'] . ' (' . $k['dept_code'] . ') dari '
                    . $this->fmt($k['actual'], $k['unit']) . ' ke ' . $targetText,
                'pic' => $k['dept_head'],
                'target' => '1 bulan',
            ];
        }
        if (empty($actions)) {
            $actions[] = [
                'prioritas' => 1,
                'aksi' => 'Jaga konsistensi pencapaian dan dokumentasikan praktik terbaik',
                'pic' => $division->head_name ?? '-',
                'target' => '1 bulan',
            ];
        }

        $summaryLine = $score >= 100
            ? 'Kinerja divisi berada di atas target gabungan.'
            : ($score >= 90
                ? 'Kinerja divisi mendekati target; beberapa KPI perlu percepatan.'
                : 'Kinerja divisi masih di bawah target dan memerlukan perbaikan terfokus.');

        return [
            'periode' => self::BULAN[$month] . ' ' . $year,
            'tahun' => $year,
            'bulan' => $month,
            'generated' => Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
            'division' => [
                'code' => (string) $division->code,
                'name' => (string) $division->name,
                'head' => (string) ($division->head_name ?? '-'),
                'description' => (string) ($division->description ?? ''),
            ],
            'score' => $score,
            'summary_line' => $summaryLine,
            'kpi_total' => count($kpis),
            'achieved' => count($achieved),
            'warning' => count($warning),
            'below' => count($below),
            'departments' => $departmentsOut,
            'kpis' => $kpis,
            'highlights' => $highlights,
            'gaps' => $gapList,
            'actions' => $actions,
        ];
    }

    /**
     * Capaian KPI dalam persen (di-cap 120 agar KPI ekstrem tidak mendominasi).
     */
    private function achievement(float $actual, ?float $target, string $polarity): float
    {
        if ($polarity === 'min') {
            if ($target === null) {
                return 100.0;
            }
            if ($actual <= 0) {
                return 120.0;
            }
            if ($target <= 0) {
                return 0.0;
            }
            $score = ($target / $actual) * 100;
        } else {
            if ($target === null) {
                return 100.0;
            }
            if ($target <= 0) {
                return $actual > 0 ? 120.0 : 100.0;
            }
            $score = ($actual / $target) * 100;
        }

        return max(0.0, min(120.0, $score));
    }

    private function fmt(float|int|null $value, string $unit = ''): string
    {
        if ($value === null) {
            return '-';
        }
        $v = (float) $value;
        $decimals = 0;
        if (abs($v) < 10 && $v != floor($v)) {
            $decimals = 2;
        } elseif (abs($v) < 100 && $v != floor($v)) {
            $decimals = 1;
        }

        $text = number_format($v, $decimals, ',', '.');
        $unit = trim($unit);

        if ($unit === '%') {
            return $text . '%';
        }

        return $unit !== '' ? $text . ' ' . $unit : $text;
    }
}
