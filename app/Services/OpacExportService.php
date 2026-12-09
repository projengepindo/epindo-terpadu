<?php

namespace App\Services;

use App\Models\OpacItem;
use App\Models\OpacPlan;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpacExportService
{
    public function downloadPdf(OpacPlan $plan): Response
    {
        $plan->loadMissing('items');

        $html = view('opac.pdf', [
            'plan' => $plan,
        ])->render();

        $options = new Options;
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = "OPAC_{$plan->year}_{$plan->form_code}_EPINDO.pdf";

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace(' ', '_', $filename).'"',
        ]);
    }

    public function downloadExcel(OpacPlan $plan): StreamedResponse
    {
        $plan->loadMissing('items');
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle("OPAC_{$plan->year}");

        // Header Banner
        $sheet->mergeCells('A1:G3');
        $sheet->setCellValue('A1', "EPINDO ISO 9001&14001\nOBJECT PLAN ACTIVITY {$plan->year}");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        $sheet->setCellValue('H1', "Rev : {$plan->revision}");
        $sheet->setCellValue('H2', "Per : {$plan->period_label}");
        $sheet->setCellValue('H3', "Divi : {$plan->division} | Hal : {$plan->page_label}");

        $sheet->mergeCells('I1:J1')->setCellValue('I1', 'Diketahui');
        $sheet->mergeCells('K1:L1')->setCellValue('K1', 'Disetujui');
        $sheet->mergeCells('M1:N1')->setCellValue('M1', 'Diperiksa');
        $sheet->mergeCells('O1:P1')->setCellValue('O1', 'Dibuat');

        $sheet->mergeCells('I3:J3')->setCellValue('I3', "{$plan->diketahui_name}\n({$plan->diketahui_title})");
        $sheet->mergeCells('K3:L3')->setCellValue('K3', "{$plan->disetujui_name}\n({$plan->disetujui_title})");
        $sheet->mergeCells('M3:N3')->setCellValue('M3', "{$plan->diperiksa_name}\n({$plan->diperiksa_title})");
        $sheet->mergeCells('O3:P3')->setCellValue('O3', "{$plan->dibuat_name}\n({$plan->dibuat_title})");

        $sheet->mergeCells('A4:P4');
        $sheet->setCellValue('A4', "VISI : {$plan->vision}");
        $sheet->getStyle('A4')->getFont()->setBold(true)->setSize(10);
        $sheet->getStyle('A4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Table Column Headers
        $headers = [
            'A5' => 'POLICY / CONDITION',
            'B5' => 'THEME',
            'C5' => (string) ($plan->year - 1),
            'D5' => (string) $plan->year,
            'E5' => 'Target / Actual',
        ];
        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }
        $monthCols = ['F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'];
        foreach ($monthCols as $i => $col) {
            $sheet->setCellValue("{$col}5", (string) ($i + 1));
        }

        $sheet->getStyle('A5:Q5')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C4D79B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Rows
        $row = 6;
        foreach ($plan->items as $item) {
            /** @var OpacItem $item */
            $targetRow = $row;
            $actualRow = $row + 1;

            $sheet->mergeCells("B{$targetRow}:B{$actualRow}");
            $sheet->setCellValue("B{$targetRow}", $item->theme);
            $sheet->mergeCells("C{$targetRow}:C{$actualRow}");
            $sheet->setCellValue("C{$targetRow}", $item->formatValue($item->prev_year_achievement));
            $sheet->mergeCells("D{$targetRow}:D{$actualRow}");
            $sheet->setCellValue("D{$targetRow}", $item->formatValue($item->target_year_achievement));

            $sheet->setCellValue("E{$targetRow}", 'Target');
            $sheet->setCellValue("E{$actualRow}", 'Actual');

            foreach ($monthCols as $mIdx => $col) {
                $mNum = $mIdx + 1;
                $tVal = $item->targetForMonth($mNum);
                $aVal = $item->actualForMonth($mNum);
                $sheet->setCellValue("{$col}{$targetRow}", $item->formatValue($tVal));
                $sheet->setCellValue("{$col}{$actualRow}", $item->formatValue($aVal));
                if ($item->isAlertMonth($mNum)) {
                    $sheet->getStyle("{$col}{$actualRow}")->getFont()->getColor()->setRGB('DC2626');
                    $sheet->getStyle("{$col}{$actualRow}")->getFont()->setBold(true);
                }
            }

            if ($item->is_header_row) {
                $sheet->getStyle("B{$targetRow}:Q{$actualRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFFF00']],
                ]);
            }

            $row += 2;
        }

        // Put Policy / Current Condition / Challenge on column A
        $lastRow = max(6, $row - 1);
        $sheet->setCellValue('A6', "POLICY:\n{$plan->policy_text}\n\nCURRENT CONDITION:\n{$plan->current_condition_text}\n\nCHALLENGE:\n{$plan->challenge_text}");
        $sheet->mergeCells("A6:A{$lastRow}");
        $sheet->getStyle("A6:A{$lastRow}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getColumnDimension('A')->setWidth(32);
        $sheet->getColumnDimension('B')->setWidth(28);

        $sheet->getStyle("A1:Q{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
            'font' => ['size' => 9],
        ]);

        foreach (array_merge(['C', 'D', 'E'], $monthCols) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = "OPAC_{$plan->year}_Form_5.6-1D_EPINDO.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
