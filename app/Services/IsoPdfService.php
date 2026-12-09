<?php

namespace App\Services;

use App\Models\RepairOrder;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

class IsoPdfService
{
    public function __construct(private readonly SlaCalculatorService $slaService) {}

    public function download(RepairOrder $order, bool $includeAppendix = true): Response
    {
        $order->loadMissing(['jobs', 'spareparts', 'photos', 'workers', 'reschedules']);
        $sla = $this->slaService->evaluate($order);

        $html = view('surat-perintaan-perbaikan.pdf', [
            'order' => $order,
            'sla' => $sla,
            'includeAppendix' => $includeAppendix,
        ])->render();

        $options = new Options;
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Times-Roman');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = str_replace(['/', '\\', ' '], '-', $order->nomor).'_ISO9001.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
