<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpanan & pencarian arsip Thickness Test Report sesuai request customer (FES-PQA-0-009)
 * di storage/app/qa-thickness-customer-reports/*.json beserta gambar sketsa drawing.
 */
class CustomerThicknessReportService
{
    private const DIR = 'qa-thickness-customer-reports';

    /**
     * Generate nomor laporan otomatis: TTR-YYYYMM-NNN
     */
    public function nextReportNo(?string $testingDate = null): string
    {
        $ym = $testingDate ? date('Ym', strtotime($testingDate)) : now()->format('Ym');
        $prefix = 'TTR-'.$ym.'-';
        $maxSeq = 0;

        foreach ($this->listAll() as $item) {
            $no = (string) ($item['report_no'] ?? '');
            if (str_starts_with($no, $prefix)) {
                $num = (int) substr($no, strlen($prefix));
                if ($num > $maxSeq) {
                    $maxSeq = $num;
                }
            }
        }

        return sprintf('%s%03d', $prefix, $maxSeq + 1);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public function save(array $report): array
    {
        $id = (string) ($report['id'] ?? ('TTR-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(4))));
        $report['id'] = $id;
        $report['form_code'] = 'FES-PQA-0-009';
        $report['updated_at'] = now()->toDateTimeString();
        if (empty($report['created_at'])) {
            $report['created_at'] = now()->toDateTimeString();
        }

        Storage::disk('local')->put(
            self::DIR.'/'.$id.'.json',
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        return $report;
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
     * Ambil list laporan dengan filter Customer, Tanggal, dan Nama Part.
     *
     * @param  array{customer?: string, date?: string, part_name?: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listAll(array $filters = []): array
    {
        if (! Storage::disk('local')->exists(self::DIR)) {
            return [];
        }

        $filterCust = strtolower(trim((string) ($filters['customer'] ?? '')));
        $filterDate = trim((string) ($filters['date'] ?? ''));
        $filterPart = strtolower(trim((string) ($filters['part_name'] ?? '')));

        $items = [];
        foreach (Storage::disk('local')->files(self::DIR) as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }
            $decoded = json_decode((string) Storage::disk('local')->get($file), true);
            if (! is_array($decoded)) {
                continue;
            }

            if ($filterCust !== '') {
                $c = strtolower((string) ($decoded['customer'] ?? ''));
                if (! str_contains($c, $filterCust)) {
                    continue;
                }
            }
            if ($filterDate !== '') {
                $tDate = (string) ($decoded['testing_date'] ?? '');
                $rDate = (string) ($decoded['received_date'] ?? '');
                if ($tDate !== $filterDate && $rDate !== $filterDate) {
                    continue;
                }
            }
            if ($filterPart !== '') {
                $p = strtolower((string) ($decoded['part_name'] ?? '').' '.(string) ($decoded['part_no'] ?? ''));
                if (! str_contains($p, $filterPart)) {
                    continue;
                }
            }

            $items[] = $decoded;
        }

        usort($items, fn (array $a, array $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

        return $items;
    }

    /**
     * Cari gambar sketsa drawing terbaru dari Thickness Test Report sebelumnya untuk part yang sama
     * (prioritas kecocokan: part_id -> part_no -> part_name).
     *
     * @return array{report_id:string, report_no:string, sketch_path:string, sketch_name:string}|null
     */
    public function findLatestSketchForPart(?string $partId, ?string $partNo, ?string $partName): ?array
    {
        $pid = trim((string) $partId);
        $pno = strtolower(trim((string) $partNo));
        $pnm = strtolower(trim((string) $partName));

        if ($pid === '' && $pno === '' && $pnm === '') {
            return null;
        }

        // listAll() sudah terurut dari yang paling baru (created_at DESC)
        foreach ($this->listAll() as $rep) {
            $path = trim((string) ($rep['sketch_path'] ?? ''));
            if ($path === '' || ! Storage::disk('local')->exists($path)) {
                continue;
            }

            $rPid = trim((string) ($rep['part_id'] ?? ''));
            $rPno = strtolower(trim((string) ($rep['part_no'] ?? '')));
            $rPnm = strtolower(trim((string) ($rep['part_name'] ?? '')));

            $matched = ($pid !== '' && $rPid !== '' && $pid === $rPid)
                || ($pno !== '' && $rPno !== '' && $pno === $rPno)
                || ($pnm !== '' && $rPnm !== '' && $pnm === $rPnm);

            if ($matched) {
                return [
                    'report_id' => (string) ($rep['id'] ?? ''),
                    'report_no' => (string) ($rep['report_no'] ?? ''),
                    'sketch_path' => $path,
                    'sketch_name' => (string) ($rep['sketch_name'] ?? basename($path)),
                ];
            }
        }

        return null;
    }
}
