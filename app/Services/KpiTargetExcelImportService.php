<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Import & template Excel (.xlsx/.xls) untuk Target KPI Tahunan (12 bulan).
 *
 * Mendukung 2 format resmi:
 *  1. Template Target KPI Tahunan (16 kolom: department_code, kpi_code, kpi_name, unit, jan..des)
 *  2. File hasil Export Excel OPAC (Form 5.6-1D) — membaca baris Target (G..R, mendukung rumus =E7)
 *
 * Seluruh format dan isi diperiksa dulu sebelum dimasukkan ke database (atomik).
 */
class KpiTargetExcelImportService
{
    /** @var list<string> */
    public const REQUIRED_HEADERS = [
        'department_code',
        'kpi_code',
        'kpi_name',
        'unit',
        'jan',
        'feb',
        'mar',
        'apr',
        'mei',
        'jun',
        'jul',
        'agu',
        'sep',
        'okt',
        'nov',
        'des',
    ];

    /** @var array<int, string> */
    public const MONTH_KEYS = [
        1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr',
        5 => 'mei', 6 => 'jun', 7 => 'jul', 8 => 'agu',
        9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des',
    ];

    /**
     * Unduh template Excel Target KPI Tahunan berisi 12 bulan untuk tahun terpilih.
     *
     * @param  Collection<int, Kpi>  $kpis
     * @param  array<int, array<int, float|null>>  $targetsByKpiMonth
     */
    public function downloadTemplate(int $year, Collection $kpis, array $targetsByKpiMonth = []): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle("Target_KPI_{$year}");
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);

        foreach (self::REQUIRED_HEADERS as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $h);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count(self::REQUIRED_HEADERS));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $r = 2;
        foreach ($kpis as $kpi) {
            $rowVals = [
                $kpi->department?->code ?? '',
                $kpi->code,
                $kpi->name,
                $kpi->unit,
            ];
            for ($m = 1; $m <= 12; $m++) {
                $val = $targetsByKpiMonth[$kpi->id][$m] ?? ($kpi->default_target !== null ? (float) $kpi->default_target : null);
                $rowVals[] = $val !== null ? (float) $val : '';
            }
            $sheet->fromArray($rowVals, null, "A{$r}");
            $r++;
        }

        $widths = [18, 14, 38, 12, 10, 10, 10, 10, 10, 10, 10, 10, 10, 10, 10, 10];
        foreach ($widths as $i => $w) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);
        }

        if ($r > 2) {
            $sheet->getStyle("E2:{$lastCol}".($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        $sheet->getStyle("A1:{$lastCol}".max(2, $r - 1))->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('CBD5E1');
        $sheet->freezePane('E2');

        $filename = "Template_Target_KPI_{$year}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Validasi format & isi file Excel Target KPI Tahunan, lalu simpan ke database (atomik).
     *
     * @param  list<int>|null  $allowedDeptIds  null = semua departemen diizinkan
     * @return array{
     *   ok: bool,
     *   dry_run: bool,
     *   format: string,
     *   total_kpis: int,
     *   total_cells: int,
     *   errors: list<string>
     * }
     */
    public function import(UploadedFile $file, int $year, bool $dryRun = false, ?array $allowedDeptIds = null): array
    {
        $report = [
            'ok' => false,
            'dry_run' => $dryRun,
            'format' => 'unknown',
            'total_kpis' => 0,
            'total_cells' => 0,
            'errors' => [],
        ];

        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            // Tidak setReadDataOnly(true) agar rumus =E7 di file Export OPAC dapat dievaluasi nilainya.
            $spreadsheet = $reader->load($file->getRealPath());
        } catch (Throwable $e) {
            $report['errors'][] = 'File Excel tidak dapat dibaca: '.$e->getMessage();

            return $report;
        }

        $sheet = $spreadsheet->getActiveSheet();

        if ($this->isOpacFormat($sheet)) {
            $report['format'] = 'opac_form';
            $parsed = $this->parseOpacSheet($sheet, $allowedDeptIds, $report);
        } else {
            $report['format'] = 'template';
            $parsed = $this->parseTemplateSheet($sheet, $allowedDeptIds, $report);
        }

        if ($report['errors'] !== []) {
            return $report;
        }

        if ($parsed === []) {
            $report['errors'][] = 'Tidak ada baris target KPI yang terisi pada file Excel.';

            return $report;
        }

        $report['total_kpis'] = count($parsed);
        foreach ($parsed as $item) {
            $report['total_cells'] += count($item['months']);
        }

        if (! $dryRun) {
            DB::transaction(function () use ($parsed, $year) {
                $periods = [];
                for ($m = 1; $m <= 12; $m++) {
                    $periods[$m] = KpiPeriod::forDate($year, $m);
                }

                foreach ($parsed as $item) {
                    foreach ($item['months'] as $m => $val) {
                        if ($periods[$m]->status === \App\Enums\PeriodStatus::Locked) {
                            continue;
                        }
                        KpiTarget::updateOrCreate(
                            [
                                'kpi_id' => $item['kpi']->id,
                                'kpi_period_id' => $periods[$m]->id,
                            ],
                            [
                                'target_value' => $val,
                            ]
                        );
                    }
                }
            });
        }

        $report['ok'] = true;

        return $report;
    }

    private function isOpacFormat(Worksheet $sheet): bool
    {
        $b5 = strtoupper(trim((string) $sheet->getCell('B5')->getValue()));
        $f5 = strtoupper(trim((string) $sheet->getCell('F5')->getValue()));
        $g5 = strtoupper(trim((string) $sheet->getCell('G5')->getValue()));

        return str_contains($b5, 'THEME') && str_contains($f5, 'TARGET') && str_contains($g5, 'SCHEDULE');
    }

    /**
     * @param  list<int>|null  $allowedDeptIds
     * @param  array<string, mixed>  $report
     * @return list<array{kpi: Kpi, months: array<int, float>}>
     */
    private function parseTemplateSheet(Worksheet $sheet, ?array $allowedDeptIds, array &$report): array
    {
        $highestRow = $sheet->getHighestRow();
        $highestColIdx = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        $actualHeaders = [];
        for ($c = 1; $c <= max($highestColIdx, count(self::REQUIRED_HEADERS)); $c++) {
            $val = strtolower(trim((string) $sheet->getCell([$c, 1])->getValue()));
            if ($val !== '') {
                $actualHeaders[$c] = $val;
            }
        }

        $expected = self::REQUIRED_HEADERS;
        $actualVals = array_values($actualHeaders);
        $missing = array_values(array_diff($expected, $actualVals));
        $extra = array_values(array_diff($actualVals, $expected));

        if ($missing !== [] || $extra !== [] || $actualVals !== $expected) {
            if ($missing !== []) {
                $report['errors'][] = 'Format header tidak sesuai template Target KPI — kolom wajib hilang: '.implode(', ', $missing).'.';
            }
            if ($extra !== []) {
                $report['errors'][] = 'Format header tidak sesuai — kolom tidak dikenal: '.implode(', ', $extra).'.';
            }
            if ($missing === [] && $extra === [] && $actualVals !== $expected) {
                $report['errors'][] = 'Urutan kolom header tidak sama dengan Template Target KPI. Gunakan tombol "Template Excel" atau file Export Excel OPAC.';
            }

            return [];
        }

        $colMap = array_flip($actualHeaders);
        $departments = Department::all()->keyBy(fn (Department $d) => strtoupper(trim($d->code)));
        $kpisByDeptCode = Kpi::with('department')->get()->keyBy(fn (Kpi $k) => $k->department_id.'|'.strtoupper(trim($k->code)));

        $parsed = [];
        $seenKpiIds = [];

        for ($r = 2; $r <= $highestRow; $r++) {
            $deptCode = strtoupper(trim((string) ($sheet->getCell([$colMap['department_code'], $r])->getValue() ?? '')));
            $kpiCode = strtoupper(trim((string) ($sheet->getCell([$colMap['kpi_code'], $r])->getValue() ?? '')));

            $allEmpty = $deptCode === '' && $kpiCode === '';
            if ($allEmpty) {
                foreach (self::MONTH_KEYS as $mk) {
                    if (trim((string) ($sheet->getCell([$colMap[$mk], $r])->getCalculatedValue() ?? '')) !== '') {
                        $allEmpty = false;
                        break;
                    }
                }
                if ($allEmpty) {
                    continue;
                }
            }

            $rowErrors = [];
            $dept = $departments->get($deptCode);
            if ($deptCode === '' || ! $dept) {
                $rowErrors[] = "department_code '{$deptCode}' tidak ditemukan di database";
            }

            $kpi = ($dept && $kpiCode !== '') ? $kpisByDeptCode->get($dept->id.'|'.$kpiCode) : null;
            if ($kpiCode === '') {
                $rowErrors[] = 'kpi_code wajib diisi';
            } elseif ($dept && ! $kpi) {
                $rowErrors[] = "KPI '{$kpiCode}' tidak ditemukan pada departemen '{$deptCode}'";
            }

            if ($kpi && $allowedDeptIds !== null && ! in_array((int) $kpi->department_id, $allowedDeptIds, true)) {
                $rowErrors[] = "Anda tidak memiliki izin mengubah target KPI departemen '{$deptCode}'";
            }

            if ($kpi) {
                if (isset($seenKpiIds[$kpi->id])) {
                    $rowErrors[] = "duplikat KPI '{$kpiCode}' (sudah muncul di baris {$seenKpiIds[$kpi->id]})";
                } else {
                    $seenKpiIds[$kpi->id] = $r;
                }
            }

            $months = [];
            foreach (self::MONTH_KEYS as $mNum => $mk) {
                $rawVal = trim((string) ($sheet->getCell([$colMap[$mk], $r])->getCalculatedValue() ?? ''));
                if ($rawVal === '') {
                    continue;
                }
                $num = $this->parseNumber($rawVal);
                if ($num === null) {
                    $rowErrors[] = "bulan {$mk} ('{$rawVal}') bukan angka yang valid";
                } else {
                    $months[$mNum] = $num;
                }
            }

            if ($rowErrors !== []) {
                $report['errors'][] = "Baris {$r}: ".implode('; ', $rowErrors).'.';

                continue;
            }

            if ($kpi && $months !== []) {
                $parsed[] = ['kpi' => $kpi, 'months' => $months];
            }
        }

        return $parsed;
    }

    /**
     * Parse file hasil Export Excel OPAC (Form 5.6-1D) — hanya membaca baris Target (G..R).
     *
     * @param  list<int>|null  $allowedDeptIds
     * @param  array<string, mixed>  $report
     * @return list<array{kpi: Kpi, months: array<int, float>}>
     */
    private function parseOpacSheet(Worksheet $sheet, ?array $allowedDeptIds, array &$report): array
    {
        // Validasi header bulan 1..12 di G6..R6
        for ($m = 1; $m <= 12; $m++) {
            $col = Coordinate::stringFromColumnIndex(6 + $m);
            $val = trim((string) $sheet->getCell("{$col}6")->getValue());
            if ($val !== (string) $m) {
                $report['errors'][] = "Format OPAC tidak sesuai: kolom {$col}6 harus berisi angka bulan {$m} (terbaca '{$val}').";

                return [];
            }
        }

        $kpisByCode = Kpi::with('department')->get()->groupBy(fn (Kpi $k) => strtoupper(trim($k->code)));
        $highestRow = $sheet->getHighestRow();
        $parsed = [];
        $seenKpiIds = [];

        for ($r = 7; $r <= $highestRow; $r++) {
            $rowType = strtolower(trim((string) $sheet->getCell("F{$r}")->getValue()));
            if ($rowType !== 'target') {
                continue;
            }

            $label = trim((string) $sheet->getCell("B{$r}")->getValue());
            if (! preg_match('/\[([A-Za-z0-9\-_]+)\]/', $label, $match)) {
                $report['errors'][] = "Baris {$r}: kode KPI dalam tanda [...] tidak ditemukan pada kolom B ('{$label}').";

                continue;
            }

            $code = strtoupper($match[1]);
            $matches = $kpisByCode->get($code);
            if (! $matches || $matches->isEmpty()) {
                $report['errors'][] = "Baris {$r}: kode KPI '{$code}' tidak ditemukan di database.";

                continue;
            }
            if ($matches->count() > 1) {
                $report['errors'][] = "Baris {$r}: kode KPI '{$code}' dipakai di lebih dari satu departemen; gunakan Template Excel (dengan department_code).";

                continue;
            }

            /** @var Kpi $kpi */
            $kpi = $matches->first();

            if ($allowedDeptIds !== null && ! in_array((int) $kpi->department_id, $allowedDeptIds, true)) {
                $report['errors'][] = "Baris {$r}: Anda tidak memiliki izin mengubah target KPI '{$code}'.";

                continue;
            }

            if (isset($seenKpiIds[$kpi->id])) {
                $report['errors'][] = "Baris {$r}: duplikat KPI '{$code}' dalam file OPAC.";

                continue;
            }
            $seenKpiIds[$kpi->id] = $r;

            $months = [];
            $rowErrors = [];
            for ($m = 1; $m <= 12; $m++) {
                $col = Coordinate::stringFromColumnIndex(6 + $m);
                $rawVal = trim((string) ($sheet->getCell("{$col}{$r}")->getCalculatedValue() ?? ''));
                if ($rawVal === '') {
                    continue;
                }
                $num = $this->parseNumber($rawVal);
                if ($num === null) {
                    $rowErrors[] = "bulan {$m} ('{$rawVal}') bukan angka yang valid";
                } else {
                    $months[$m] = $num;
                }
            }

            if ($rowErrors !== []) {
                $report['errors'][] = "Baris {$r} ({$code}): ".implode('; ', $rowErrors).'.';

                continue;
            }

            if ($months !== []) {
                $parsed[] = ['kpi' => $kpi, 'months' => $months];
            }
        }

        return $parsed;
    }

    private function parseNumber(string $raw): ?float
    {
        $clean = str_replace(['%', ' '], '', trim($raw));
        if ($clean === '') {
            return null;
        }
        if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }
}
