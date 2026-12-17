<?php

namespace App\Services;

use App\Models\QaTestSchedule;
use App\Models\SolutionAnalysisItem;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export Excel (.xlsx) resmi untuk modul QA Schedule:
 * 1. Schedule Kalibrasi Eksternal / Verifikasi Internal (FES-PQA-0-002) + Sheet Proyeksi & Realisasi Budget.
 * 2. Rekap Bulanan Pengujian QA (SST, Thickness, CASS, Analisa Larutan).
 */
class QaExcelExportService
{
    private const MONTHS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Ags', 9 => 'Sept', 10 => 'Okt', 11 => 'Nop', 12 => 'Des',
    ];

    public function __construct(private readonly InstrumentCalibrationService $calibrationService) {}

    /**
     * Export Schedule Kalibrasi / Verifikasi (FES-PQA-0-002) + Sheet Budget Tahunan ke .xlsx.
     */
    public function exportCalibrationWorkbook(int $year, string $type = 'calibration', ?string $location = null): StreamedResponse
    {
        $type = $type === 'verification' ? 'verification' : 'calibration';
        $matrix = $this->calibrationService->buildAnnualMatrix($year, $type, $location);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($type === 'verification' ? 'Verifikasi Internal' : 'Kalibrasi Eksternal');

        $titleText = $type === 'verification'
            ? "SCHEDULE VERIFIKASI INTERNAL ALAT UKUR — TAHUN {$year} (FES-PQA-0-002)"
            : "SCHEDULE KALIBRASI EKSTERNAL ALAT UKUR — TAHUN {$year} (FES-PQA-0-002)";

        $sheet->setCellValue('A1', $titleText);
        $sheet->mergeCells('A1:U1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->setCellValue('A2', 'ISO 9001 & 14001 | PT. Elektroplating Superindo | Line/Dept: PQA'.($location ? " ({$location})" : ''));
        $sheet->mergeCells('A2:U2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);

        $headers = $type === 'verification'
            ? ['No', 'Kode', 'Nama Alat Ukur', 'Merek', 'Model', 'No Seri', 'Tempat', 'PIC', 'Periode', 'Masa Kadaluarsa']
            : ['No', 'Kode', 'Nama Alat Ukur', 'Merek', 'No Seri / Range', 'Tempat', 'PIC', 'Periode', 'Aktual Kalibrasi', 'Next Kalibrasi'];

        foreach (self::MONTHS as $mLbl) {
            $headers[] = $mLbl;
        }
        $headers[] = 'Est. Biaya (Rp)';

        $colIdx = 1;
        foreach ($headers as $h) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $sheet->setCellValue("{$colLetter}4", $h);
            $colIdx++;
        }
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '1F2937']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(24);

        $rowNum = 5;
        foreach ($matrix['rows'] as $row) {
            $inst = $row['instrument'];
            $baseVals = $type === 'verification'
                ? [
                    $row['no'],
                    $inst->code,
                    $inst->name,
                    $inst->brand ?: '-',
                    $inst->model ?: '~',
                    $inst->serial_number ?: '~',
                    $inst->location ?: $inst->line_code ?: '-',
                    $inst->pic_name ?: '-',
                    $inst->effectiveVerificationMonths().' Bln',
                    $inst->next_verification_due?->format('d-M-Y') ?? '-',
                ]
                : [
                    $row['no'],
                    $inst->code,
                    $inst->name,
                    $inst->brand ?: '~',
                    $inst->serial_number ?: $inst->range_text ?: '-',
                    $inst->location ?: $inst->line_code ?: '-',
                    $inst->pic_name ?: '-',
                    $inst->effectiveCalibrationMonths().' Bln',
                    $inst->last_calibrated_at?->format('d/m/Y') ?? '-',
                    $inst->next_calibration_due?->format('d/m/Y') ?? '-',
                ];

            $c = 1;
            foreach ($baseVals as $v) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c++);
                $sheet->setCellValue("{$col}{$rowNum}", $v);
            }

            for ($m = 1; $m <= 12; $m++) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c++);
                $cell = $row['months'][$m] ?? [];
                $mark = '';
                $bg = null;
                if (! empty($cell['fail'])) {
                    $mark = 'NG';
                    $bg = 'DC2626';
                } elseif (! empty($cell['actual'])) {
                    $mark = 'OK';
                    $bg = '22C55E';
                } elseif (! empty($cell['reschedule'])) {
                    $mark = 'R';
                    $bg = 'F59E0B';
                } elseif (! empty($cell['plan'])) {
                    $mark = 'P';
                    $bg = '3B82F6';
                }
                $sheet->setCellValue("{$col}{$rowNum}", $mark);
                if ($bg !== null) {
                    $sheet->getStyle("{$col}{$rowNum}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 8, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                }
            }

            $costCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->setCellValue("{$costCol}{$rowNum}", (float) ($inst->estimated_cost ?? 0));
            $sheet->getStyle("{$costCol}{$rowNum}")->getNumberFormat()->setFormatCode('#,##0');

            $rowNum++;
        }

        if ($rowNum > 5) {
            $lastDataRow = $rowNum - 1;
            $sheet->getStyle("A5:{$lastCol}{$lastDataRow}")->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
            $sheet->getStyle("A5:{$lastCol}{$lastDataRow}")->getFont()->setSize(9);
        }

        foreach (['A' => 5, 'B' => 13, 'C' => 24, 'D' => 14, 'E' => 15, 'F' => 15, 'G' => 14, 'H' => 16, 'I' => 13, 'J' => 13] as $colL => $w) {
            $sheet->getColumnDimension($colL)->setWidth($w);
        }
        for ($mCol = 11; $mCol <= 22; $mCol++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($mCol))->setWidth(5.5);
        }
        $sheet->getColumnDimension($lastCol)->setWidth(15);

        // Sheet 2: Proyeksi & Realisasi Budget Kalibrasi Tahunan (untuk pengajuan budget project-epindo)
        $budgetSheet = $spreadsheet->createSheet();
        $budgetSheet->setTitle("Budget {$year}");
        $budgetSheet->setCellValue('A1', "PROYEKSI & REALISASI BUDGET KALIBRASI EKSTERNAL TAHUN {$year} (DIVISI MS-QA-QC)");
        $budgetSheet->mergeCells('A1:E1');
        $budgetSheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $budgetHeaders = ['Bulan', 'Jumlah Alat Jatuh Tempo', 'Estimasi Budget (Rp)', 'Realisasi Biaya (Rp)', 'Selisih (Rp)'];
        foreach ($budgetHeaders as $idx => $bh) {
            $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $budgetSheet->setCellValue("{$colL}3", $bh);
        }
        $budgetSheet->getStyle('A3:E3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $calMatrixForBudget = $type === 'calibration'
            ? $matrix
            : $this->calibrationService->buildAnnualMatrix($year, 'calibration', $location);

        $bRow = 4;
        foreach (self::MONTHS as $mNum => $mLbl) {
            $b = $calMatrixForBudget['budget']['by_month'][$mNum] ?? ['count' => 0, 'estimated' => 0, 'actual' => 0];
            $est = (float) ($b['estimated'] ?? 0);
            $act = (float) ($b['actual'] ?? 0);
            $budgetSheet->setCellValue("A{$bRow}", "{$mLbl} {$year}");
            $budgetSheet->setCellValue("B{$bRow}", (int) ($b['count'] ?? 0));
            $budgetSheet->setCellValue("C{$bRow}", $est);
            $budgetSheet->setCellValue("D{$bRow}", $act);
            $budgetSheet->setCellValue("E{$bRow}", $est - $act);
            $budgetSheet->getStyle("C{$bRow}:E{$bRow}")->getNumberFormat()->setFormatCode('#,##0');
            $bRow++;
        }

        $budgetSheet->setCellValue("A{$bRow}", "TOTAL TAHUN {$year}");
        $budgetSheet->setCellValue("B{$bRow}", '=SUM(B4:B15)');
        $budgetSheet->setCellValue("C{$bRow}", '=SUM(C4:C15)');
        $budgetSheet->setCellValue("D{$bRow}", '=SUM(D4:D15)');
        $budgetSheet->setCellValue("E{$bRow}", '=SUM(E4:E15)');
        $budgetSheet->getStyle("A{$bRow}:E{$bRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCFCE7']],
        ]);
        $budgetSheet->getStyle("C{$bRow}:E{$bRow}")->getNumberFormat()->setFormatCode('#,##0');
        $budgetSheet->getStyle("A4:E{$bRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (['A' => 16, 'B' => 24, 'C' => 22, 'D' => 22, 'E' => 20] as $colL => $w) {
            $budgetSheet->getColumnDimension($colL)->setWidth($w);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = sprintf('FES-PQA-0-002_%s_%d.xlsx', $type === 'verification' ? 'Verifikasi_Internal' : 'Kalibrasi_Eksternal', $year);

        return $this->streamSpreadsheet($spreadsheet, $filename);
    }

    /**
     * Export Rekap Bulanan QA Schedule (SST, Thickness, CASS, atau Analisa Larutan) ke .xlsx.
     */
    public function exportMonthlyQaRecap(string $tab, int $year, int $month, ?string $lineFilter = null): StreamedResponse
    {
        $from = Carbon::create($year, $month, 1)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $monthName = self::MONTHS[$month] ?? (string) $month;

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(strtoupper($tab)." {$monthName} {$year}");

        $sheet->setCellValue('A1', sprintf('REKAP BULANAN QA %s — %s %d%s', strtoupper($tab), strtoupper($monthName), $year, $lineFilter ? " (LINE {$lineFilter})" : ''));
        $sheet->mergeCells('A1:I1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        if ($tab === 'analisa') {
            $headers = ['No', 'Tanggal', 'Line', 'Proses', 'Check Point', 'Parameter', 'Nilai Aktual', 'Verdict', 'Status'];
            foreach ($headers as $i => $h) {
                $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                $sheet->setCellValue("{$colL}3", $h);
            }
            $sheet->getStyle('A3:I3')->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            $items = SolutionAnalysisItem::with('schedule')
                ->whereBetween('test_date', [$from->toDateString(), $to->toDateString()])
                ->whereHas('schedule', function ($q) use ($lineFilter) {
                    $q->where('is_active', true);
                    if ($lineFilter) {
                        $q->where('line_code', $lineFilter);
                    }
                })
                ->orderBy('test_date')
                ->orderBy('solution_analysis_schedule_id')
                ->get();

            $r = 4;
            foreach ($items as $idx => $it) {
                $sheet->setCellValue("A{$r}", $idx + 1);
                $sheet->setCellValue("B{$r}", $it->test_date?->format('d-m-Y') ?? '-');
                $sheet->setCellValue("C{$r}", $it->schedule?->line_code ?? '-');
                $sheet->setCellValue("D{$r}", $it->schedule?->process_name ?? '-');
                $sheet->setCellValue("E{$r}", $it->schedule?->check_point ?? '-');
                $sheet->setCellValue("F{$r}", $it->parameter ?: '-');
                $sheet->setCellValue("G{$r}", $it->actual_value !== null ? (float) $it->actual_value : '-');
                $sheet->setCellValue("H{$r}", $it->verdict ? strtoupper($it->verdict) : '-');
                $sheet->setCellValue("I{$r}", strtoupper($it->status));
                $r++;
            }
            if ($r > 4) {
                $sheet->getStyle('A4:I'.($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            }
        } else {
            $headers = ['No', 'No. Dokumen', 'Tanggal Uji', 'Line', 'Grup Warna', 'Part ID / Nama Part', 'Status', 'Verdict', 'Approval'];
            foreach ($headers as $i => $h) {
                $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                $sheet->setCellValue("{$colL}3", $h);
            }
            $sheet->getStyle('A3:I3')->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            $schedules = QaTestSchedule::with(['program', 'colorGroup', 'result', 'approvedBy'])
                ->whereBetween('test_date', [$from, $to])
                ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
                ->whereHas('program', fn ($p) => $p->where('code', $tab))
                ->orderBy('test_date')
                ->orderBy('line_code')
                ->get();

            $r = 4;
            foreach ($schedules as $idx => $s) {
                $sheet->setCellValue("A{$r}", $idx + 1);
                $sheet->setCellValue("B{$r}", $s->document_no ?: '#'.$s->id);
                $sheet->setCellValue("C{$r}", $s->test_date?->format('d-m-Y') ?? '-');
                $sheet->setCellValue("D{$r}", $s->line_code);
                $sheet->setCellValue("E{$r}", $s->colorGroup?->group_name ?? '-');
                $sheet->setCellValue("F{$r}", trim(($s->part_id ? '['.$s->part_id.'] ' : '').($s->part_name ?? '-')));
                $sheet->setCellValue("G{$r}", strtoupper($s->status));
                $sheet->setCellValue("H{$r}", $s->result?->verdict ? strtoupper($s->result->verdict) : '-');
                $sheet->setCellValue("I{$r}", $s->isApprovedLocked() ? 'APPROVED (LOCKED)' : 'DRAFT');
                $r++;
            }
            if ($r > 4) {
                $sheet->getStyle('A4:I'.($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            }
        }

        foreach (['A' => 6, 'B' => 18, 'C' => 13, 'D' => 14, 'E' => 20, 'F' => 28, 'G' => 14, 'H' => 12, 'I' => 18] as $colL => $w) {
            $sheet->getColumnDimension($colL)->setWidth($w);
        }

        $filename = sprintf('Rekap_QA_%s_%d_%02d.xlsx', strtoupper($tab), $year, $month);

        return $this->streamSpreadsheet($spreadsheet, $filename);
    }

    private function streamSpreadsheet(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
