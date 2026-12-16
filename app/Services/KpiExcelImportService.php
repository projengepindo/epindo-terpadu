<?php

namespace App\Services;

use App\Enums\Polarity;
use App\Models\Department;
use App\Models\Kpi;
use App\Models\ProductionLine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Import & template Excel (.xlsx/.xls) master KPI dengan pemeriksaan
 * kesamaan format header dan validasi data menyeluruh sebelum masuk database.
 */
class KpiExcelImportService
{
    /** @var list<string> */
    public const REQUIRED_HEADERS = [
        'department_code',
        'production_line_code',
        'code',
        'name',
        'perspective',
        'unit',
        'polarity',
        'weight',
        'default_target',
        'cap_percent',
        'frequency',
        'data_source',
        'formula_note',
        'is_active',
    ];

    /**
     * Unduh template Excel resmi berisi struktur kolom wajib + sheet Referensi.
     */
    public function downloadTemplate(?int $departmentId = null): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('KPI');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);

        // Baris 1: Header wajib (harus sama persis saat diimpor kembali)
        foreach (self::REQUIRED_HEADERS as $idx => $header) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $header);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count(self::REQUIRED_HEADERS));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $existingKpis = Kpi::with(['department', 'productionLine'])
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->orderBy('department_id')
            ->orderBy('sort_order')
            ->get();

        $rowNum = 2;
        if ($existingKpis->isNotEmpty()) {
            foreach ($existingKpis as $kpi) {
                $sheet->fromArray([
                    $kpi->department?->code ?? '',
                    $kpi->productionLine?->code ?? '',
                    $kpi->code,
                    $kpi->name,
                    $kpi->perspective,
                    $kpi->unit,
                    $kpi->polarity->value,
                    (float) $kpi->weight,
                    $kpi->default_target !== null ? (float) $kpi->default_target : '',
                    $kpi->cap_percent !== null ? (float) $kpi->cap_percent : (float) config('kpi.default_cap_percent', 120),
                    $kpi->frequency,
                    $kpi->data_source,
                    $kpi->formula_note ?? '',
                    $kpi->is_active ? 1 : 0,
                ], null, "A{$rowNum}");
                $rowNum++;
            }
        } else {
            $sampleDept = Department::active()->ordered()->first()?->code ?? 'PRD';
            $sheet->fromArray([
                $sampleDept, 'PZ6', 'PRD-01', 'Contoh KPI Produktivitas Line PZ6', 'internal',
                'DM2/MH', 'max', 20, 475, 120, 'monthly', 'erp', 'DM2 dibagi man-hour', 1,
            ], null, 'A2');
            $rowNum = 3;
        }

        $widths = [18, 20, 14, 38, 14, 12, 12, 10, 14, 12, 12, 14, 32, 10];
        foreach ($widths as $i => $w) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);
        }

        $sheet->getStyle("A1:{$lastCol}".($rowNum - 1))->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('CBD5E1');
        $sheet->freezePane('A2');

        // Sheet 2: Referensi kode yang valid di database
        $ref = $spreadsheet->createSheet();
        $ref->setTitle('Referensi');
        $ref->setCellValue('A1', 'Kode Departemen (department_code)');
        $ref->setCellValue('B1', 'Nama Departemen');
        $ref->setCellValue('D1', 'Kode Line (production_line_code)');
        $ref->setCellValue('E1', 'Nama Line');
        $ref->setCellValue('G1', 'Nilai Valid Lainnya');
        $ref->getStyle('A1:G1')->getFont()->setBold(true);

        $r = 2;
        foreach (Department::active()->ordered()->get() as $d) {
            $ref->setCellValue("A{$r}", $d->code);
            $ref->setCellValue("B{$r}", $d->name);
            $r++;
        }

        $r = 2;
        foreach (ProductionLine::active()->ordered()->get() as $l) {
            $ref->setCellValue("D{$r}", $l->code);
            $ref->setCellValue("E{$r}", $l->name);
            $r++;
        }

        $ref->setCellValue('G2', 'perspective: '.implode(', ', array_keys(config('kpi.perspectives', []))));
        $ref->setCellValue('G3', 'polarity: max, min, stabilize');
        $ref->setCellValue('G4', 'frequency: monthly, quarterly');
        $ref->setCellValue('G5', 'data_source: manual, import, api, machine, erp');
        $ref->setCellValue('G6', 'is_active: 1 (Aktif) atau 0 (Nonaktif)');
        $ref->setCellValue('G7', 'CATATAN: Jangan mengubah nama kolom baris 1 pada sheet KPI.');

        foreach (['A' => 28, 'B' => 30, 'D' => 28, 'E' => 22, 'G' => 54] as $col => $w) {
            $ref->getColumnDimension($col)->setWidth($w);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $filename = 'Template_Import_KPI_EPINDO.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Validasi format & isi file Excel KPI, lalu simpan ke database (bila bukan dry-run).
     * Bersifat atomik: bila ada 1 saja ketidakcocokan format atau data tidak valid,
     * TIDAK ADA baris yang dimasukkan ke database.
     *
     * @return array{
     *   ok: bool,
     *   dry_run: bool,
     *   total_rows: int,
     *   created: int,
     *   updated: int,
     *   errors: list<string>,
     *   warnings: list<string>
     * }
     */
    public function import(UploadedFile $file, bool $dryRun = false): array
    {
        $report = [
            'ok' => false,
            'dry_run' => $dryRun,
            'total_rows' => 0,
            'created' => 0,
            'updated' => 0,
            'errors' => [],
            'warnings' => [],
        ];

        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file->getRealPath());
        } catch (Throwable $e) {
            $report['errors'][] = 'File Excel tidak dapat dibaca: '.$e->getMessage();

            return $report;
        }

        $sheet = $spreadsheet->getSheetByName('KPI') ?? $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();
        $highestColIdx = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        // 1. Pemeriksaan kesamaan format header (Baris 1)
        $actualHeaders = [];
        for ($c = 1; $c <= max($highestColIdx, count(self::REQUIRED_HEADERS)); $c++) {
            $val = strtolower(trim((string) $sheet->getCell([$c, 1])->getValue()));
            if ($val !== '') {
                $actualHeaders[$c] = $val;
            }
        }

        $expectedOrdered = self::REQUIRED_HEADERS;
        $actualValues = array_values($actualHeaders);

        $missing = array_values(array_diff($expectedOrdered, $actualValues));
        $extra = array_values(array_diff($actualValues, $expectedOrdered));

        if ($missing !== [] || $extra !== [] || $actualValues !== $expectedOrdered) {
            if ($missing !== []) {
                $report['errors'][] = 'Format header tidak sesuai — kolom wajib hilang: '.implode(', ', $missing).'.';
            }
            if ($extra !== []) {
                $report['errors'][] = 'Format header tidak sesuai — kolom tidak dikenal: '.implode(', ', $extra).'.';
            }
            if ($missing === [] && $extra === [] && $actualValues !== $expectedOrdered) {
                $report['errors'][] = 'Urutan kolom header tidak sama dengan template resmi. Gunakan tombol "Download Template Excel".';
            }

            return $report;
        }

        // Map kolom berdasarkan nama header
        $colMap = array_flip($actualHeaders);

        // Muat master referensi untuk validasi data
        $departments = Department::all()->keyBy(fn (Department $d) => strtoupper(trim($d->code)));
        $lines = ProductionLine::all()->keyBy(fn (ProductionLine $l) => strtoupper(trim($l->code)));
        $validPerspectives = array_keys(config('kpi.perspectives', []));
        $validPolarities = array_map(fn (Polarity $p) => $p->value, Polarity::cases());
        $validFrequencies = ['monthly', 'quarterly'];
        $validSources = ['manual', 'import', 'api', 'machine', 'erp'];
        $defaultCap = (float) config('kpi.default_cap_percent', 120);

        $parsedRows = [];
        $seenKeys = [];

        // 2. Pemeriksaan seluruh baris data sebelum menyentuh database
        for ($r = 2; $r <= $highestRow; $r++) {
            $raw = [];
            $isEmpty = true;
            foreach (self::REQUIRED_HEADERS as $h) {
                $v = $sheet->getCell([$colMap[$h], $r])->getValue();
                $str = trim((string) ($v ?? ''));
                $raw[$h] = $str;
                if ($str !== '') {
                    $isEmpty = false;
                }
            }

            if ($isEmpty) {
                continue;
            }

            $report['total_rows']++;
            $rowErrors = [];

            // Departemen
            $deptCode = strtoupper($raw['department_code']);
            $dept = $departments->get($deptCode);
            if ($deptCode === '' || ! $dept) {
                $rowErrors[] = "department_code '{$raw['department_code']}' tidak ditemukan di master departemen";
            }

            // Line produksi (opsional)
            $lineId = null;
            if ($raw['production_line_code'] !== '') {
                $normLine = ProductionLine::normalizeErpCode($raw['production_line_code']) ?? strtoupper($raw['production_line_code']);
                $lineModel = $lines->get($normLine);
                if (! $lineModel) {
                    $rowErrors[] = "production_line_code '{$raw['production_line_code']}' tidak ditemukan di master line";
                } else {
                    $lineId = $lineModel->id;
                }
            }

            // Kode & Nama KPI
            $code = strtoupper($raw['code']);
            if ($code === '') {
                $rowErrors[] = 'code wajib diisi';
            } elseif (mb_strlen($code) > 40) {
                $rowErrors[] = 'code maksimal 40 karakter';
            }

            if ($raw['name'] === '') {
                $rowErrors[] = 'name wajib diisi';
            } elseif (mb_strlen($raw['name']) > 255) {
                $rowErrors[] = 'name maksimal 255 karakter';
            }

            // Cek duplikat dalam file Excel
            if ($dept && $code !== '') {
                $dupKey = $dept->id.'|'.$code;
                if (isset($seenKeys[$dupKey])) {
                    $rowErrors[] = "duplikat KPI ({$deptCode} / {$code}) — sudah muncul di baris {$seenKeys[$dupKey]}";
                } else {
                    $seenKeys[$dupKey] = $r;
                }
            }

            // Perspektif
            $perspective = strtolower($raw['perspective']);
            if (! in_array($perspective, $validPerspectives, true)) {
                $rowErrors[] = "perspective '{$raw['perspective']}' tidak valid (harus: ".implode('/', $validPerspectives).')';
            }

            // Satuan
            if ($raw['unit'] === '' || mb_strlen($raw['unit']) > 30) {
                $rowErrors[] = 'unit wajib diisi (maks 30 karakter)';
            }

            // Polaritas
            $polarity = strtolower($raw['polarity']);
            if (! in_array($polarity, $validPolarities, true)) {
                $rowErrors[] = "polarity '{$raw['polarity']}' tidak valid (harus: ".implode('/', $validPolarities).')';
            }

            // Bobot
            $weight = $this->parseNumber($raw['weight']);
            if ($weight === null || $weight < 0 || $weight > 100) {
                $rowErrors[] = "weight '{$raw['weight']}' harus angka 0–100";
            }

            // Target default (opsional)
            $defaultTarget = null;
            if ($raw['default_target'] !== '') {
                $defaultTarget = $this->parseNumber($raw['default_target']);
                if ($defaultTarget === null) {
                    $rowErrors[] = "default_target '{$raw['default_target']}' harus berupa angka";
                }
            }

            // Cap percent (opsional)
            $capPercent = $defaultCap;
            if ($raw['cap_percent'] !== '') {
                $capParsed = $this->parseNumber($raw['cap_percent']);
                if ($capParsed === null || $capParsed < 100 || $capParsed > 500) {
                    $rowErrors[] = "cap_percent '{$raw['cap_percent']}' harus angka 100–500";
                } else {
                    $capPercent = $capParsed;
                }
            }

            // Frekuensi & sumber data
            $frequency = strtolower($raw['frequency'] !== '' ? $raw['frequency'] : 'monthly');
            if (! in_array($frequency, $validFrequencies, true)) {
                $rowErrors[] = "frequency '{$raw['frequency']}' tidak valid (harus: monthly/quarterly)";
            }

            $dataSource = strtolower($raw['data_source'] !== '' ? $raw['data_source'] : 'manual');
            if (! in_array($dataSource, $validSources, true)) {
                $rowErrors[] = "data_source '{$raw['data_source']}' tidak valid (harus: ".implode('/', $validSources).')';
            }

            // Status aktif
            $isActive = $this->parseBool($raw['is_active']);
            if ($isActive === null) {
                $rowErrors[] = "is_active '{$raw['is_active']}' tidak valid (isi 1/0 atau ya/tidak)";
            }

            if ($rowErrors !== []) {
                $report['errors'][] = "Baris {$r}: ".implode('; ', $rowErrors).'.';

                continue;
            }

            $parsedRows[] = [
                'department_id' => $dept->id,
                'department_code' => $dept->code,
                'production_line_id' => $lineId,
                'code' => $code,
                'name' => $raw['name'],
                'perspective' => $perspective,
                'unit' => $raw['unit'],
                'polarity' => $polarity,
                'weight' => round((float) $weight, 2),
                'default_target' => $defaultTarget,
                'cap_percent' => round((float) $capPercent, 2),
                'frequency' => $frequency,
                'data_source' => $dataSource,
                'formula_note' => $raw['formula_note'] !== '' ? mb_substr($raw['formula_note'], 0, 255) : null,
                'is_active' => $isActive,
                'sort_order' => $r - 1,
            ];
        }

        if ($report['total_rows'] === 0) {
            $report['errors'][] = 'File Excel tidak memiliki baris data KPI (hanya header kosong).';

            return $report;
        }

        // Tolak seluruh impor jika ada 1 saja error validasi
        if ($report['errors'] !== []) {
            return $report;
        }

        // Hitung preview / eksekusi transaksi
        $existingMap = Kpi::query()
            ->whereIn('department_id', array_values(array_unique(array_column($parsedRows, 'department_id'))))
            ->get()
            ->keyBy(fn (Kpi $k) => $k->department_id.'|'.strtoupper($k->code));

        foreach ($parsedRows as $item) {
            $kKey = $item['department_id'].'|'.$item['code'];
            if ($existingMap->has($kKey)) {
                $report['updated']++;
            } else {
                $report['created']++;
            }
        }

        if (! $dryRun) {
            DB::transaction(function () use ($parsedRows) {
                foreach ($parsedRows as $item) {
                    Kpi::updateOrCreate(
                        [
                            'department_id' => $item['department_id'],
                            'code' => $item['code'],
                        ],
                        [
                            'production_line_id' => $item['production_line_id'],
                            'name' => $item['name'],
                            'perspective' => $item['perspective'],
                            'unit' => $item['unit'],
                            'polarity' => $item['polarity'],
                            'weight' => $item['weight'],
                            'default_target' => $item['default_target'],
                            'cap_percent' => $item['cap_percent'],
                            'frequency' => $item['frequency'],
                            'data_source' => $item['data_source'],
                            'formula_note' => $item['formula_note'],
                            'is_active' => $item['is_active'],
                            'sort_order' => $item['sort_order'],
                        ]
                    );
                }
            });
        }

        // Cek peringatan total bobot per departemen yang disentuh
        $touchedDeptIds = array_values(array_unique(array_column($parsedRows, 'department_id')));
        foreach ($touchedDeptIds as $deptId) {
            $deptModel = Department::find($deptId);
            if (! $deptModel) {
                continue;
            }
            $totalWeight = $dryRun
                ? collect($parsedRows)->where('department_id', $deptId)->where('is_active', true)->sum('weight')
                : (float) Kpi::where('department_id', $deptId)->where('is_active', true)->sum('weight');

            if (abs($totalWeight - 100.0) > 0.05) {
                $report['warnings'][] = sprintf(
                    'Total bobot KPI aktif departemen %s (%s) = %.2f%% (seharusnya 100%%).',
                    $deptModel->name,
                    $deptModel->code,
                    $totalWeight
                );
            }
        }

        $report['ok'] = true;

        return $report;
    }

    private function parseNumber(string $raw): ?float
    {
        $clean = str_replace(['%', ' '], '', trim($raw));
        if ($clean === '') {
            return null;
        }
        // Dukung format desimal koma Indonesia (mis. "12,5") jika tidak ada titik
        if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function parseBool(string $raw): ?bool
    {
        if ($raw === '') {
            return true;
        }

        return match (strtolower($raw)) {
            '1', 'true', 'ya', 'yes', 'aktif' => true,
            '0', 'false', 'tidak', 'no', 'nonaktif' => false,
            default => null,
        };
    }
}
