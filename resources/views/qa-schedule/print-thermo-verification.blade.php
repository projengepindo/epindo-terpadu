<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>FES-PQA-0-043 VERIFIKASI THERMOCONTROLER {{ $sheet['lokasi'] ?? '' }} {{ $sheet['periode'] ?? '' }}</title>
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
            padding: 2px 3px;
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
        .data-tbl tbody {
            page-break-inside: avoid;
        }
        .num {
            text-align: center;
            font-family: 'Courier New', monospace;
            font-size: 9.5px;
        }
        .ok { color: #047857; font-weight: 800; }
        .ng { color: #be123c; font-weight: 800; }
        .meta-bar {
            display: flex;
            justify-content: space-between;
            font-size: 8.5px;
            margin: 3px 0;
            color: #1e293b;
        }
        .footer-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 4px;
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
        }
    </style>
</head>
<body>
@php
    $rows = (array) ($sheet['rows'] ?? []);
    $minRows = max(12, count($rows));
    $fmtNum = function ($val, bool $signed = false): string {
        if ($val === null || $val === '') {
            return '';
        }
        $n = (float) $val;
        $str = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        if ($str === '-0') {
            $str = '0';
        }
        if ($signed && $n > 0) {
            return '+'.$str;
        }

        return $str;
    };
@endphp

<div class="toolbar">
    <div>
        <strong>FES-PQA-0-043</strong> · Check Sheet Verifikasi Internal Thermocontroler
        <span style="opacity:0.8; margin-left:6px;">{{ $sheet['document_no'] ?? '' }} · {{ $sheet['lokasi'] ?? '' }} · {{ $sheet['periode'] ?? '' }}</span>
    </div>
    <div style="display:flex; align-items:center; gap:6px;">
        @if(!empty($canApproveQa) && empty($sheet['diperiksa_by']))
            <form method="POST" action="{{ route('qa-calibration.thermo-sheets.approve', $sheet['id']) }}" style="display:inline;">
                @csrf
                <input type="hidden" name="stage" value="diperiksa">
                <button type="submit" class="btn btn-blue">✓ Tandai Diperiksa (SPV QA)</button>
            </form>
        @endif
        @if(!empty($canApproveQa) && empty($sheet['disetujui_by']))
            <form method="POST" action="{{ route('qa-calibration.thermo-sheets.approve', $sheet['id']) }}" style="display:inline;">
                @csrf
                <input type="hidden" name="stage" value="disetujui">
                <button type="submit" class="btn btn-blue">✓ Tandai Disetujui (Ka. Div. QA)</button>
            </form>
        @endif
        <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Cetak / Simpan PDF (A4 Landscape)</button>
        <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => 'verification']) }}" class="btn btn-dark">← Kembali</a>
    </div>
</div>

<div class="sheet">
    {{-- KOP DOKUMEN FES-PQA-0-043 --}}
    <table class="kop">
        <colgroup>
            <col style="width:12%;">
            <col style="width:58%;">
            <col style="width:10%;">
            <col style="width:10%;">
            <col style="width:10%;">
        </colgroup>
        <tr>
            <td style="text-align:center; padding:0;">
                <div style="font-size:16px; font-weight:900; letter-spacing:1px; padding:10px 4px;">EPINDO</div>
                <div style="font-size:10px; font-weight:700; border-top:1px solid #000; padding:3px 4px;">ISO 9001</div>
            </td>
            <td style="text-align:center; padding:0;">
                <div style="font-size:16px; font-weight:900; letter-spacing:0.6px; padding:10px 8px;">CHECK SHEET VERIFIKASI INTERNAL THERMOCONTROLER</div>
                <div style="font-size:11px; font-weight:700; border-top:1px solid #000; padding:3px 8px;">
                    PERIODE : {{ $sheet['periode'] ?? '-' }}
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
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">KA. DIV. QA</div>
            </td>
            <td style="text-align:center; padding:0; vertical-align:top;">
                <div style="font-size:9px; font-weight:700; border-bottom:1px solid #000; padding:2px;">Diperiksa</div>
                <div style="height:36px; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px; font-size:8.5px; font-weight:700;">
                    @if(!empty($sheet['diperiksa_by']))
                        <span>{{ $sheet['diperiksa_by'] }}</span>
                        <span style="font-size:7px; font-weight:400; color:#334155;">{{ $sheet['diperiksa_at'] ?? '' }}</span>
                    @endif
                </div>
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">SUPERVISOR QA</div>
            </td>
            <td style="text-align:center; padding:0; vertical-align:top;">
                <div style="font-size:9px; font-weight:700; border-bottom:1px solid #000; padding:2px;">Dilaporkan</div>
                <div style="height:36px; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2px; font-size:8.5px; font-weight:700;">
                    <span>{{ $sheet['dilaporkan_by'] ?? '' }}</span>
                    <span style="font-size:7px; font-weight:400; color:#334155;">{{ $sheet['dilaporkan_at'] ?? '' }}</span>
                </div>
                <div style="font-size:8.5px; font-weight:800; border-top:1px solid #000; padding:2px;">STAFF QA</div>
            </td>
        </tr>
    </table>

    <div class="meta-bar">
        <span><strong>Alat Acuan (KAN):</strong> {{ $sheet['reference_instrument_code'] ?? '-' }} · {{ $sheet['reference_instrument_name'] ?? '-' }} @if(!empty($sheet['reference_serial_number']))(SN: {{ $sheet['reference_serial_number'] }})@endif</span>
        <span><strong>Tgl Verifikasi:</strong> {{ $sheet['verification_date'] ?? '-' }} · <strong>Suhu Ruang:</strong> {{ $sheet['ambient_temperature'] ?? '-' }} °C · <strong>Kelembaban:</strong> {{ $sheet['ambient_humidity'] ?? '-' }} %RH</span>
    </div>

    {{-- TABEL CHECK SHEET FES-PQA-0-043 --}}
    <table class="data-tbl">
        <colgroup>
            <col style="width:3%;">   {{-- NO --}}
            <col style="width:6.5%;"> {{-- LOKASI --}}
            <col style="width:17.5%;">{{-- NAMA PROSES --}}
            <col style="width:6%;">   {{-- DISPLAY --}}
            <col style="width:6.5%;"> {{-- AKTUAL --}}
            <col style="width:6%;">   {{-- SELISIH +- --}}
            <col style="width:6.5%;"> {{-- RATA-RATA --}}
            <col style="width:6%;">   {{-- TOLERANSI --}}
            <col style="width:6.5%;"> {{-- JUDGMENT --}}
            <col style="width:11.5%;">{{-- ACTION --}}
            <col style="width:6.5%;"> {{-- ACTUAL --}}
            <col style="width:6.5%;"> {{-- JUDGMENT --}}
            <col style="width:11%;">  {{-- KETERANGAN --}}
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">LOKASI</th>
                <th rowspan="2">NAMA PROSES</th>
                <th rowspan="2">DISPLAY</th>
                <th rowspan="2">AKTUAL</th>
                <th colspan="2">SELISIH</th>
                <th rowspan="2">TOLERANSI</th>
                <th rowspan="2">JUDGMENT</th>
                <th rowspan="2">ACTION</th>
                <th rowspan="2">ACTUAL</th>
                <th rowspan="2">JUDGMENT</th>
                <th rowspan="2">KETERANGAN</th>
            </tr>
            <tr>
                <th>±</th>
                <th>RATA-RATA</th>
            </tr>
        </thead>
        @for($i = 0; $i < $minRows; $i++)
            @php $r = $rows[$i] ?? null; @endphp
            <tbody>
                <tr>
                    <td rowspan="3" class="num" style="font-weight:700;">{{ $i + 1 }}</td>
                    <td rowspan="3" style="text-align:center; font-weight:700;">{{ $r['lokasi'] ?? '' }}</td>
                    <td rowspan="3" style="font-size:9px;">
                        {{ $r['nama_proses'] ?? '' }}
                    </td>
                    <td rowspan="3" class="num" style="font-weight:700;">{{ $r ? $fmtNum($r['display'] ?? null) : '' }}</td>
                    <td class="num" style="height:14px;">{{ $r ? $fmtNum($r['aktual_1'] ?? null) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['selisih_1'] ?? null, true) : '' }}</td>
                    <td rowspan="3" class="num" style="font-weight:700;">{{ $r ? $fmtNum($r['rata_rata'] ?? null, true) : '' }}</td>
                    <td rowspan="3" class="num">{{ $r && isset($r['toleransi']) ? '± '.$fmtNum($r['toleransi']) : '' }}</td>
                    <td rowspan="3" class="num {{ ($r['judgment_1'] ?? '') === 'NG' ? 'ng' : (($r['judgment_1'] ?? '') === 'OK' ? 'ok' : '') }}">
                        {{ $r['judgment_1'] ?? '' }}
                    </td>
                    <td rowspan="3" style="font-size:8.5px;">{{ $r['action'] ?? '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['actual_after_1'] ?? null) : '' }}</td>
                    <td rowspan="3" class="num {{ ($r['judgment_2'] ?? '') === 'NG' ? 'ng' : (($r['judgment_2'] ?? '') === 'OK' ? 'ok' : '') }}">
                        {{ $r['judgment_2'] ?? '' }}
                    </td>
                    <td rowspan="3" style="font-size:8.5px;">{{ $r['keterangan'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="num" style="height:14px;">{{ $r ? $fmtNum($r['aktual_2'] ?? null) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['selisih_2'] ?? null, true) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['actual_after_2'] ?? null) : '' }}</td>
                </tr>
                <tr>
                    <td class="num" style="height:14px;">{{ $r ? $fmtNum($r['aktual_3'] ?? null) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['selisih_3'] ?? null, true) : '' }}</td>
                    <td class="num">{{ $r ? $fmtNum($r['actual_after_3'] ?? null) : '' }}</td>
                </tr>
            </tbody>
        @endfor
    </table>

    <div class="footer-bar">
        <span style="font-family:'Courier New', monospace;">FES-PQA-0-043</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
</body>
</html>
