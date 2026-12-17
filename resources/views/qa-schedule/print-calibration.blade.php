<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Schedule Kalibrasi {{ $type === 'verification' ? 'Verifikasi Internal' : 'Eksternal' }} {{ $year }} — FES-PQA-0-002</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #111; margin: 0; padding: 10px; }
        .no-print { margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
        .btn { padding: 6px 12px; border: 1px solid #333; background: #1f3864; color: #fff; font-weight: bold; cursor: pointer; text-decoration: none; border-radius: 4px; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #222; padding: 3px 4px; }
        .hdr-title { font-size: 14px; font-weight: bold; letter-spacing: 2px; text-align: center; }
        .hdr-sub { font-size: 12px; font-weight: bold; letter-spacing: 5px; text-align: center; }
        .center { text-align: center; }
        .mono { font-family: Consolas, monospace; }
        .bg-plan { background: #3b82f6; color: #fff; font-weight: bold; }
        .bg-act { background: #16a34a; color: #fff; font-weight: bold; }
        .bg-res { background: #f59e0b; color: #fff; font-weight: bold; }
        .bg-ng { background: #dc2626; color: #fff; font-weight: bold; }
        .legend-box { display: inline-block; width: 14px; height: 10px; border: 1px solid #222; vertical-align: middle; margin-right: 4px; }
        @media print { .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
@php
    $months = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Ags',9=>'Sept',10=>'Okt',11=>'Nop',12=>'Des'];
@endphp
<div class="no-print">
    <strong>Preview Cetak — Form FES-PQA-0-002 (Tahun {{ $year }})</strong>
    <button type="button" class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

<table>
    <tr>
        <td rowspan="3" colspan="2" class="center" style="width:90px; font-weight:bold; font-size:12px;">EPINDO</td>
        <td colspan="15" class="hdr-title">SCHEDULE {{ $type === 'verification' ? 'VERIFIKASI ALAT UKUR' : 'KALIBRASI' }}</td>
        <td class="center" style="width:55px;">Disetujui</td>
        <td class="center" style="width:55px;">Diperiksa</td>
        <td class="center" style="width:55px;">Dibuat</td>
    </tr>
    <tr>
        <td rowspan="2" colspan="15" class="hdr-sub">{{ $type === 'verification' ? 'I N T E R N A L' : 'E K S T E R N A L' }}</td>
        <td style="height:34px;"></td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td class="center">MR</td>
        <td class="center">Ka Dept</td>
        <td class="center">Staff</td>
    </tr>
    <tr>
        <td colspan="2" class="center" style="font-weight:bold;">ISO 9001 &amp; 14001</td>
        <td colspan="4"><strong>Line/Dept :</strong> PQA{{ $location ? ' / '.$location : '' }}</td>
        <td colspan="6"><strong>Tahun :</strong> {{ $year }}</td>
        <td colspan="5"><strong>Revisi :</strong> 0</td>
        <td colspan="3" class="center"><strong>Total: {{ count($matrix['rows'] ?? []) }} Alat</strong></td>
    </tr>
    <tr style="background:#eef2f7; font-weight:bold;">
        <th rowspan="2" class="center" style="width:24px;">No</th>
        <th rowspan="2" style="min-width:120px;">Nama Alat Ukur</th>
        <th rowspan="2" style="width:62px;">Merek</th>
        @if($type === 'verification')
            <th rowspan="2" style="width:62px;">Model</th>
        @endif
        <th rowspan="2" style="width:82px;">No seri</th>
        <th rowspan="2" class="center" style="width:38px;">Tempat</th>
        <th rowspan="2" class="center" style="width:46px;">Periode {{ $type === 'verification' ? 'Verifikasi' : 'Kalibrasi' }}</th>
        @if($type !== 'verification')
            <th rowspan="2" class="center" style="width:58px;">Aktual Kalibrasi</th>
        @endif
        <th rowspan="2" class="center" style="width:62px;">{{ $type === 'verification' ? 'Masa Kadaluarsa' : 'Next Kalibrasi' }}</th>
        <th colspan="12" class="center">Bulan</th>
    </tr>
    <tr style="background:#eef2f7; font-weight:bold;">
        @foreach($months as $mLbl)
            <th class="center" style="width:24px;">{{ $mLbl }}</th>
        @endforeach
    </tr>
    @foreach($matrix['rows'] ?? [] as $row)
        @php $inst = $row['instrument']; @endphp
        <tr>
            <td class="center mono">{{ $row['no'] }}</td>
            <td><strong>{{ $inst->name }}</strong></td>
            <td>{{ $inst->brand ?: '~' }}</td>
            @if($type === 'verification')
                <td class="mono">{{ $inst->model ?: '~' }}</td>
            @endif
            <td class="mono">{{ $inst->serial_number ?: $inst->range_text ?: '~' }}</td>
            <td class="center mono">{{ $inst->location ?: $inst->line_code ?: '-' }}</td>
            <td class="center mono"><strong>{{ $type === 'verification' ? $inst->effectiveVerificationMonths() : $inst->effectiveCalibrationMonths() }} Bln</strong></td>
            @if($type !== 'verification')
                <td class="center mono">{{ $inst->last_calibrated_at?->format('d/m/Y') ?? '-' }}</td>
            @endif
            <td class="center mono">{{ ($type === 'verification' ? $inst->next_verification_due : $inst->next_calibration_due)?->format($type === 'verification' ? 'd-M-y' : 'd/m/Y') ?? '-' }}</td>
            @foreach($months as $mNum => $mLbl)
                @php $cell = $row['months'][$mNum] ?? []; @endphp
                @if(!empty($cell['fail']))
                    <td class="center bg-ng">NG</td>
                @elseif(!empty($cell['actual']))
                    <td class="center bg-act">✓</td>
                @elseif(!empty($cell['reschedule']))
                    <td class="center bg-res">R</td>
                @elseif(!empty($cell['plan']))
                    <td class="center bg-plan">P</td>
                @else
                    <td></td>
                @endif
            @endforeach
        </tr>
    @endforeach
</table>

<div style="margin-top:8px; display:flex; justify-content:space-between; align-items:center; font-size:9px;">
    <div>
        <strong>Keterangan :</strong>
        <span style="margin-left:8px;"><span class="legend-box" style="background:#3b82f6;"></span>Planning</span>
        <span style="margin-left:8px;"><span class="legend-box" style="background:#16a34a;"></span>Aktual</span>
        <span style="margin-left:8px;"><span class="legend-box" style="background:#f59e0b;"></span>Reschedule</span>
        <span style="margin-left:8px;"><span class="legend-box" style="background:#dc2626;"></span>NG / Karantina</span>
    </div>
    <div><strong>FES-PQA-0-002</strong> &nbsp;|&nbsp; PT. Elektroplating Superindo</div>
</div>
</body>
</html>
