<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpanan terstruktur Check Sheet Verifikasi Internal Thermocontroler (FES-PQA-0-043)
 * di storage/app/qa-thermo-verifications/*.json agar kompatibel tanpa perlu migrasi tambahan,
 * sekaligus terhubung dengan VerificationRecord di database.
 */
class ThermoVerificationSheetService
{
    private const DIR = 'qa-thermo-verifications';

    /**
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>
     */
    public function save(array $sheet): array
    {
        $id = (string) ($sheet['id'] ?? ('TC-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(4))));
        $sheet['id'] = $id;
        $sheet['form_code'] = 'FES-PQA-0-043';
        $sheet['updated_at'] = now()->toDateTimeString();
        if (empty($sheet['created_at'])) {
            $sheet['created_at'] = now()->toDateTimeString();
        }

        Storage::disk('local')->put(
            self::DIR.'/'.$id.'.json',
            json_encode($sheet, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        return $sheet;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $safeId = preg_replace('/[^A-Za-z0-9\-_]/', '', $id);
        if (! $safeId) {
            return null;
        }
        $path = self::DIR.'/'.$safeId.'.json';
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }
        $decoded = json_decode((string) Storage::disk('local')->get($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Ambil seluruh arsip Check Sheet FES-PQA-0-043 (opsional filter tahun).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAll(?int $year = null): array
    {
        if (! Storage::disk('local')->exists(self::DIR)) {
            return [];
        }

        $items = [];
        foreach (Storage::disk('local')->files(self::DIR) as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }
            $decoded = json_decode((string) Storage::disk('local')->get($file), true);
            if (! is_array($decoded)) {
                continue;
            }
            if ($year !== null) {
                $dateStr = (string) ($decoded['verification_date'] ?? '');
                if ($dateStr !== '' && (int) substr($dateStr, 0, 4) !== $year) {
                    continue;
                }
            }
            $items[] = $decoded;
        }

        usort($items, fn (array $a, array $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $items;
    }

    /**
     * Cari Check Sheet FES-PQA-0-043 yang memuat verification_record_id tertentu.
     *
     * @return array<string, mixed>|null
     */
    public function findByVerificationRecordId(int $recordId): ?array
    {
        foreach ($this->listAll() as $sheet) {
            $ids = array_map('intval', (array) ($sheet['verification_record_ids'] ?? []));
            if (in_array($recordId, $ids, true)) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * Normalisasi & kalkulasi ulang 1 baris check sheet FES-PQA-0-043 di sisi server.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeRow(array $row): array
    {
        $display = $this->toFloat($row['display'] ?? null);
        $a1 = $this->toFloat($row['aktual_1'] ?? null);
        $a2 = $this->toFloat($row['aktual_2'] ?? null);
        $a3 = $this->toFloat($row['aktual_3'] ?? null);
        $tol = $this->toFloat($row['toleransi'] ?? null);
        if ($tol === null) {
            $tol = 2.0;
        }

        $d1 = ($display !== null && $a1 !== null) ? round($a1 - $display, 2) : null;
        $d2 = ($display !== null && $a2 !== null) ? round($a2 - $display, 2) : null;
        $d3 = ($display !== null && $a3 !== null) ? round($a3 - $display, 2) : null;

        $diffs = array_values(array_filter([$d1, $d2, $d3], fn ($v) => $v !== null));
        $avgDiff = $diffs !== [] ? round(array_sum($diffs) / count($diffs), 2) : null;

        $judgment1 = trim((string) ($row['judgment_1'] ?? ''));
        if ($judgment1 === '' && $avgDiff !== null) {
            $judgment1 = abs($avgDiff) <= abs($tol) ? 'OK' : 'NG';
        }

        $af1 = $this->toFloat($row['actual_after_1'] ?? null);
        $af2 = $this->toFloat($row['actual_after_2'] ?? null);
        $af3 = $this->toFloat($row['actual_after_3'] ?? null);
        $afterVals = array_values(array_filter([$af1, $af2, $af3], fn ($v) => $v !== null));

        $judgment2 = trim((string) ($row['judgment_2'] ?? ''));
        if ($judgment2 === '' && $display !== null && $afterVals !== []) {
            $afterDiffs = array_map(fn ($v) => $v - $display, $afterVals);
            $afterAvg = array_sum($afterDiffs) / count($afterDiffs);
            $judgment2 = abs($afterAvg) <= abs($tol) ? 'OK' : 'NG';
        }

        $finalVerdict = $judgment2 !== '' ? $judgment2 : ($judgment1 !== '' ? $judgment1 : 'OK');

        return [
            'measuring_instrument_id' => ! empty($row['measuring_instrument_id']) ? (int) $row['measuring_instrument_id'] : null,
            'instrument_code' => trim((string) ($row['instrument_code'] ?? '')),
            'lokasi' => strtoupper(trim((string) ($row['lokasi'] ?? ''))),
            'nama_proses' => trim((string) ($row['nama_proses'] ?? '')),
            'display' => $display,
            'aktual_1' => $a1,
            'aktual_2' => $a2,
            'aktual_3' => $a3,
            'selisih_1' => $d1,
            'selisih_2' => $d2,
            'selisih_3' => $d3,
            'rata_rata' => $avgDiff,
            'toleransi' => $tol,
            'judgment_1' => strtoupper($judgment1),
            'action' => trim((string) ($row['action'] ?? '')),
            'actual_after_1' => $af1,
            'actual_after_2' => $af2,
            'actual_after_3' => $af3,
            'judgment_2' => strtoupper($judgment2),
            'final_verdict' => strtoupper($finalVerdict),
            'keterangan' => trim((string) ($row['keterangan'] ?? '')),
        ];
    }

    private function toFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = str_replace(',', '.', trim((string) $value));

        return is_numeric($clean) ? round((float) $clean, 3) : null;
    }
}
