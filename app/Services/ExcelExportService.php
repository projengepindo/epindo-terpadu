<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\RepairOrder;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelExportService
{
    public function __construct(private readonly SlaCalculatorService $slaService) {}

    public function downloadRegisterWorkbook(Collection $orders, Collection $auditLogs): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $today = $this->slaService->referenceDate();

        // Sheet 1: Register_SPP
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Register_SPP');
        $headers1 = [
            'No', 'Nomor SPP', 'Tanggal Request', 'Waktu', 'Dari (Line)', 'Kepada',
            'Nama Alat / Job', 'Kesanggupan Awal', 'Target Aktif (Pasca Reschedule)',
            'Status Jatuh Tempo / SLA', 'Hari Terlambat', 'Progress (%)', 'Status SPK',
            'Jam Perbaikan', 'Jam Down Time', 'Diminta Oleh', 'Diperiksa Oleh', 'Diterima Oleh',
        ];
        $rows1 = [];
        foreach ($orders->values() as $idx => $order) {
            /** @var RepairOrder $order */
            $sla = $this->slaService->evaluate($order, $today);
            $rows1[] = [
                $idx + 1,
                $order->nomor,
                $order->tanggal_request->format('d-m-Y'),
                $order->waktu_request,
                $order->dari_line,
                $order->kepada,
                $order->nama_alat ?? '-',
                $order->initial_commitment_date->format('d-m-Y'),
                $sla['target_date']->format('d-m-Y'),
                $sla['label'],
                $sla['overdue_days'],
                $order->progress_percent.'%',
                $order->status->value,
                $order->repair_hours,
                $order->downtime_hours,
                $order->diminta_name ?? '-',
                $order->diperiksa_name ?? '-',
                $order->diterima_name ?? '-',
            ];
        }
        $this->populateStyledSheet($sheet1, $headers1, $rows1);

        // Sheet 2: Detail_Pekerjaan
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Detail_Pekerjaan');
        $headers2 = ['Nomor SPP', 'Line', 'Item No', 'Jenis Pekerjaan', 'Volume', 'Satuan', 'Target Item', 'Realisasi', 'Persentase (%)'];
        $rows2 = [];
        foreach ($orders as $order) {
            foreach ($order->jobs->values() as $i => $job) {
                $rows2[] = [
                    $order->nomor,
                    $order->dari_line,
                    $i + 1,
                    $job->jenis_pekerjaan,
                    $job->unit,
                    $job->satuan,
                    $job->target_date->format('d-m-Y'),
                    $job->realisasi,
                    $job->percent.'%',
                ];
            }
        }
        $this->populateStyledSheet($sheet2, $headers2, $rows2);

        // Sheet 3: Pemakaian_SparePart
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Pemakaian_SparePart');
        $headers3 = ['Nomor SPP', 'Line', 'No', 'Nama Spare Part', 'Jumlah', 'Satuan'];
        $rows3 = [];
        foreach ($orders as $order) {
            foreach ($order->spareparts->values() as $i => $sp) {
                $rows3[] = [
                    $order->nomor,
                    $order->dari_line,
                    $i + 1,
                    $sp->nama_sparepart,
                    $sp->jumlah,
                    $sp->satuan,
                ];
            }
        }
        $this->populateStyledSheet($sheet3, $headers3, $rows3 ?: [['-', '-', '-', 'Belum ada data spare part', '-', '-']]);

        // Sheet 4: Riwayat_Reschedule
        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('Riwayat_Reschedule');
        $headers4 = [
            'Nomor SPP', 'Line', 'Target Lama', 'Usulan Tanggal Baru', 'Kategori Kendala',
            'Alasan & Mitigasi', 'Diajukan Oleh', 'Waktu Pengajuan', 'Status Approval',
            'Diputuskan Oleh', 'Catatan Keputusan',
        ];
        $rows4 = [];
        foreach ($orders as $order) {
            foreach ($order->reschedules as $rs) {
                $rows4[] = [
                    $order->nomor,
                    $order->dari_line,
                    $rs->old_date->format('d-m-Y'),
                    $rs->new_date->format('d-m-Y'),
                    $rs->category,
                    $rs->reason,
                    $rs->proposed_by_name,
                    $rs->proposed_at->format('d-m-Y H:i'),
                    $rs->status->value,
                    $rs->decided_by_name ?? '-',
                    $rs->decision_note ?? '-',
                ];
            }
        }
        $this->populateStyledSheet($sheet4, $headers4, $rows4 ?: [['-', '-', '-', '-', '-', 'Belum ada riwayat reschedule', '-', '-', '-', '-', '-']]);

        // Sheet 5: Log_Audit
        $sheet5 = $spreadsheet->createSheet();
        $sheet5->setTitle('Log_Audit');
        $headers5 = ['No', 'Waktu', 'User', 'IP Address', 'Aktivitas'];
        $rows5 = [];
        foreach ($auditLogs->values() as $idx => $log) {
            /** @var AuditLog $log */
            $rows5[] = [
                $idx + 1,
                $log->created_at?->format('d-m-Y H:i:s') ?? '-',
                $log->user_label,
                $log->ip_address ?? '-',
                $log->action,
            ];
        }
        $this->populateStyledSheet($sheet5, $headers5, $rows5);

        $spreadsheet->setActiveSheetIndex(0);
        $filename = 'EPINDO_Register_SPP_SLA_'.$today->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function populateStyledSheet($sheet, array $headers, array $rows): void
    {
        $sheet->fromArray($headers, null, 'A1');
        if (! empty($rows)) {
            $sheet->fromArray($rows, null, 'A2');
        }

        $lastCol = $sheet->getHighestColumn();
        $lastRow = max(1, $sheet->getHighestRow());

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->getStyle("A1:{$lastCol}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }
}
