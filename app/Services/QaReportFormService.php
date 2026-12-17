<?php

namespace App\Services;

use App\Models\QaTestSchedule;
use Illuminate\Support\Facades\DB;

/**
 * Builder data form laporan uji kualitas (Excel-matching):
 * - SST Report (FES-PQA-0-010)
 * - CASS Test Report (FES-PQA-0-011 / JIS H 8502)
 * - Coating Thickness Test Report (FES-PQA-0-012 / JIS H 8501)
 */
class QaReportFormService
{
    public function buildDocumentNo(QaTestSchedule $schedule): string
    {
        $progCode = strtoupper(match ($schedule->program?->code) {
            'sst' => 'SST',
            'cass' => 'CAS',
            'thickness' => 'THK',
            default => 'QAT',
        });
        $ym = $schedule->test_date ? $schedule->test_date->format('Ym') : now()->format('Ym');

        return sprintf('QA-%s-%s-%04d', $progCode, $ym, $schedule->id);
    }

    /**
     * Ambil data referensi part & customer dari `epindo_master.part_all` + `mstcustomer`.
     */
    public function lookupErpPart(QaTestSchedule $schedule): ?object
    {
        if (! (bool) config('epindo_master.enabled', false) || (! $schedule->part_id && ! $schedule->part_name)) {
            return null;
        }

        try {
            $q = DB::connection('epindo_master')
                ->table('part_all as p')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
                ->select([
                    'p.part_id',
                    'p.part_code',
                    'p.partno',
                    'p.partname',
                    'p.spec',
                    'p.spec_baru',
                    'p.mikron',
                    'p.color1',
                    'p.plattingtype',
                    'p.cus_code',
                    'c.cus_name',
                ]);

            $erpPart = null;
            if ($schedule->part_id && ctype_digit((string) $schedule->part_id)) {
                $erpPart = (clone $q)->where('p.part_id', (int) $schedule->part_id)->first();
            }
            if (! $erpPart && $schedule->part_id) {
                $erpPart = (clone $q)
                    ->where('p.partno', $schedule->part_id)
                    ->orWhere('p.part_code', $schedule->part_id)
                    ->first();
            }
            if (! $erpPart && $schedule->part_name) {
                $erpPart = (clone $q)->where('p.partname', $schedule->part_name)->first();
            }

            return $erpPart;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Siapkan data form SST Report (FES-PQA-0-010).
     *
     * @return array<string, mixed>
     */
    public function buildSstReportData(QaTestSchedule $schedule): array
    {
        $erpPart = $this->lookupErpPart($schedule);
        $saved = is_array($schedule->result?->report_data) ? $schedule->result->report_data : [];
        $erpSpec = $this->extractErpSpec($erpPart);
        $erpMikron = isset($erpPart->mikron) && (float) $erpPart->mikron > 0 ? (float) $erpPart->mikron : 8;
        $defaultVerdict = $schedule->result?->verdict === 'fail' ? 'NG' : ($schedule->result?->verdict === 'pass' ? 'OK' : '');

        return [
            'test_no' => $saved['test_no'] ?? ($schedule->document_no ?: $this->buildDocumentNo($schedule)),
            'customer_name' => $saved['customer_name'] ?? trim((string) ($erpPart->cus_name ?? $erpPart->cus_code ?? '')),
            'part_name' => $saved['part_name'] ?? trim((string) ($erpPart->partname ?? $schedule->part_name ?? '')),
            'part_no' => $saved['part_no'] ?? trim((string) ($erpPart->partno ?? $erpPart->part_code ?? $schedule->part_id ?? '')),
            'plating_spec' => $saved['plating_spec'] ?? $erpSpec,
            'plating_date' => $saved['plating_date'] ?? ($schedule->test_date?->format('Y-m-d') ?? now()->format('Y-m-d')),
            'testing_cycle' => $saved['testing_cycle'] ?? '240 Hrs',
            'date_time_in' => $saved['date_time_in'] ?? ($schedule->started_at?->format('Y-m-d\TH:i') ?? ''),
            'date_time_out' => $saved['date_time_out'] ?? ($schedule->executed_at?->format('Y-m-d\TH:i') ?? ''),
            'spec_values' => $saved['spec_values'] ?? [],
            'monitoring' => $saved['monitoring'] ?? [],
            'sample_judgements' => $saved['sample_judgements'] ?? [1 => '', 2 => '', 3 => ''],
            'sst_standard_text' => $saved['sst_standard_text'] ?? 'Standart 72 Hrs No White Rust, 240 Hrs No Red Rust',
            'thickness_values' => $saved['thickness_values'] ?? ['', '', ''],
            'thickness_standard' => $saved['thickness_standard'] ?? "Zn ≥ {$erpMikron} µm",
            'min_required_mikron' => $schedule->result?->min_required_mikron ?? $erpMikron,
            'thickness_judgement' => $saved['thickness_judgement'] ?? '',
            'final_judgement' => $saved['final_judgement'] ?? $defaultVerdict,
            'comment' => $saved['comment'] ?? ($schedule->result?->notes ?? ''),
            'erp_matched' => $erpPart !== null,
        ];
    }

    /**
     * Siapkan data form CASS Test Report (FES-PQA-0-011 / REF: JIS H 8502).
     *
     * @return array<string, mixed>
     */
    public function buildCassReportData(QaTestSchedule $schedule): array
    {
        $erpPart = $this->lookupErpPart($schedule);
        $saved = is_array($schedule->result?->report_data) ? $schedule->result->report_data : [];
        $erpSpec = $this->extractErpSpec($erpPart);
        $erpMikron = isset($erpPart->mikron) && (float) $erpPart->mikron > 0 ? (float) $erpPart->mikron : 15;
        $defaultVerdict = $schedule->result?->verdict === 'fail' ? 'NG' : ($schedule->result?->verdict === 'pass' ? 'OK' : '');

        return [
            'test_no' => $saved['test_no'] ?? ($schedule->document_no ?: $this->buildDocumentNo($schedule)),
            'customer_name' => $saved['customer_name'] ?? trim((string) ($erpPart->cus_name ?? $erpPart->cus_code ?? '')),
            'part_name' => $saved['part_name'] ?? trim((string) ($erpPart->partname ?? $schedule->part_name ?? '')),
            'part_no' => $saved['part_no'] ?? trim((string) ($erpPart->partno ?? $erpPart->part_code ?? $schedule->part_id ?? '')),
            'plating_spec' => $saved['plating_spec'] ?? $erpSpec,
            'plating_date' => $saved['plating_date'] ?? ($schedule->test_date?->format('Y-m-d') ?? now()->format('Y-m-d')),
            'testing_cycle' => $saved['testing_cycle'] ?? '16 Hrs',
            'date_time_in' => $saved['date_time_in'] ?? ($schedule->started_at?->format('Y-m-d\TH:i') ?? ''),
            'date_time_out' => $saved['date_time_out'] ?? ($schedule->executed_at?->format('Y-m-d\TH:i') ?? ''),
            'spec_values' => $saved['spec_values'] ?? [],
            'monitoring' => $saved['monitoring'] ?? [],
            'sample_judgements' => $saved['sample_judgements'] ?? [1 => '', 2 => '', 3 => ''],
            'cass_standard_text' => $saved['cass_standard_text'] ?? 'Standart CASS 16 Hrs No Blister, No Rust (Rating ≥ 9.5 JIS H 8502)',
            'thickness_values' => $saved['thickness_values'] ?? ['', '', ''],
            'thickness_standard' => $saved['thickness_standard'] ?? "Ni / Cr ≥ {$erpMikron} µm",
            'min_required_mikron' => $schedule->result?->min_required_mikron ?? $erpMikron,
            'thickness_judgement' => $saved['thickness_judgement'] ?? '',
            'final_judgement' => $saved['final_judgement'] ?? $defaultVerdict,
            'comment' => $saved['comment'] ?? ($schedule->result?->notes ?? ''),
            'erp_matched' => $erpPart !== null,
        ];
    }

    /**
     * Siapkan data form Thickness Test Report (FES-PQA-0-012 / REF: JIS H 8501).
     *
     * @return array<string, mixed>
     */
    public function buildThicknessReportData(QaTestSchedule $schedule): array
    {
        $erpPart = $this->lookupErpPart($schedule);
        $saved = is_array($schedule->result?->report_data) ? $schedule->result->report_data : [];
        $erpSpec = $this->extractErpSpec($erpPart);
        $erpMikron = isset($erpPart->mikron) && (float) $erpPart->mikron > 0 ? (float) $erpPart->mikron : 8;
        $defaultVerdict = $schedule->result?->verdict === 'fail' ? 'NG' : ($schedule->result?->verdict === 'pass' ? 'OK' : '');

        $defaultLocations = [
            1 => 'High Current (HC)',
            2 => 'Middle Current (MC)',
            3 => 'Low Current (LC)',
            4 => 'Point 4 / Tambahan',
            5 => 'Point 5 / Tambahan',
        ];
        $savedSamples = is_array($saved['samples'] ?? null) ? $saved['samples'] : [];
        $samples = [];
        for ($i = 1; $i <= 5; $i++) {
            $r = is_array($savedSamples[$i] ?? null) ? $savedSamples[$i] : [];
            $samples[$i] = [
                'location' => $r['location'] ?? $defaultLocations[$i],
                'p1' => $r['p1'] ?? '',
                'p2' => $r['p2'] ?? '',
                'p3' => $r['p3'] ?? '',
                'min' => $r['min'] ?? null,
                'avg' => $r['avg'] ?? null,
                'max' => $r['max'] ?? null,
                'judgement' => $r['judgement'] ?? '',
            ];
        }

        return [
            'test_no' => $saved['test_no'] ?? ($schedule->document_no ?: $this->buildDocumentNo($schedule)),
            'customer_name' => $saved['customer_name'] ?? trim((string) ($erpPart->cus_name ?? $erpPart->cus_code ?? '')),
            'part_name' => $saved['part_name'] ?? trim((string) ($erpPart->partname ?? $schedule->part_name ?? '')),
            'part_no' => $saved['part_no'] ?? trim((string) ($erpPart->partno ?? $erpPart->part_code ?? $schedule->part_id ?? '')),
            'plating_spec' => $saved['plating_spec'] ?? $erpSpec,
            'plating_date' => $saved['plating_date'] ?? ($schedule->test_date?->format('Y-m-d') ?? now()->format('Y-m-d')),
            'shift' => $saved['shift'] ?? 'Shift 1 (Awal Shift)',
            'instrument_name' => $saved['instrument_name'] ?? 'XRF / Coating Thickness Gauge',
            'testing_time' => $saved['testing_time'] ?? ($schedule->started_at?->format('Y-m-d\TH:i') ?? ''),
            'thickness_standard' => $saved['thickness_standard'] ?? "Min ≥ {$erpMikron} µm",
            'min_required_mikron' => $saved['min_required_mikron'] ?? ($schedule->result?->min_required_mikron ?? $erpMikron),
            'samples' => $samples,
            'summary_min' => $saved['summary_min'] ?? $schedule->result?->measured_mikron,
            'summary_avg' => $saved['summary_avg'] ?? null,
            'summary_max' => $saved['summary_max'] ?? null,
            'final_judgement' => $saved['final_judgement'] ?? $defaultVerdict,
            'comment' => $saved['comment'] ?? ($schedule->result?->notes ?? ''),
            'erp_matched' => $erpPart !== null,
        ];
    }

    private function extractErpSpec(?object $erpPart): string
    {
        $erpSpec = trim((string) ($erpPart->spec_baru ?? $erpPart->spec ?? $erpPart->plattingtype ?? ''));
        if ($erpSpec !== '' && ! empty($erpPart?->color1) && ! str_contains(strtolower($erpSpec), strtolower((string) $erpPart->color1))) {
            $erpSpec .= ' / '.trim((string) $erpPart->color1);
        }

        return $erpSpec;
    }
}
