<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpanan terstruktur Laporan Pengechekan Thickness Harian (FES-PQA-1-017)
 * di storage/app/qa-thickness-daily/*.json beserta lampiran di qa-thickness-attachments/.
 */
class ThicknessDailySheetService
{
    private const DIR = 'qa-thickness-daily';

    /**
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>
     */
    public function save(array $sheet): array
    {
        $id = (string) ($sheet['id'] ?? ('THK-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(4))));
        $sheet['id'] = $id;
        $sheet['form_code'] = 'FES-PQA-1-017';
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
     * @return array<int, array<string, mixed>>
     */
    public function listAll(?int $year = null, ?int $month = null): array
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
            $dateStr = (string) ($decoded['report_date'] ?? '');
            if ($year !== null && $dateStr !== '' && (int) substr($dateStr, 0, 4) !== $year) {
                continue;
            }
            if ($month !== null && $dateStr !== '' && (int) substr($dateStr, 5, 2) !== $month) {
                continue;
            }
            $items[] = $decoded;
        }

        usort($items, fn (array $a, array $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $items;
    }

    /**
     * Normalisasi & hitung otomatis keputusan OK/NG untuk 1 baris FES-PQA-1-017 (hingga 10 titik).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeRow(array $row): array
    {
        $min = $this->toFloat($row['std_min'] ?? null);
        $max = $this->toFloat($row['std_max'] ?? null);

        $points = [];
        $filledVals = [];
        for ($i = 1; $i <= 10; $i++) {
            $val = $this->toFloat($row['poin_'.$i] ?? null);
            $points['poin_'.$i] = $val;
            if ($val !== null) {
                $filledVals[] = $val;
            }
        }

        $keputusan = strtoupper(trim((string) ($row['keputusan'] ?? '')));
        if ($keputusan === '' && $filledVals !== []) {
            $ok = true;
            foreach ($filledVals as $v) {
                if ($min !== null && $v < $min) {
                    $ok = false;
                }
                if ($max !== null && $v > $max) {
                    $ok = false;
                }
            }
            $keputusan = $ok ? 'OK' : 'NG';
        }

        return array_merge([
            'qa_test_schedule_id' => ! empty($row['qa_test_schedule_id']) ? (int) $row['qa_test_schedule_id'] : null,
            'schedule_ref' => trim((string) ($row['schedule_ref'] ?? '')),
            'line_code' => strtoupper(trim((string) ($row['line_code'] ?? ''))),
            'id_cust' => trim((string) ($row['id_cust'] ?? '')),
            'part_id' => trim((string) ($row['part_id'] ?? '')),
            'nama_part' => trim((string) ($row['nama_part'] ?? '')),
            'specification' => trim((string) ($row['specification'] ?? '')),
            'measuring_instrument_id' => ! empty($row['measuring_instrument_id']) ? (int) $row['measuring_instrument_id'] : null,
            'alat_ukur_label' => trim((string) ($row['alat_ukur_label'] ?? '')),
            'std_min' => $min,
            'std_max' => $max,
            'keputusan' => $keputusan,
            'attachment_path' => $row['attachment_path'] ?? null,
            'attachment_name' => $row['attachment_name'] ?? null,
            'tindakan' => trim((string) ($row['tindakan'] ?? '')),
            'pic' => trim((string) ($row['pic'] ?? '')),
        ], $points);
    }

    private function toFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = str_replace(',', '.', trim((string) $value));

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }
}
