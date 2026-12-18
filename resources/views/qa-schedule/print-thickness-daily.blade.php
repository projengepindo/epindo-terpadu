<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>FES-PQA-1-017 LAPORAN THICKNESS HARIAN {{ $sheet['report_date'] ?? '' }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 7mm 8mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #000;
            margin: 0;
            padding: 12px;
            background: #e2e8f0;
        }
        .toolbar {
            max-width: 281mm;
            margin: 0 auto 10px auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: #0f172a;
            color: #fff;
            padding: 8px 12px;
            border-radius: 6px;
        }
        .toolbar .btn {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }
        .btn-print { background: #10b981; color: #fff; }
        .btn-blue { background: #2563eb; color: #fff; }
        .btn-dark { background: #334155; color: #fff; }
        .sheet {
            width: 281mm;
            margin: 0 auto;
            background: #fff;
            padding: 6mm;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.15);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .kop td {
            border: 1px solid #000;
            vertical-align: middle;
        }
        .data-tbl th, .data-tbl td {
            border: 1px solid #000;
            padding: 3px 3px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .data-tbl thead th {
            background: #f1f5f9;
            font-weight: 700;
            text-align: center;
            font-size: 9px;
            line-height: 1.2;
        }
        .data-tbl tbody tr {
            height: 18px;
            page-break-inside: avoid;
        }
        .num {
            text-align: center;
            font-family: 'Courier New', monospace;
            font-size: 9.5px;
        }
        .ok { color: #047857; font-weight: 800; }
        .ng { color: #be123c; font-weight: 800; }
        .att-link {
            color: #1d4ed8;
            text-decoration: underline;
            font-weight: 700;
            font-size: 8.5px;
        }
        .footer-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 5px;
            font-size: 9.5px;
            font-weight: 700;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                width: 100%;
                padding: 0;
                box-shadow: none;
            }
            .att-link {
                color: #000;
                text-decoration: none;
            }
        }
    </style>
</head>
<body>
@php
    $rows = (array) ($sheet['rows'] ?? []);
    $minRows = max(22, count($rows));
    $pointCount = max(2, min(10, (int) ($sheet['point_count'] ?? 2)));
    foreach ($rows as $chkRow) {
        for ($p = 10; $p >= 3; $p--) {
            if (isset($chkRow['poin_'.$p]) && $chkRow['poin_'.$p] !== null && $chkRow['poin_'.$p] !== '') {
                $pointCount = max($pointCount, $p);
                break;
            }
        }
    }
    $reportDateFmt = ! empty($sheet['report_date'])
        ? \Carbon\Carbon::parse($sheet['report_date'])->translatedFormat('d F Y')
        : '-';
    $fmtNum = function ($val): string {
        if ($val === null || $val === '') {
            return '';
        }
        $str = rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.');

        return $str === '-0' ? '0' : $str;
    };
@endphp

<div class="toolbar">
    <div>
        <strong>FES-PQA-1-017</strong> · Laporan Pengechekan Thickness Harian
        <span style="opacity:0.8; margin-left:6px;">{{ $sheet['document_no'] ?? '' }} · {{ $reportDateFmt }}</span>
    </div>
    <div style="display:flex; align-items:center; gap:6px;">
        @if(!empty($canApproveQa) && empty($sheet['diperiksa_by']))
            <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $sheet['id']) }}" style="display:inline;">
                @csrf
                <input type="hidden" name="stage" value="diperiksa">
                <button type="submit" class="btn btn-blue">✓ Tandai Diperiksa (SPV QA)</button>
            </form>
        @endif
        @if(!empty($canApproveQa) && empty($sheet['disetujui_by']))
            <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $sheet['id']) }}" style="display:inline;">
                @csrf
                <input type="hidden" name="stage" value="disetujui">
                <button type="submit" class="btn btn-blue">✓ Tandai Disetujui (SPV QA)</button>
            </form>
        @endif
        <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Cetak / Simpan PDF (A4 Landscape)</button>
        <a href="{{ route('qa-schedule.thickness-daily.index') }}" class="btn btn-dark">← Kembali ke Input Thickness</a>
    </div>
</div>

<div class="sheet">
    {{-- KOP DOKUMEN FES-PQA-1-017 --}}
    <table class="kop">
        <colgroup>
            <col style="width:11%;">
            <col style="width:62%;">
            <col style="width:9%;">
            <col style="width:9%;">
            <col style="width:9%;">
        </colgroup>
        <tr>
            <td style="text-align:center; padding:0;">
                <div style="font-size:16px; font-weight:900; letter-spacing:1px; padding:10px 4px;">EPINDO</div>
                <div style="font-size:10px; font-weight:700; border-top:1px solid #000; padding:3px 4px;">ISO 9001</div>
            </td>
            <td style="text-align:center; padding:0;">
                <div style="font-size:16px; font-weight:900; letter-spacing:0.6px; padding:10px 8px;">LAPORAN PENGECHEKAN THICKNESS HARIAN</div>
                <div style="font-size:11px; font-weight:700; border-top:1px solid #000; padding:3px 8px;">
                    TANGGAL : {{ $reportDateFmt }}
                </div>
            </td>
            <td style="text-align:center; padding:0; vertical-align:top;">
                <div style="font-size:9px; font-weight:700; border-bottom:1px solid #000; padding:2px;">Disetujui</div>
                <div style="height:36px; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px; font-size:8.5px; font-weight:700;">
                    @if(!empty($sheet['disetujui_by']))
                        <span>{{ $sheet['disetujui_by'] }}</span>
                        <span style="font-size:7px; font-weight:400; color:#334155;">{{ $sheet['disetujui_at'] ?? '' }}</span>
                    @endif
                </div>
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">SPV QA</div>
            </td>
            <td style="text-align:center; padding:0; vertical-align:top;">
                <div style="font-size:9px; font-weight:700; border-bottom:1px solid #000; padding:2px;">Diperiksa</div>
                <div style="height:36px; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px; font-size:8.5px; font-weight:700;">
                    @if(!empty($sheet['diperiksa_by']))
                        <span>{{ $sheet['diperiksa_by'] }}</span>
                        <span style="font-size:7px; font-weight:400; color:#334155;">{{ $sheet['diperiksa_at'] ?? '' }}</span>
                    @endif
                </div>
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">SPV QA</div>
            </td>
            <td style="text-align:center; padding:0; vertical-align:top;">
                <div style="font-size:9px; font-weight:700; border-bottom:1px solid #000; padding:2px;">Dibuat</div>
                <div style="height:36px; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px; font-size:8.5px; font-weight:700;">
                    <span>{{ $sheet['dibuat_by'] ?? '' }}</span>
                    <span style="font-size:7px; font-weight:400; color:#334155;">{{ $sheet['dibuat_at'] ?? '' }}</span>
                </div>
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">STAFF QA</div>
            </td>
        </tr>
    </table>

    {{-- TABEL FES-PQA-1-017 (DINAMIS 2..10 TITIK) --}}
    @php
        $ptColW = $pointCount <= 4 ? 4.5 : ($pointCount <= 6 ? 3.5 : 2.8);
    @endphp
    <table class="data-tbl" style="margin-top:4px; font-size:{{ $pointCount > 6 ? '8.5px' : '9.5px' }};">
        <colgroup>
            <col style="width:7%;">   {{-- SCHEDULE --}}
            <col style="width:4%;">   {{-- LINE --}}
            <col style="width:7%;">   {{-- ID CUST. --}}
            <col style="width:{{ $pointCount > 6 ? '10%' : '12%' }};">{{-- NAMA PART --}}
            <col style="width:8%;">   {{-- SPECIFICATION --}}
            <col style="width:{{ $pointCount > 6 ? '10%' : '12%' }};">{{-- ALAT UKUR --}}
            <col style="width:3.8%;"> {{-- MIN --}}
            <col style="width:3.8%;"> {{-- MAK --}}
            @for($p = 1; $p <= $pointCount; $p++)
                <col style="width:{{ $ptColW }}%;">
            @endfor
            <col style="width:5.5%;"> {{-- KEPUTUSAN --}}
            <col style="width:5.5%;"> {{-- LAMPIRAN --}}
            <col style="width:6%;">   {{-- TINDAKAN --}}
            <col style="width:4.5%;"> {{-- PIC --}}
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">SCHEDULE</th>
                <th rowspan="2">LINE</th>
                <th rowspan="2">ID CUST.</th>
                <th rowspan="2">NAMA PART</th>
                <th rowspan="2">SPECIFICATION</th>
                <th rowspan="2">ALAT UKUR</th>
                <th colspan="2">STANDAR (MIKRON)</th>
                <th colspan="{{ $pointCount }}">HASIL CEK</th>
                <th rowspan="2">KEPUTUSAN</th>
                <th rowspan="2">LAMPIRAN</th>
                <th rowspan="2">TINDAKAN</th>
                <th rowspan="2">PIC</th>
            </tr>
            <tr>
                <th>MIN</th>
                <th>MAK</th>
                @for($p = 1; $p <= $pointCount; $p++)
                    <th>P{{ $p }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @for($i = 0; $i < $minRows; $i++)
                @php $r = $rows[$i] ?? null; @endphp
                <tr>
                    <td class="num" style="font-size:8px;">{{ $r['schedule_ref'] ?? '' }}</td>
                    <td class="num" style="font-weight:700;">{{ $r['line_code'] ?? '' }}</td>
                    <td style="font-size:8px;">{{ $r['id_cust'] ?? '' }}</td>
                    <td style="font-size:8px; font-weight:600;">{{ $r['nama_part'] ?? '' }}</td>
                    <td style="font-size:8px;">{{ $r['specification'] ?? '' }}</td>
                    <td style="font-size:7.5px;">{{ $r['alat_ukur_label'] ?? '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['std_min'] ?? null) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['std_max'] ?? null) : '' }}</td>
                    @for($p = 1; $p <= $pointCount; $p++)
                        <td class="num" style="font-weight:700;">{{ $r ? $fmtNum($r['poin_'.$p] ?? null) : '' }}</td>
                    @endfor
                    <td class="num {{ ($r['keputusan'] ?? '') === 'NG' ? 'ng' : (($r['keputusan'] ?? '') === 'OK' ? 'ok' : '') }}">
                        {{ $r['keputusan'] ?? '' }}
                    </td>
                    <td style="text-align:center; font-size:7.5px;">
                        @if(!empty($r['attachment_path']))
                            <a href="{{ route('qa-schedule.thickness-daily.attachment', ['sheetId' => $sheet['id'], 'rowIndex' => $i]) }}" class="att-link" target="_blank">
                                📎 {{ \Illuminate\Support\Str::limit($r['attachment_name'] ?? 'Lampiran', 12) }}
                            </a>
                        @endif
                    </td>
                    <td style="font-size:8px;">{{ $r['tindakan'] ?? '' }}</td>
                    <td style="text-align:center; font-size:8px;">{{ $r['pic'] ?? '' }}</td>
                </tr>
            @endfor
        </tbody>
    </table>

    <div class="footer-bar">
        <span style="font-family:'Courier New', monospace;">FES-PQA-1-017</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
</body>
</html>
