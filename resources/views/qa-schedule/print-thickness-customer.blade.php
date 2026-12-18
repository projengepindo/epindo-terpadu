<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>FES-PQA-0-009 THICKNESS TEST REPORT {{ $report['report_no'] ?? '' }} - {{ $report['part_name'] ?? '' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 10mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10.5px;
            color: #000;
            margin: 0;
            padding: 12px;
            background: #e2e8f0;
        }
        .toolbar {
            max-width: 190mm;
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
        .btn {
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
            width: 190mm;
            margin: 0 auto;
            background: #fff;
            padding: 6mm;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.15);
        }
        .outer-box {
            border: 2px solid #000;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .sec-bar {
            background: #f1f5f9;
            border-top: 1px solid #000;
            border-bottom: 1px solid #000;
            padding: 3px 6px;
            font-weight: 900;
            font-size: 10.5px;
        }
        .cell-b {
            border: 1px solid #000;
            padding: 3px 5px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .num {
            text-align: center;
            font-family: 'Courier New', monospace;
            font-size: 10px;
        }
        .res-active-ok {
            display: inline-block;
            border: 2.5px solid #000;
            border-radius: 999px;
            padding: 3px 16px;
            font-size: 15px;
            font-weight: 900;
            color: #047857;
        }
        .res-active-ng {
            display: inline-block;
            border: 2.5px solid #000;
            border-radius: 999px;
            padding: 3px 16px;
            font-size: 15px;
            font-weight: 900;
            color: #be123c;
        }
        .res-muted {
            font-size: 14px;
            font-weight: 700;
            color: #94a3b8;
        }
        .footer-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 6px;
            font-size: 10px;
            font-weight: 700;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { width: 100%; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
@php
    $samples = (array) ($report['samples'] ?? []);
    $minSamples = max(5, count($samples));
    $res = strtoupper((string) ($report['result'] ?? 'OK'));
    $fmtDate = function ($d): string {
        if (! $d) return '-';
        try { return \Carbon\Carbon::parse($d)->format('d/m/Y'); } catch (\Throwable) { return (string) $d; }
    };
    $fmtNum = function ($v): string {
        if ($v === null || $v === '') return '';
        $s = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        return $s === '-0' ? '0' : $s;
    };
@endphp

<div class="toolbar">
    <div>
        <strong>FES-PQA-0-009</strong> · {{ $report['report_no'] ?? '' }} · {{ $report['part_name'] ?? '' }}
    </div>
    <div style="display:flex; align-items:center; gap:6px;">
        @if(empty($report['is_locked']) && !empty($canApproveQa))
            <form method="POST" action="{{ route('qa-schedule.thickness-customer.approve', $report['id']) }}" style="display:inline;">
                @csrf
                <button type="submit" class="btn btn-blue">✓ Approve &amp; Kunci</button>
            </form>
        @endif
        <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Cetak / Simpan PDF (A4 Portrait)</button>
        <a href="{{ route('qa-schedule.thickness-customer.index') }}" class="btn btn-dark">← Kembali</a>
    </div>
</div>

<div class="sheet">
    <div class="outer-box">
        {{-- KOP PERUSAHAAN --}}
        <table>
            <colgroup>
                <col style="width:18%;">
                <col style="width:82%;">
            </colgroup>
            <tr>
                <td style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; padding:6px;">
                    <div style="font-size:18px; font-weight:900; letter-spacing:1.2px;">EPINDO</div>
                    <div style="font-size:9.5px; font-weight:800; border-top:1px solid #000; margin-top:4px; padding-top:2px;">ISO 9001</div>
                </td>
                <td style="border-bottom:1px solid #000; padding:6px 10px;">
                    <div style="font-size:14px; font-weight:900; letter-spacing:0.4px;">PT. ELEKTROPLATING SUPERINDO</div>
                    <div style="font-size:9.5px; line-height:1.35;">
                        Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang<br>
                        Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040<br>
                        E-mail : pt-epindo@telkom.net
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="2" style="border-bottom:2px solid #000; text-align:center; padding:6px; font-size:15px; font-weight:900; letter-spacing:1.5px;">
                    THICKNESS TEST REPORT
                </td>
            </tr>
        </table>

        {{-- 1. DESCRIPTION --}}
        <div class="sec-bar" style="border-top:none;">1. DESCRIPTION</div>
        <table>
            <colgroup>
                <col style="width:15%;">
                <col style="width:2%;">
                <col style="width:35%;">
                <col style="width:16%;">
                <col style="width:2%;">
                <col style="width:15%;">
                <col style="width:15%;">
            </colgroup>
            <tr>
                <td style="padding:3px 6px; font-weight:700;">Customer</td>
                <td style="text-align:center;">:</td>
                <td style="border-right:1px solid #000; padding:3px 4px; font-weight:700;">{{ $report['customer'] ?? '-' }}</td>
                <td style="padding:3px 6px; font-weight:700;">No. Test Report</td>
                <td style="text-align:center;">:</td>
                <td colspan="2" style="padding:3px 5px; font-family:'Courier New', monospace; font-weight:900;">{{ $report['report_no'] ?? '-' }}</td>
            </tr>
            <tr>
                <td style="padding:3px 6px; font-weight:700;">Part Name</td>
                <td style="text-align:center;">:</td>
                <td style="border-right:1px solid #000; padding:3px 4px; font-weight:700;">{{ $report['part_name'] ?? '-' }}</td>
                <td style="padding:3px 6px; font-weight:700;">Received Date</td>
                <td style="text-align:center;">:</td>
                <td colspan="2" style="padding:3px 5px; font-family:'Courier New', monospace;">{{ $fmtDate($report['received_date'] ?? null) }}</td>
            </tr>
            <tr>
                <td style="padding:3px 6px; font-weight:700;">Part No</td>
                <td style="text-align:center;">:</td>
                <td style="border-right:1px solid #000; padding:3px 4px; font-family:'Courier New', monospace;">{{ $report['part_no'] ?: '-' }}</td>
                <td style="border-bottom:1px solid #000; padding:3px 6px; font-weight:700;">Testing Date</td>
                <td style="border-bottom:1px solid #000; text-align:center;">:</td>
                <td colspan="2" style="border-bottom:1px solid #000; padding:3px 5px; font-family:'Courier New', monospace;">{{ $fmtDate($report['testing_date'] ?? null) }}</td>
            </tr>
            <tr>
                <td style="padding:3px 6px; font-weight:700;">Prod.No.</td>
                <td style="text-align:center;">:</td>
                <td style="border-right:1px solid #000; padding:3px 4px; font-family:'Courier New', monospace;">{{ $report['prod_no'] ?: '-' }}</td>
                <td colspan="2" style="border-bottom:1px solid #000; border-right:1px solid #000; text-align:center; font-weight:700; padding:2px; background:#f8fafc;">Approved by</td>
                <td colspan="2" style="border-bottom:1px solid #000; text-align:center; font-weight:700; padding:2px; background:#f8fafc;">Tested by</td>
            </tr>
            <tr>
                <td style="padding:3px 6px; font-weight:700; vertical-align:top;">Specification</td>
                <td style="text-align:center; vertical-align:top;">:</td>
                <td style="border-right:1px solid #000; padding:3px 4px; font-weight:700; vertical-align:top;">{{ $report['specification'] ?: '-' }}</td>
                <td colspan="2" style="border-right:1px solid #000; text-align:center; height:44px; vertical-align:middle; font-size:9.5px; font-weight:700;">
                    @if(!empty($report['approved_by']))
                        {{ $report['approved_by'] }}<br>
                        <span style="font-size:8px; font-weight:400;">{{ $report['approved_at'] ?? '' }}</span>
                    @endif
                </td>
                <td colspan="2" style="text-align:center; height:44px; vertical-align:middle; font-size:9.5px; font-weight:700;">
                    {{ $report['tested_by'] ?? '' }}<br>
                    <span style="font-size:8px; font-weight:400;">{{ $report['tested_at'] ?? '' }}</span>
                </td>
            </tr>
        </table>

        {{-- 2. SAMPLE TEST --}}
        <div class="sec-bar">2. SAMPLE TEST</div>
        <table>
            <colgroup>
                <col style="width:12%;">
                <col style="width:9%;">
                <col style="width:9%;">
                <col style="width:9%;">
                <col style="width:9%;">
                <col style="width:9%;">
                <col style="width:12%;">
                <col style="width:31%;">
            </colgroup>
            <thead>
                <tr style="background:#f8fafc; font-weight:800; text-align:center;">
                    <th rowspan="2" class="cell-b" style="border-top:none; border-left:none;">Sample No.</th>
                    <th colspan="5" class="cell-b" style="border-top:none;">Test Result (µm)</th>
                    <th rowspan="2" class="cell-b" style="border-top:none;">Average (µm)</th>
                    <th rowspan="2" class="cell-b" style="border-top:none; border-right:none;">COMMENTS</th>
                </tr>
                <tr style="background:#f8fafc; font-weight:800; text-align:center; font-size:9.5px;">
                    <th class="cell-b">1</th>
                    <th class="cell-b">2</th>
                    <th class="cell-b">3</th>
                    <th class="cell-b">4</th>
                    <th class="cell-b">5</th>
                </tr>
            </thead>
            <tbody>
                @for($i = 0; $i < $minSamples; $i++)
                    @php $sr = $samples[$i] ?? null; @endphp
                    <tr style="height:22px;">
                        <td class="cell-b num" style="border-left:none; font-weight:700;">{{ $sr['sample_no'] ?? ($i + 1) }}</td>
                        <td class="cell-b num">{{ $sr ? $fmtNum($sr['p1'] ?? null) : '' }}</td>
                        <td class="cell-b num">{{ $sr ? $fmtNum($sr['p2'] ?? null) : '' }}</td>
                        <td class="cell-b num">{{ $sr ? $fmtNum($sr['p3'] ?? null) : '' }}</td>
                        <td class="cell-b num">{{ $sr ? $fmtNum($sr['p4'] ?? null) : '' }}</td>
                        <td class="cell-b num">{{ $sr ? $fmtNum($sr['p5'] ?? null) : '' }}</td>
                        <td class="cell-b num" style="font-weight:700;">{{ $sr ? $fmtNum($sr['avg'] ?? null) : '' }}</td>
                        <td class="cell-b" style="border-right:none; font-size:9.5px;">{{ $sr['comment'] ?? '' }}</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        {{-- 3. THICKNESS MEASURING POINTS & 4. STD / 5. RESULT / 6. CUSTOMER COMMENT --}}
        <table>
            <colgroup>
                <col style="width:52%;">
                <col style="width:48%;">
            </colgroup>
            <tr>
                <td style="border-right:1px solid #000; vertical-align:top; padding:0;">
                    <div style="background:#f1f5f9; border-bottom:1px solid #000; padding:3px 6px; font-weight:900;">3. THICKNESS MEASURING POINTS</div>
                    <div style="border-bottom:1px solid #000; padding:3px 6px; text-align:center; font-weight:700; font-size:10px;">Sketch And Testing Methode</div>
                    <div style="padding:8px; min-height:230px; display:flex; flex-direction:column; justify-content:space-between; align-items:center;">
                        <div style="flex:1; display:flex; align-items:center; justify-content:center; width:100%;">
                            @if(!empty($report['sketch_path']))
                                <img src="{{ route('qa-schedule.thickness-customer.sketch', $report['id']) }}" alt="Sketsa Drawing" style="max-height:190px; max-width:100%; object-fit:contain;">
                            @else
                                <span style="color:#94a3b8; font-size:9.5px;">(Tidak ada gambar sketsa)</span>
                            @endif
                        </div>
                        @if(!empty($report['testing_method']))
                            <div style="width:100%; border-top:1px dashed #94a3b8; margin-top:6px; padding-top:4px; font-size:9px; text-align:left;">
                                <strong>Testing Methode:</strong> {{ $report['testing_method'] }}
                            </div>
                        @endif
                    </div>
                </td>
                <td style="vertical-align:top; padding:0;">
                    <table>
                        <colgroup>
                            <col style="width:34%;">
                            <col style="width:66%;">
                        </colgroup>
                        <tr>
                            <td style="background:#f1f5f9; border-right:1px solid #000; border-bottom:1px solid #000; padding:10px 6px; font-weight:900; text-align:center;">4. STD</td>
                            <td style="border-bottom:1px solid #000; padding:10px 6px; text-align:center; font-family:'Courier New', monospace; font-size:12px; font-weight:900;">
                                {{ $report['std_text'] ?: '-' }}
                            </td>
                        </tr>
                    </table>
                    <div style="background:#f1f5f9; border-bottom:1px solid #000; padding:3px 6px; font-weight:900;">5. RESULT</div>
                    <table>
                        <tr>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:48px; text-align:center; vertical-align:middle;">
                                <span class="{{ $res === 'OK' ? 'res-active-ok' : 'res-muted' }}">OK</span>
                            </td>
                            <td style="border-bottom:1px solid #000; height:48px; text-align:center; vertical-align:middle;">
                                <span class="{{ $res === 'NG' ? 'res-active-ng' : 'res-muted' }}">NG</span>
                            </td>
                        </tr>
                    </table>
                    <div style="background:#f1f5f9; border-bottom:1px solid #000; padding:3px 6px; font-weight:900;">6. CUSTOMER COMMENT</div>
                    <div style="padding:8px; min-height:135px; font-size:10px; white-space:pre-line;">{{ $report['customer_comment'] ?? '' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer-bar">
        <span style="font-family:'Courier New', monospace;">FES-PQA-0-009</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
</body>
</html>
