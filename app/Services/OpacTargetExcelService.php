<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Mengekspor OPAC Target KPI ke Excel (.xlsx) dengan tata letak dan warna
 * yang sama persis dengan halaman Print PDF (Form 5.6-1D, A4 Landscape).
 */
class OpacTargetExcelService
{
    public function download(array $data): StreamedResponse
    {
        $year = $data['year'];
        $scopeLabel = $data['scopeLabel'];
        $rows = $data['rows'];
        $opacPlan = $data['opacPlan'];
        $headerTexts = $data['headerTexts'];
        $signatories = $data['signatories'];
        $effectiveWeightTotal = $data['effectiveWeightTotal'];
        $isCombinedDivision = $data['isCombinedDivision'];
        $deptCount = $data['deptCount'];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle("OPAC {$year}");
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);

        // Lebar kolom A..R (diperlebar agar seluruh teks terbaca penuh)
        $widths = [
            'A' => 42, 'B' => 38, 'C' => 10, 'D' => 12, 'E' => 12, 'F' => 13,
        ];
        for ($c = 7; $c <= 18; $c++) {
            $widths[Coordinate::stringFromColumnIndex($c)] = 10;
        }
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // Header Box (Baris 1..3)
        $sheet->mergeCells('A1:A3')->setCellValue('A1', "EPINDO\nPT. Elektroplating\nSuperindo");
        $sheet->mergeCells('B1:C3')->setCellValue('B1', "OBJECT PLAN ACTIVITY {$year}");
        $sheet->mergeCells('D1:F1')->setCellValue('D1', 'Form : 5.6-1D · Hal : 1/1');
        $sheet->mergeCells('D2:F2')->setCellValue('D2', "Per : Jan s.d. Des {$year}");
        $sheet->mergeCells('D3:F3')->setCellValue('D3', "Unit : {$scopeLabel}");

        $sigCols = [
            'diketahui' => ['G', 'I', 'Diketahui'],
            'disetujui' => ['J', 'L', 'Disetujui'],
            'diperiksa' => ['M', 'O', 'Diperiksa'],
            'dibuat' => ['P', 'R', 'Dibuat'],
        ];
        foreach ($sigCols as $key => [$c1, $c2, $label]) {
            $s = $signatories[$key] ?? ['name' => '', 'title' => ''];
            $sheet->mergeCells("{$c1}1:{$c2}1")->setCellValue("{$c1}1", $label);
            $sheet->mergeCells("{$c1}2:{$c2}2")->setCellValue("{$c1}2", '');
            $sheet->mergeCells("{$c1}3:{$c2}3")->setCellValue("{$c1}3", "{$s['name']}\n{$s['title']}");
        }

        $sheet->getRowDimension(1)->setRowHeight(20);
        $sheet->getRowDimension(2)->setRowHeight(30);
        $unitLines = $this->estimateLines("Unit : {$scopeLabel}", 30);
        $sheet->getRowDimension(3)->setRowHeight(max(32, $unitLines * 14 + 8));

        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '1D4ED8']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('B1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('D1:F3')->applyFromArray([
            'font' => ['size' => 8.5],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('G1:R1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 8.5],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('G3:R3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Baris 4: VISI
        $vision = $opacPlan?->vision ?? 'Sustainable Growth Through Operational Excellence, Quality, and People Development | One Team - Transform & Grow Together';
        $sheet->mergeCells('A4:R4')->setCellValue('A4', "VISI : {$vision}");
        $visionLines = $this->estimateLines("VISI : {$vision}", 155);
        $sheet->getRowDimension(4)->setRowHeight(max(24, $visionLines * 15 + 6));
        $sheet->getStyle('A4:R4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C6E0B4']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Baris 5..6: Header Tabel
        $sheet->mergeCells('A5:A6')->setCellValue('A5', 'POLICY / CONDITION / CHALLENGE');
        $sheet->mergeCells('B5:B6')->setCellValue('B5', 'THEME (ITEM KPI)');
        $sheet->mergeCells('C5:C6')->setCellValue('C5', 'BOBOT');
        $sheet->mergeCells('D5:E5')->setCellValue('D5', 'LEVEL ACHIEVEMENT');
        $sheet->setCellValue('D6', $year - 1);
        $sheet->setCellValue('E6', $year);
        $sheet->mergeCells('F5:F6')->setCellValue('F5', 'Target / Aktual');
        $sheet->mergeCells('G5:R5')->setCellValue('G5', 'SCHEDULE (MONTH)');
        for ($m = 1; $m <= 12; $m++) {
            $col = Coordinate::stringFromColumnIndex(6 + $m);
            $sheet->setCellValue("{$col}6", $m);
        }
        $sheet->getRowDimension(5)->setRowHeight(22);
        $sheet->getRowDimension(6)->setRowHeight(20);
        $sheet->getStyle('A5:R6')->applyFromArray([
            'font' => ['bold' => true, 'size' => 8.5],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C6E0B4']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Baris Data KPI
        $startRow = 7;
        $rowCount = $rows->count();
        $endDataRow = $rowCount > 0 ? $startRow + ($rowCount * 2) - 1 : $startRow;

        $policyTxt = $headerTexts['policy'] ?: "1. Menjalankan target {$scopeLabel} sesuai standar mutu ISO 9001.\n2. Monitoring pencapaian target bulanan secara konsisten.\n3. Review akar masalah bila target tidak tercapai.";
        $condTxt = $headerTexts['condition'] ?: '1. Evaluasi capaian tahun '.($year - 1).".\n2. Pengendalian proses & biaya operasional.";
        $chalTxt = $headerTexts['challenge'] ?: "1. Mencapai 100% target KPI {$year}.\n2. Perbaikan berkelanjutan tiap bulan.";
        $colAText = "POLICY\n{$policyTxt}\n\nCURRENT CONDITION\n{$condTxt}\n\nCHALLENGE\n{$chalTxt}";

        if ($rowCount > 0) {
            $sheet->mergeCells("A{$startRow}:A{$endDataRow}")->setCellValue("A{$startRow}", $colAText);
            $sheet->getStyle("A{$startRow}")->applyFromArray([
                'font' => ['size' => 8],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);

            foreach ($rows->values() as $i => $row) {
                $k = $row['kpi'];
                $rT = $startRow + ($i * 2);
                $rA = $rT + 1;

                $isIntUnit = str_starts_with(strtoupper($k->code), 'PRD-')
                    || str_starts_with(strtoupper($k->code), 'NG-')
                    || strtolower(trim((string) $k->unit)) === 'ppm';
                $numFmt = $isIntUnit ? '#,##0' : '#,##0.00';
                $dec = $isIntUnit ? 0 : 2;

                // Cek apakah seluruh 12 target bulanan seragam (sama dengan target tahunan E).
                $monthlyTargets = [];
                for ($m = 1; $m <= 12; $m++) {
                    $t = $row['months'][$m]['target'] ?? null;
                    $monthlyTargets[$m] = $t !== null ? round((float) $t, $dec) : null;
                }
                $currYearTargetRounded = ($row['curr_year_target'] ?? null) !== null
                    ? round((float) $row['curr_year_target'], $dec)
                    : null;
                $uniformMonthly = $currYearTargetRounded !== null
                    && count(array_filter($monthlyTargets, fn ($v) => $v !== null)) === 12
                    && count(array_unique(array_map('strval', $monthlyTargets))) === 1;

                $kpiLabel = ($i + 1).". {$k->name}\n[{$k->code}] Satuan: {$k->unit}";
                $sheet->mergeCells("B{$rT}:B{$rA}")->setCellValue("B{$rT}", $kpiLabel);
                $sheet->mergeCells("C{$rT}:C{$rA}")->setCellValue("C{$rT}", round((float) $row['effective_weight'], 2).'%');
                $sheet->mergeCells("D{$rT}:D{$rA}")->setCellValue("D{$rT}", $row['prev_year_val'] !== null ? round((float) $row['prev_year_val'], $dec) : '');
                $sheet->setCellValue("E{$rT}", $currYearTargetRounded !== null ? $currYearTargetRounded : '');
                $sheet->setCellValue("E{$rA}", $row['curr_year_val'] !== null ? round((float) $row['curr_year_val'], $dec) : '');
                $sheet->getStyle("D{$rT}:E{$rA}")->getNumberFormat()->setFormatCode($numFmt);
                $sheet->getStyle("E{$rT}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 8.5],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF2CC']],
                ]);
                $sheet->getStyle("E{$rA}")->getFont()->setBold(true);
                if (! empty($row['curr_year_miss'])) {
                    $sheet->getStyle("E{$rA}")->getFont()->getColor()->setRGB('B91C1C');
                }

                $sheet->setCellValue("F{$rT}", 'Target');
                $sheet->setCellValue("F{$rA}", 'Aktual');

                $sheet->getStyle("B{$rT}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 8.5],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getStyle("C{$rT}:E{$rA}")->applyFromArray([
                    'font' => ['size' => 8.5],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("C{$rT}")->getFont()->setBold(true);
                $sheet->getStyle("F{$rT}:F{$rA}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 8.5],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("F{$rT}:R{$rT}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');

                for ($m = 1; $m <= 12; $m++) {
                    $col = Coordinate::stringFromColumnIndex(6 + $m);
                    $cellData = $row['months'][$m] ?? ['target' => null, 'actual' => null, 'miss' => false];
                    if ($uniformMonthly) {
                        // Jika target bulanan seragam, tautkan ke sel Target utama E agar ubah sekali langsung memperbarui 12 bulan.
                        $sheet->setCellValue("{$col}{$rT}", "=E{$rT}");
                    } elseif ($cellData['target'] !== null) {
                        $sheet->setCellValue("{$col}{$rT}", round((float) $cellData['target'], $dec));
                    }
                    if ($cellData['actual'] !== null) {
                        $sheet->setCellValue("{$col}{$rA}", round((float) $cellData['actual'], $dec));
                        if (! empty($cellData['miss'])) {
                            $sheet->getStyle("{$col}{$rA}")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
                        }
                    }
                    $sheet->getStyle("{$col}{$rT}:{$col}{$rA}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
                    $sheet->getStyle("{$col}{$rT}:{$col}{$rA}")->getNumberFormat()->setFormatCode($numFmt);
                }

                // Semua sel dibiarkan bebas diedit (tanpa proteksi sheet/workbook).

                $kpiLines = $this->estimateLines($kpiLabel, 34);
                $pairHeight = max(44, $kpiLines * 14 + 10);
                $hT = (int) ceil($pairHeight * 0.55);
                $hA = (int) ceil($pairHeight * 0.45);
                $sheet->getRowDimension($rT)->setRowHeight($hT);
                $sheet->getRowDimension($rA)->setRowHeight($hA);
            }

            // Pastikan tinggi gabungan seluruh baris KPI cukup untuk menampilkan seluruh teks Policy/Condition/Challenge di kolom A.
            $colALines = $this->estimateLines($colAText, 38);
            $neededColAHeight = $colALines * 13 + 16;
            $currentTotalHeight = 0;
            for ($r = $startRow; $r <= $endDataRow; $r++) {
                $currentTotalHeight += (float) $sheet->getRowDimension($r)->getRowHeight();
            }
            if ($neededColAHeight > $currentTotalHeight && $rowCount > 0) {
                $extraPerRow = ceil(($neededColAHeight - $currentTotalHeight) / ($rowCount * 2));
                for ($r = $startRow; $r <= $endDataRow; $r++) {
                    $cur = (float) $sheet->getRowDimension($r)->getRowHeight();
                    $sheet->getRowDimension($r)->setRowHeight($cur + $extraPerRow);
                }
            }
        }

        // Baris Total Bobot
        $totalRow = $endDataRow + 1;
        $totalLabel = $isCombinedDivision
            ? "TOTAL BOBOT (Dinormalisasi proporsional dari {$deptCount} departemen -> 100%)"
            : 'TOTAL BOBOT';
        $sheet->mergeCells("A{$totalRow}:B{$totalRow}")->setCellValue("A{$totalRow}", $totalLabel);
        $sheet->setCellValue("C{$totalRow}", round((float) $effectiveWeightTotal, 2).'%');
        $sheet->mergeCells("D{$totalRow}:R{$totalRow}")->setCellValue("D{$totalRow}", '');
        $sheet->getRowDimension($totalRow)->setRowHeight(22);
        $sheet->getStyle("A{$totalRow}:R{$totalRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 8.5],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E1F2']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Border seluruh tabel
        $sheet->getStyle("A1:R{$totalRow}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('334155');

        // File Excel bebas diedit tanpa kunci sheet maupun kunci struktur workbook.

        // Pengaturan cetak A4 Landscape muat 1 halaman lebar
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.25)->setBottom(0.25)->setLeft(0.25)->setRight(0.25);

        $safeScope = preg_replace('/[^A-Za-z0-9\-_]+/', '_', $scopeLabel);
        $filename = "OPAC_{$year}_{$safeScope}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function estimateLines(string $text, int $charsPerLine): int
    {
        $charsPerLine = max(10, $charsPerLine);
        $total = 0;

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [''] as $line) {
            $len = mb_strlen(trim($line));
            $total += max(1, (int) ceil($len / $charsPerLine));
        }

        return max(1, $total);
    }
}
