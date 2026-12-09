<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Parser Check Sheet Preventive Maintenance (format Excel FES-PWS EPINDO).
 *
 * Layout baku setiap sheet:
 *   No | Nama Mesin | Id Mesin | Item Chek | (Fasa) | Metode | Standart | Frekwensi | Tanggal 1..31 | Keterangan
 * Satu sheet dapat berisi beberapa halaman (header berulang), satu halaman = satu mesin.
 * Tanda ⃝ pada kolom tanggal = rencana pengecekan (planning) bulan berjalan.
 */
class PmChecksheetParser
{
    private const STOP_PATTERN = '/^(\*\s*)?(jugement|judgement|judgment|teknisi|senior\s*teknisi|catatan)/i';

    /**
     * @return array{title: ?string, period: ?string, machines: array<int, array<string, mixed>>}
     */
    public function parseFile(string $path, string $lineCode): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $title = null;
        $period = null;
        $machines = [];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $highestRow = min($sheet->getHighestDataRow(), 2000);
            $highestCol = $sheet->getHighestDataColumn();
            $rows = $sheet->rangeToArray('A1:'.$highestCol.$highestRow, null, true, false, false);
            $parsed = $this->parseSheet($rows, $lineCode, $sheet->getTitle());
            $title ??= $parsed['title'];
            $period ??= $parsed['period'];
            foreach ($parsed['machines'] as $m) {
                $machines[] = $m;
            }
        }

        $spreadsheet->disconnectWorksheets();

        return ['title' => $title, 'period' => $period, 'machines' => $machines];
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function parseSheet(array $rows, string $lineCode, string $sheetTitle): array
    {
        $title = null;
        $period = null;
        $docNo = null;
        $cols = null;          // posisi kolom header
        $dayCols = [];         // index kolom => tanggal
        $inData = false;
        $machines = [];
        $current = null;
        $group = null;
        $measureMode = false;
        $lastItem = null;

        $flush = function () use (&$current, &$machines) {
            if ($current && count($current['items']) > 0) {
                $machines[] = $current;
            }
            $current = null;
        };

        foreach ($rows as $idx => $row) {
            $cells = array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v)) : $v, $row);
            $nonEmpty = array_filter($cells, fn ($v) => $v !== null && $v !== '');
            if (! $nonEmpty) {
                continue;
            }

            foreach ($nonEmpty as $v) {
                if (! is_string($v)) {
                    continue;
                }
                if ($title === null && preg_match('/^CHE?C?K\s*SHEET/i', $v)) {
                    $title = $v;
                }
                if ($period === null && preg_match('/Bulan\s*:\s*(.+)$/i', $v, $pm)) {
                    $period = trim($pm[1]);
                }
                if (preg_match('/^FES[\s\-]?[A-Z]/i', $v)) {
                    $docNo = $v;
                    if ($current) {
                        $current['doc_no'] ??= $v;
                    }
                    foreach ($machines as &$mm) {
                        if ($mm['sheet'] === $sheetTitle) {
                            $mm['doc_no'] ??= $v;
                        }
                    }
                    unset($mm);
                }
            }

            // Deteksi baris header kolom
            $header = $this->detectHeader($cells);
            if ($header) {
                $cols = $header;
                $dayCols = [];
                $inData = false;
                continue;
            }
            if ($cols === null) {
                continue;
            }

            // Baris nomor tanggal (1..31) setelah header
            if (! $inData) {
                $days = [];
                foreach ($cells as $c => $v) {
                    if ($c >= $cols['tanggal'] && is_numeric($v) && (int) $v >= 1 && (int) $v <= 31 && (float) $v == (int) $v) {
                        $days[$c] = (int) $v;
                    }
                }
                if (count($days) >= 25) {
                    $dayCols = $days;
                    $inData = true;

                    continue;
                }
                // Baris "Mesin" lanjutan header (format PEN/GENERAL)
                if (count($nonEmpty) <= 2 && ! isset($nonEmpty[$cols['no']])) {
                    continue;
                }
            }

            $first = (string) ($cells[0] ?? '');
            if (preg_match(self::STOP_PATTERN, $first)) {
                $inData = false;
                $group = null;
                $measureMode = false;

                continue;
            }
            if (! $inData && ! $dayCols) {
                continue;
            }
            if (! $inData) {
                continue;
            }

            $name = $this->cell($cells, $cols['name']);
            $mid = $this->cell($cells, $cols['id']);
            $item = $this->cell($cells, $cols['item']);
            $phase = '';
            for ($c = $cols['item'] + 1; $c < $cols['metode']; $c++) {
                $pv = $this->cell($cells, $c);
                if ($pv !== '') {
                    $phase = $pv;
                }
            }
            $metode = $this->cell($cells, $cols['metode']);
            $std = '';
            for ($c = $cols['standar']; $c < $cols['frek']; $c++) {
                $sv = $this->cell($cells, $c);
                if ($sv !== '') {
                    $std = $std === '' ? $sv : $std.' '.$sv;
                }
            }
            $frek = $this->cell($cells, $cols['frek']);

            $planned = [];
            $hasMingguLabel = false;
            foreach ($dayCols as $c => $d) {
                $v = $cells[$c] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                if (is_string($v) && stripos($v, 'minggu') !== false) {
                    $hasMingguLabel = true;

                    continue;
                }
                $planned[] = $d;
            }

            if ($name !== '' && ! preg_match('/^(no|nama mesin)$/i', $name)) {
                if (! $current || $current['name'] !== $name) {
                    $flush();
                    $current = [
                        'line_code' => $lineCode,
                        'sheet' => $sheetTitle,
                        'doc_no' => null,
                        'name' => $name,
                        'machine_no' => null,
                        'items' => [],
                    ];
                    $group = null;
                    $measureMode = false;
                    $lastItem = null;
                }
            }
            if (! $current) {
                // Item tanpa nama mesin di awal halaman: pakai judul sheet
                if ($item === '' && $metode === '' && $std === '') {
                    continue;
                }
                $current = [
                    'line_code' => $lineCode,
                    'sheet' => $sheetTitle,
                    'doc_no' => null,
                    'name' => strtoupper($sheetTitle),
                    'machine_no' => null,
                    'items' => [],
                ];
            }
            if ($mid !== '' && ! $current['machine_no'] && ! preg_match('/^(id|mesin|no\.? mesin)$/i', $mid)) {
                $current['machine_no'] = trim(str_replace(['(', ')'], '', $mid));
            }

            $hasSpec = $metode !== '' || $std !== '' || $frek !== '';

            if ($hasMingguLabel || ($item !== '' && ! $hasSpec && $phase === '' && ! ($measureMode && $lastItem))) {
                // Baris judul grup item (mis. "Motor F- R", "Komponen", "MOTOR U/D  Minggu 1..4")
                if ($item !== '') {
                    $group = rtrim($item, ': ');
                }
                $measureMode = $hasMingguLabel;
                $lastItem = null;

                continue;
            }

            if ($item === '' && ! $hasSpec && $phase === '') {
                continue;
            }

            $baseItem = $item !== '' ? $item : ($lastItem['base'] ?? ($group ?? 'Pemeriksaan'));
            if ($measureMode && $item !== '' && ! $hasSpec && $lastItem) {
                // R / S / T lanjutan pengukuran: warisi metode & standar
                $metode = $lastItem['metode'];
                $std = $lastItem['standar'];
                $frek = $lastItem['frequency_label'];
            }
            if ($metode === '' && $lastItem && $item === '') {
                $metode = $lastItem['metode'];
            }
            if ($frek === '') {
                $frek = $lastItem['frequency_label'] ?? '1 bln';
            }

            $label = $baseItem;
            if ($group && ! str_contains(strtolower($label), strtolower($group))) {
                $label = $group.' — '.$label;
            }
            if ($phase !== '') {
                $label .= ' ('.$phase.')';
            }

            $isMeasure = $measureMode
                || (bool) preg_match('/tang\s*amp|ampere|thermo|gauge|meter|sigmat|mal\b|\d/i', $metode.' '.$std);

            $entry = [
                'no' => is_numeric($cells[$cols['no']] ?? null) ? (int) $cells[$cols['no']] : null,
                'group' => $group,
                'item' => $label,
                'base' => $baseItem,
                'phase' => $phase !== '' ? $phase : null,
                'metode' => $metode,
                'standar' => $std,
                'frequency_label' => $frek,
                'frequency_days' => $this->frequencyDays($frek),
                'planned_days' => $planned,
                'is_measurement' => $isMeasure,
            ];
            $current['items'][] = $entry;
            $lastItem = $entry;
        }

        $flush();

        foreach ($machines as &$m) {
            $m['doc_no'] ??= $docNo;
        }
        unset($m);

        return ['title' => $title, 'period' => $period, 'machines' => $machines];
    }

    public function frequencyDays(string $label): int
    {
        $l = strtolower($label);
        if (preg_match('/(\d+)\s*(hr|hari|day)/', $l, $m)) {
            return max(1, (int) $m[1]);
        }
        if (preg_match('/(\d+)\s*(mg|minggu|week)/', $l, $m)) {
            return 7 * max(1, (int) $m[1]);
        }
        if (preg_match('/(\d+)\s*(bl|bulan|month)/', $l, $m)) {
            return 30 * max(1, (int) $m[1]);
        }
        if (preg_match('/(\d+)\s*(th|tahun|year)/', $l, $m)) {
            return 365 * max(1, (int) $m[1]);
        }
        if (str_contains($l, 'harian')) {
            return 1;
        }
        if (str_contains($l, 'mingg')) {
            return 7;
        }

        return 30;
    }

    public static function frequencyLabel(int $days): string
    {
        return match (true) {
            $days <= 1 => 'Harian',
            $days <= 7 => 'Mingguan',
            $days <= 14 => '2 Mingguan',
            $days <= 31 => 'Bulanan',
            $days <= 60 => '2 Bulanan',
            $days <= 92 => 'Triwulan',
            $days <= 186 => 'Semesteran',
            default => 'Tahunan',
        };
    }

    private function cell(array $cells, ?int $col): string
    {
        if ($col === null) {
            return '';
        }
        $v = $cells[$col] ?? null;
        if ($v === null) {
            return '';
        }
        if (is_float($v)) {
            $v = rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
        }

        return trim((string) $v);
    }

    /**
     * @return array<string, int>|null
     */
    private function detectHeader(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $c => $v) {
            if (! is_string($v) || $v === '') {
                continue;
            }
            $t = strtolower($v);
            if (! isset($map['no']) && $t === 'no') {
                $map['no'] = $c;
            } elseif (! isset($map['name']) && str_contains($t, 'nama mesin')) {
                $map['name'] = $c;
            } elseif (! isset($map['id']) && preg_match('/^(id|id mesin|no\.? mesin)$/', $t)) {
                $map['id'] = $c;
            } elseif (! isset($map['item']) && str_starts_with($t, 'item')) {
                $map['item'] = $c;
            } elseif (! isset($map['metode']) && str_starts_with($t, 'metode')) {
                $map['metode'] = $c;
            } elseif (! isset($map['standar']) && str_starts_with($t, 'standar')) {
                $map['standar'] = $c;
            } elseif (! isset($map['frek']) && str_starts_with($t, 'frek')) {
                $map['frek'] = $c;
            } elseif (! isset($map['tanggal']) && str_starts_with($t, 'tanggal')) {
                $map['tanggal'] = $c;
            }
        }

        foreach (['no', 'name', 'item', 'metode', 'standar', 'frek', 'tanggal'] as $k) {
            if (! isset($map[$k])) {
                return null;
            }
        }
        $map['id'] ??= $map['name'] + 2;

        return $map;
    }
}
