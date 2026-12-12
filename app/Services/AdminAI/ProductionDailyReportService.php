<?php

namespace App\Services\AdminAI;

use App\Models\MeetingNotification;
use App\Models\ProductionDailyAction;
use App\Models\ProductionDailyReport;
use App\Models\ProductionLineSupervisor;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * Laporan Harian Produksi dari supervisor/kepala line.
 *
 * Sumber data otomatis:
 * - loading_shifts + loading_items  -> planning, aktual, pcs, dm2, NG, MP, jam kerja
 * - incoming_receipts               -> ketersediaan raw material dari customer
 * - master_line_metrics             -> snapshot QCPC (chemical & parameter proses)
 * - kpis/kpi_targets                -> target produktivitas dm2/MH per line
 *
 * Tindak lanjut (problem/activity/PIC/due date) disimpan di
 * production_daily_actions dan dikirim notifikasi H-1 / overdue.
 */
class ProductionDailyReportService
{
    private const LINES = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function lines(): array
    {
        return self::LINES;
    }

    // ==================== AUTO DATA ====================

    /**
     * Bangun data laporan dari database operasional.
     *
     * @return array<string,mixed>
     */
    public function autoFill(string $line, Carbon $date): array
    {
        $line = strtoupper($line);
        $requested = $date->copy()->startOfDay();

        $shiftDate = $this->latestShiftDate($line, $requested);
        $usedDate = $shiftDate ?? $requested;
        $shifts = DB::table('loading_shifts')
            ->where('line', $line)
            ->whereDate('shift_date', $usedDate->toDateString())
            ->where(function ($q) {
                $q->where('hasil_loading_dm', '>', 0)
                    ->orWhere('inspeksi_total_dm', '>', 0)
                    ->orWhereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('loading_items')
                            ->whereColumn('loading_items.loading_shift_id', 'loading_shifts.id');
                    });
            })
            ->get();

        $shiftIds = $shifts->pluck('id')->all();

        $planningPcs = 0.0;
        $actualPcs = 0.0;
        if (! empty($shiftIds)) {
            $planningPcs = (float) DB::table('loading_items')
                ->whereIn('loading_shift_id', $shiftIds)
                ->where('is_planned', 1)
                ->sum('qty_pcs');
            $actualPcs = (float) DB::table('loading_items')
                ->whereIn('loading_shift_id', $shiftIds)
                ->sum('qty_pcs');
        }

        $planningDm = (float) $shifts->sum('target_dm');
        $actualDm = (float) $shifts->sum('hasil_loading_dm');
        if ($actualDm <= 0 && $actualPcs > 0) {
            $actualDm = (float) DB::table('loading_items')
                ->whereIn('loading_shift_id', $shiftIds)
                ->sum(DB::raw('qty_pcs * luas_dm'));
        }

        $mp = (float) $shifts->sum('jumlah_mp');
        $hours = (float) $shifts->sum('jam_kerja');

        $inspectionDm = (float) $shifts->sum('inspeksi_total_dm');
        $ngDm = (float) $shifts->sum('inspeksi_ng_dm');
        $ngPct = $inspectionDm > 0 ? round($ngDm / $inspectionDm * 100, 3) : (float) $shifts->max('ng_pct');

        $productivity = ($mp > 0 && $hours > 0) ? round($actualDm / ($mp * $hours), 2) : 0.0;
        $productivityTarget = $this->productivityTarget($line, $usedDate);
        if ($productivityTarget <= 0 && $planningDm > 0 && $mp > 0 && $hours > 0) {
            $productivityTarget = round($planningDm / ($mp * $hours), 2);
        }

        [$rmPcs, $rmDm, $rmDate] = $this->rawMaterialAvailability($line, $usedDate, $actualPcs, $actualDm);

        [$chemPct, $chemNote, $paramPct, $paramNote] = $this->qcpcSnapshot($line, $usedDate);

        // Supervisor dari master line_supervisors (prioritas), fallback ke loading_shifts leader_name
        $supervisor = \App\Models\ProductionLineSupervisor::getSupervisor($line);
        if (! $supervisor) {
            $supervisor = (string) ($shifts->first()->leader_name ?? '');
            // Ambil nama pertama jika ada multiple (pisah koma)
            if (str_contains($supervisor, ',')) {
                $supervisor = trim(explode(',', $supervisor)[0]);
            }
        }
        $shiftCodes = $shifts->pluck('shift_code')->filter()->implode(', ');

        $notes = [];
        if ($shifts->isEmpty()) {
            $notes[] = 'Tidak ada data loading pada tanggal ini; angka 0. Lengkapi manual bila perlu.';
        } elseif ($shiftDate !== null && ! $shiftDate->isSameDay($requested)) {
            $notes[] = 'Tidak ada data loading untuk ' . $requested->format('d/m/Y')
                . '; laporan memakai data terakhir yang tersedia (' . $usedDate->format('d/m/Y') . ').';
        }
        if ($rmDate === null) {
            $notes[] = 'Data penerimaan raw material customer tidak tersedia untuk periode ini.';
        } elseif (! $rmDate->isSameDay($usedDate)) {
            $notes[] = 'Raw material memakai penerimaan terakhir tanggal ' . $rmDate->format('d/m/Y') . '.';
        }

        return [
            'report_date' => $usedDate->toDateString(),
            'requested_date' => $requested->toDateString(),
            'used_latest_date' => $shiftDate !== null && ! $shiftDate->isSameDay($requested),
            'line' => $line,
            'shift_code' => $shiftCodes !== '' ? substr($shiftCodes, 0, 40) : null,
            'supervisor_name' => $supervisor !== '' ? $supervisor : null,
            'planning_pcs' => round($planningPcs, 2),
            'planning_dm' => round($planningDm, 2),
            'actual_pcs' => round($actualPcs, 2),
            'actual_dm' => round($actualDm, 2),
            'rm_available_pcs' => round($rmPcs, 2),
            'rm_available_dm' => round($rmDm, 2),
            'rm_source_date' => $rmDate?->toDateString(),
            'mp_count' => round($mp, 2),
            'work_hours' => round($hours, 2),
            'inspection_dm' => round($inspectionDm, 2),
            'ng_dm' => round($ngDm, 2),
            'ng_pct' => $ngPct,
            'productivity_dmh' => $productivity,
            'productivity_target' => $productivityTarget,
            'chemical_compliance_pct' => $chemPct,
            'parameter_compliance_pct' => $paramPct,
            'chemical_note' => $chemNote,
            'parameter_note' => $paramNote,
            'notes' => empty($notes) ? null : implode(' ', $notes),
            'source' => 'auto',
            'chemicals' => [],
            'parameters' => [],
            'actions' => [],
        ];
    }

    public function latestShiftDate(string $line, Carbon $onOrBefore): ?Carbon
    {
        $base = DB::table('loading_shifts')
            ->where('line', strtoupper($line))
            ->whereDate('shift_date', '<=', $onOrBefore->toDateString());

        // Prioritaskan tanggal yang benar-benar memiliki hasil produksi/inspeksi.
        $max = (clone $base)
            ->where(function ($q) {
                $q->where('hasil_loading_dm', '>', 0)
                    ->orWhere('inspeksi_total_dm', '>', 0)
                    ->orWhereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('loading_items')
                            ->whereColumn('loading_items.loading_shift_id', 'loading_shifts.id');
                    });
            })
            ->max('shift_date');

        $max ??= (clone $base)->max('shift_date');

        return $max ? Carbon::parse($max)->startOfDay() : null;
    }

    /**
     * @return array{0:float,1:float,2:?Carbon}
     */
    private function rawMaterialAvailability(string $line, Carbon $date, float $actualPcs, float $actualDm): array
    {
        $qty = (float) DB::table('incoming_receipts')
            ->where('standar_line', $line)
            ->whereDate('tgl_sj_customer', $date->toDateString())
            ->selectRaw('COALESCE(SUM(CASE WHEN qty_aktual > 0 THEN qty_aktual ELSE qty_sj END),0) as qty')
            ->value('qty');

        $rmDate = $date->copy();

        // Bila tidak ada penerimaan tepat di tanggal laporan, pakai penerimaan terakhir
        // dalam 7 hari sebelumnya sebagai gambaran material yang tersedia.
        if ($qty <= 0) {
            $lastDate = DB::table('incoming_receipts')
                ->where('standar_line', $line)
                ->whereDate('tgl_sj_customer', '<=', $date->toDateString())
                ->whereDate('tgl_sj_customer', '>=', $date->copy()->subDays(7)->toDateString())
                ->max('tgl_sj_customer');

            if ($lastDate) {
                $rmDate = Carbon::parse($lastDate)->startOfDay();
                $qty = (float) DB::table('incoming_receipts')
                    ->where('standar_line', $line)
                    ->whereDate('tgl_sj_customer', $rmDate->toDateString())
                    ->selectRaw('COALESCE(SUM(CASE WHEN qty_aktual > 0 THEN qty_aktual ELSE qty_sj END),0) as qty')
                    ->value('qty');
            }
        }

        if ($qty <= 0) {
            return [0.0, 0.0, null];
        }

        $avgDmPerPcs = $actualPcs > 0 ? $actualDm / $actualPcs : 0;

        return [$qty, round($qty * $avgDmPerPcs, 2), $rmDate];
    }

    private function productivityTarget(string $line, Carbon $date): float
    {
        $target = DB::table('kpis as k')
            ->leftJoin('kpi_targets as t', function ($join) use ($date) {
                $join->on('t.kpi_id', '=', 'k.id')
                    ->where('t.kpi_period_id', '=', DB::table('kpi_periods')
                        ->where('year', $date->year)
                        ->where('month', $date->month)
                        ->value('id'));
            })
            ->where('k.code', 'PRD-' . $line)
            ->selectRaw('COALESCE(MAX(t.target_value), MAX(k.default_target), 0) as target')
            ->value('target');

        return round((float) $target, 2);
    }

    /**
     * @return array{0:float,1:string,2:float,3:string}
     */
    private function qcpcSnapshot(string $line, Carbon $date): array
    {
        $m = DB::table('master_line_metrics')
            ->where('line', $line)
            ->where('year', $date->year)
            ->where('month', $date->month)
            ->first();

        if (! $m) {
            return [0.0, 'Data QCPC bulanan belum tersedia.', 0.0, 'Data QCPC bulanan belum tersedia.'];
        }

        $chemPct = round((float) ($m->qcpc_chem_pct ?? 0), 1);
        $paramPct = round((float) ($m->qcpc_overall_pct ?? 0), 1);

        $chemNote = 'Snapshot QCPC ' . self::BULAN[$date->month] . ' ' . $date->year
            . ': ' . number_format($chemPct, 1, ',', '.') . '% titrasi chemical dalam standar ('
            . (int) ($m->qcpc_chem_ok ?? 0) . '/' . (int) ($m->qcpc_chem_checks ?? 0) . ').';

        $violations = json_decode((string) ($m->qcpc_top_violations ?? '[]'), true) ?: [];
        if (! empty($violations)) {
            $parts = [];
            foreach (array_slice($violations, 0, 3) as $v) {
                $parts[] = trim(($v['category'] ?? 'QCPC') . ' ' . ($v['process'] ?? '') . ' — '
                    . ($v['parameter'] ?? '') . ' (std ' . ($v['standard'] ?? '-') . ', actual ' . ($v['actual'] ?? '-') . ')');
            }
            $chemNote .= ' Pelanggaran utama: ' . implode('; ', $parts) . '.';
        }

        $paramNote = 'Kepatuhan parameter proses QCPC ' . self::BULAN[$date->month] . ' ' . $date->year
            . ': ' . number_format($paramPct, 1, ',', '.') . '% (chemical '
            . number_format((float) ($m->qcpc_chem_pct ?? 0), 1, ',', '.') . '%, pH '
            . number_format((float) ($m->qcpc_ph_pct ?? 0), 1, ',', '.') . '%, temperature '
            . number_format((float) ($m->qcpc_temp_pct ?? 0), 1, ',', '.') . '%, ampere '
            . number_format((float) ($m->qcpc_amp_pct ?? 0), 1, ',', '.') . '%).';

        return [$chemPct, $chemNote, $paramPct, $paramNote];
    }

    // ==================== PARSER CHAT ====================

    public function detectLine(string $text): ?string
    {
        if (preg_match('/\b(PZ6|PZIR|PN1|PBR|PHC|PEN)\b/i', $text, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    public function detectDate(string $text, ?Carbon $default = null): Carbon
    {
        $base = ($default ?? now('Asia/Jakarta'))->copy();

        if (preg_match('/\b(hari ini|today)\b/i', $text)) {
            return $base->startOfDay();
        }
        if (preg_match('/\b(kemarin|yesterday)\b/i', $text)) {
            return $base->subDay()->startOfDay();
        }
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m)) {
            return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
        }
        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})\b/', $text, $m)) {
            return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
        }

        return $base->startOfDay();
    }

    /**
     * Parse input chat terstruktur (opsional). Bila tidak ada angka produksi,
     * pemanggil sebaiknya memakai autoFill().
     *
     * @return array<string,mixed>
     */
    public function parseChat(string $q): array
    {
        $out = [
            'has_metrics' => false,
            'line' => $this->detectLine($q),
            'date' => $this->detectDate($q),
            'planning_pcs' => null, 'planning_dm' => null,
            'actual_pcs' => null, 'actual_dm' => null,
            'rm_available_pcs' => null, 'rm_available_dm' => null,
            'mp_count' => null, 'work_hours' => null,
            'inspection_dm' => null, 'ng_dm' => null, 'ng_pct' => null,
            'productivity_target' => null,
            'chemical_compliance_pct' => null, 'parameter_compliance_pct' => null,
            'supervisor_name' => null,
            'actions' => [],
        ];

        if (preg_match('/supervisor\s*[:=]\s*([^\n\r|;]+)/i', $q, $m)) {
            $out['supervisor_name'] = trim($m[1]);
        }

        foreach (preg_split('/\r\n|\r|\n/', $q) as $lineText) {
            $lower = mb_strtolower($lineText);

            if (preg_match('/\b(planning|rencana|plan)\b/i', $lower)) {
                [$pcs, $dm] = $this->numbersWithUnits($lineText);
                $out['planning_pcs'] = $pcs;
                $out['planning_dm'] = $dm;
                if ($pcs !== null || $dm !== null) {
                    $out['has_metrics'] = true;
                }
            }

            if (preg_match('/\b(aktual|actual|realisasi|hasil)\b/i', $lower)) {
                [$pcs, $dm] = $this->numbersWithUnits($lineText);
                $out['actual_pcs'] = $pcs;
                $out['actual_dm'] = $dm;
                if ($pcs !== null || $dm !== null) {
                    $out['has_metrics'] = true;
                }
            }

            if (preg_match('/\b(rm|raw material|material)\b/i', $lower)) {
                [$pcs, $dm] = $this->numbersWithUnits($lineText);
                $out['rm_available_pcs'] = $pcs;
                $out['rm_available_dm'] = $dm;
                if ($pcs !== null || $dm !== null) {
                    $out['has_metrics'] = true;
                }
            }

            if (preg_match('/\bmp\b\s*[:=]?\s*([\d.,]+)/i', $lower, $m)) {
                $out['mp_count'] = $this->num($m[1]);
            }

            if (preg_match('/\b(jam|hours?)\b\s*[:=]?\s*([\d.,]+)/i', $lower, $m)) {
                $out['work_hours'] = $this->num($m[2]);
            }

            if (preg_match('/\bng\b\s*[:=]?\s*([\d.,]+)\s*([%]|dm2|dm²)?/i', $lower, $m)) {
                $val = $this->num($m[1]);
                if (($m[2] ?? '') === '%') {
                    $out['ng_pct'] = $val;
                } else {
                    $out['ng_dm'] = $val;
                }
            }

            if (preg_match('/\bchemical\b[^\d]{0,20}([\d.,]+)\s*%?/i', $lower, $m)) {
                $out['chemical_compliance_pct'] = $this->num($m[1]);
            }

            if (preg_match('/\bparameter\b[^\d]{0,25}([\d.,]+)\s*%?/i', $lower, $m)) {
                $out['parameter_compliance_pct'] = $this->num($m[1]);
            }

            if (preg_match('/problem\s*[:=]\s*(.+?)\s*(?:\||;)\s*(?:activity|action|aktivitas|rencana)\s*[:=]\s*(.+?)\s*(?:\||;)\s*pic\s*[:=]\s*(.+?)\s*(?:\||;)\s*due(?:\s*date)?\s*[:=]\s*([0-9]{4}-[0-9]{1,2}-[0-9]{1,2}|[0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})/i', $lineText, $m)) {
                $out['actions'][] = [
                    'problem' => trim($m[1]),
                    'activity' => trim($m[2]),
                    'pic_name' => trim($m[3]),
                    'due_date' => $this->detectDate($m[4])->toDateString(),
                    'priority' => count($out['actions']) + 1,
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{0:?float,1:?float} [pcs, dm2]
     */
    private function numbersWithUnits(string $line): array
    {
        preg_match_all('/([\d][\d.,]*)\s*(pcs|dm2|dm²)?/i', $line, $matches, PREG_SET_ORDER);

        $pcs = null;
        $dm = null;
        foreach ($matches as $m) {
            $value = $this->num($m[1]);
            $unit = mb_strtolower($m[2] ?? '');
            if ($unit === 'pcs') {
                $pcs = $value;
            } elseif ($unit === 'dm2' || $unit === 'dm²') {
                $dm = $value;
            }
        }

        if ($pcs === null && $dm === null && ! empty($matches)) {
            $value = $this->num($matches[0][1]);
            if ($value >= 500) {
                $dm = $value;
            } else {
                $pcs = $value;
            }
        }

        return [$pcs, $dm];
    }

    private function num(string $value): float
    {
        $value = trim($value);

        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }

        return (float) $value;
    }

    // ==================== SIMPAN ====================

    /**
     * @param array<string,mixed> $data
     */
    public function save(array $data, ?User $user = null): ProductionDailyReport
    {
        $line = strtoupper((string) ($data['line'] ?? ''));
        if (! in_array($line, self::LINES, true)) {
            throw new \InvalidArgumentException('Line tidak valid.');
        }

        $date = Carbon::parse($data['report_date'] ?? now('Asia/Jakarta'))->startOfDay();

        $planningPcs = (float) ($data['planning_pcs'] ?? 0);
        $planningDm = (float) ($data['planning_dm'] ?? 0);
        $actualPcs = (float) ($data['actual_pcs'] ?? 0);
        $actualDm = (float) ($data['actual_dm'] ?? 0);
        $rmPcs = (float) ($data['rm_available_pcs'] ?? 0);
        $rmDm = (float) ($data['rm_available_dm'] ?? 0);
        $mp = (float) ($data['mp_count'] ?? 0);
        $hours = (float) ($data['work_hours'] ?? 0);
        $inspection = (float) ($data['inspection_dm'] ?? 0);
        $ngDm = (float) ($data['ng_dm'] ?? 0);

        if ($inspection <= 0) {
            $inspection = max($actualDm, 0);
        }

        $ngPct = isset($data['ng_pct']) && $data['ng_pct'] !== null && $data['ng_pct'] !== ''
            ? (float) $data['ng_pct']
            : ($inspection > 0 ? round($ngDm / $inspection * 100, 3) : 0);

        $productivity = ($mp > 0 && $hours > 0) ? round($actualDm / ($mp * $hours), 2) : 0;
        $productivityTarget = (float) ($data['productivity_target'] ?? 0);
        if ($productivityTarget <= 0) {
            $productivityTarget = $this->productivityTarget($line, $date);
        }

        $report = ProductionDailyReport::whereDate('report_date', $date->toDateString())
            ->where('line', $line)
            ->first();

        if (! $report) {
            $report = new ProductionDailyReport([
                'report_date' => $date->toDateString(),
                'line' => $line,
            ]);
        }

        // Ambil supervisor user_id dari master
        $supervisorRecord = \App\Models\ProductionLineSupervisor::getRecord($line);
        $supervisorUserId = $supervisorRecord?->supervisor_user_id;

        $report->fill([
            'shift_code' => $data['shift_code'] ?? null,
            'supervisor_name' => $data['supervisor_name'] ?? null,
            'planning_pcs' => $planningPcs,
            'planning_dm' => $planningDm,
            'actual_pcs' => $actualPcs,
            'actual_dm' => $actualDm,
            'rm_available_pcs' => $rmPcs,
            'rm_available_dm' => $rmDm,
            'mp_count' => $mp,
            'work_hours' => $hours,
            'inspection_dm' => $inspection,
            'ng_dm' => $ngDm,
            'ng_pct' => $ngPct,
            'productivity_dmh' => $productivity,
            'productivity_target' => $productivityTarget,
            'chemical_compliance_pct' => (float) ($data['chemical_compliance_pct'] ?? 0),
            'parameter_compliance_pct' => (float) ($data['parameter_compliance_pct'] ?? 0),
            'chemical_note' => $data['chemical_note'] ?? null,
            'parameter_note' => $data['parameter_note'] ?? null,
            'notes' => $data['notes'] ?? null,
            'source' => $data['source'] ?? 'manual',
            'created_by' => $supervisorUserId ?? $report->created_by ?? $user?->id,
        ])->save();

        foreach (['chemicals' => 'chemical', 'parameters' => 'parameter'] as $key => $_) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $model = $key === 'chemicals'
                ? \App\Models\ProductionDailyChemicalCheck::class
                : \App\Models\ProductionDailyParameterCheck::class;

            $model::where('report_id', $report->id)->delete();

            foreach ((array) $data[$key] as $row) {
                $name = trim((string) ($row['chemical'] ?? $row['parameter'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $actual = isset($row['actual_value']) && $row['actual_value'] !== '' ? (float) $row['actual_value'] : null;
                $min = isset($row['std_min']) && $row['std_min'] !== '' ? (float) $row['std_min'] : null;
                $max = isset($row['std_max']) && $row['std_max'] !== '' ? (float) $row['std_max'] : null;

                $status = $row['status'] ?? null;
                if (! $status) {
                    if ($actual === null) {
                        $status = 'ok';
                    } elseif (($min !== null && $actual < $min) || ($max !== null && $actual > $max)) {
                        $status = 'oos';
                    } else {
                        $status = 'ok';
                    }
                }

                $payload = [
                    'report_id' => $report->id,
                    'std_min' => $min,
                    'std_max' => $max,
                    'actual_value' => $actual,
                    'unit' => $row['unit'] ?? null,
                    'status' => $status,
                    'note' => $row['note'] ?? null,
                ];

                if ($key === 'chemicals') {
                    $payload['process'] = $row['process'] ?? null;
                    $payload['chemical'] = $name;
                } else {
                    $payload['parameter'] = $name;
                }

                $model::create($payload);
            }
        }

        if (array_key_exists('actions', $data)) {
            $existingIds = $report->actions()->pluck('id')->all();
            if (! empty($existingIds)) {
                MeetingNotification::whereIn('production_action_id', $existingIds)->delete();
            }
            $report->actions()->delete();

            $priority = 1;
            foreach ((array) $data['actions'] as $row) {
                $problem = trim((string) ($row['problem'] ?? ''));
                $activity = trim((string) ($row['activity'] ?? ''));
                if ($problem === '' || $activity === '') {
                    continue;
                }

                $due = null;
                if (! empty($row['due_date'])) {
                    try {
                        $due = Carbon::parse($row['due_date'])->toDateString();
                    } catch (\Throwable) {
                        $due = null;
                    }
                }

                $report->actions()->create([
                    'problem' => $problem,
                    'activity' => $activity,
                    'pic_name' => $row['pic_name'] ?? null,
                    'due_date' => $due,
                    'status' => $row['status'] ?? 'open',
                    'priority' => $row['priority'] ?? $priority,
                ]);
                $priority++;
            }
        }

        $this->generatePdf($report);
        $this->syncDueNotifications();

        return $report->fresh(['chemicals', 'parameters', 'actions']);
    }

    // ==================== PDF ====================

    /**
     * @return array{ok:bool,filename?:string,url?:string,path?:string,message?:string}
     */
    public function generatePdf(ProductionDailyReport $report): array
    {
        $report->loadMissing(['chemicals', 'parameters', 'actions']);

        try {
            $dir = Storage::disk('local')->path('laporan-produksi');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            $slug = 'Laporan_Harian_' . $report->line . '_' . $report->report_date->format('Y-m-d');
            $pdfPath = $dir . DIRECTORY_SEPARATOR . $slug . '.pdf';

            $html = view('admin-ai.laporan-harian-produksi-pdf', [
                'report' => $report,
                'bulan' => self::BULAN[$report->report_date->month] ?? '',
                'generatedAt' => now('Asia/Jakarta'),
            ])->render();

            file_put_contents($dir . DIRECTORY_SEPARATOR . $slug . '.html', $html);

            Pdf::loadHTML($html)
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'isRemoteEnabled' => true,
                    'defaultFont' => 'DejaVu Sans',
                    'mediaType' => 'print',
                ])
                ->save($pdfPath);

            return [
                'ok' => true,
                'filename' => basename($pdfPath),
                'path' => $pdfPath,
                'url' => route('produksi.harian.pdf', $report),
            ];
        } catch (\Throwable $e) {
            Log::error('Gagal membuat PDF laporan harian produksi', [
                'report_id' => $report->id,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    // ==================== NOTIFIKASI ====================

    /**
     * Notifikasi H-1 (dan overdue) untuk tindak lanjut produksi.
     */
    public function syncDueNotifications(?Carbon $ref = null): int
    {
        $today = ($ref ?? now('Asia/Jakarta'))->copy()->startOfDay();
        $limit = $today->copy()->addDay();

        // Bersihkan notifikasi yang aksinya sudah dihapus/diganti.
        MeetingNotification::whereNotNull('production_action_id')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('production_daily_actions')
                    ->whereColumn('production_daily_actions.id', 'meeting_notifications.production_action_id');
            })
            ->delete();

        $actions = ProductionDailyAction::with('report')
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $limit->toDateString())
            ->get();

        $created = 0;

        foreach ($actions as $action) {
            $isOverdue = $action->due_date->lt($today);
            $type = $isOverdue ? 'production_overdue' : 'production_due';

            $exists = MeetingNotification::where('production_action_id', $action->id)
                ->where('notif_type', $type)
                ->whereDate('created_at', $today->toDateString())
                ->exists();

            if ($exists) {
                continue;
            }

            $report = $action->report;
            $dueStr = $action->due_date->format('d/m/Y');
            $prefix = $isOverdue ? 'OVERDUE' : 'Jatuh Tempo Besok (H-1)';

            MeetingNotification::create([
                'production_action_id' => $action->id,
                'department_id' => 3,
                'user_id' => $action->pic_user_id,
                'notif_type' => $type,
                'title' => "{$prefix}: {$action->problem}",
                'message' => ($report?->line ?? '-') . ' · PIC: ' . ($action->pic_name ?: '-')
                    . " · Due Date: {$dueStr} · Aksi: {$action->activity}",
            ]);

            $action->forceFill(['reminder_sent_on' => $today->toDateString()])->save();
            $created++;
        }

        return $created;
    }

    /**
     * @return \Illuminate\Support\Collection<int,ProductionDailyAction>
     */
    public function dueActions(int $days = 1)
    {
        return ProductionDailyAction::with('report')
            ->where('status', '!=', 'done')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now('Asia/Jakarta')->addDays($days)->toDateString())
            ->orderBy('due_date')
            ->get();
    }

    public function monthLabel(Carbon $date): string
    {
        return (self::BULAN[$date->month] ?? '') . ' ' . $date->year;
    }
}
