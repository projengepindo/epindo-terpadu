<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['doc_code'] }} — {{ $report['title'] }}</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.45; }
        .header-box { border: 1.5px solid #1e3a8a; border-radius: 4px; margin-bottom: 12px; }
        .header-top { background: #1e3a8a; color: #ffffff; padding: 8px 12px; }
        .header-top .company { font-size: 9px; letter-spacing: 1px; text-transform: uppercase; color: #93c5fd; font-weight: bold; }
        .header-top .title { font-size: 14px; font-weight: bold; margin-top: 2px; }
        .meta-table { width: 100%; border-collapse: collapse; font-size: 9px; }
        .meta-table td { padding: 4px 8px; border-top: 1px solid #cbd5e1; border-right: 1px solid #cbd5e1; }
        .meta-table td:last-child { border-right: none; }
        .meta-label { color: #64748b; font-weight: bold; width: 14%; background: #f8fafc; }
        .section { margin-bottom: 10px; page-break-inside: avoid; }
        .section-title { background: #eff6ff; border-left: 4px solid #1e3a8a; padding: 4px 8px; font-size: 11px; font-weight: bold; color: #1e3a8a; margin-bottom: 5px; }
        ul { margin: 0 0 0 16px; padding: 0; }
        li { margin-bottom: 3px; }
        .evidence-box { background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px 10px; margin-top: 10px; font-size: 9px; }
        .sig-table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 9px; page-break-inside: avoid; }
        .sig-table th, .sig-table td { border: 1px solid #cbd5e1; padding: 6px; text-align: center; width: 33.3%; }
        .sig-table th { background: #f1f5f9; color: #334155; }
        .sig-space { height: 42px; }
        .fb-wrap { border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px; margin-bottom: 10px; background: #f8fafc; page-break-inside: avoid; }
        .fb-title { font-size: 11px; font-weight: bold; color: #1e3a8a; border-left: 4px solid #10b981; padding-left: 6px; margin-bottom: 6px; }
        .fb-grid { width: 100%; border-collapse: collapse; font-size: 8.5px; }
        .fb-grid td { vertical-align: top; border: 1px solid #cbd5e1; padding: 5px 6px; background: #ffffff; }
        .fb-cat { font-weight: bold; color: #ffffff; background: #1e3a8a; padding: 2px 5px; margin-bottom: 4px; font-size: 8.5px; text-transform: uppercase; }
        .fb-effect { background: #dc2626 !important; color: #ffffff; text-align: center; vertical-align: middle !important; font-weight: bold; width: 20%; }
    </style>
</head>
<body>
    <div class="header-box">
        <div class="header-top">
            <div class="company">PT EPINDO · ENGINEERING TECHNICAL REPORT (ISO 9001 / IATF 16949)</div>
            <div class="title">{{ $report['title'] }}</div>
        </div>
        <table class="meta-table">
            <tr>
                <td class="meta-label">No. Dokumen</td>
                <td><b>{{ $report['doc_code'] }}</b></td>
                <td class="meta-label">Line Produksi</td>
                <td><b>{{ $report['line'] }}</b></td>
                <td class="meta-label">Periode</td>
                <td><b>{{ $report['period'] }}</b></td>
            </tr>
            <tr>
                <td class="meta-label">Disusun Oleh</td>
                <td>{{ $report['author'] }}</td>
                <td class="meta-label">Tanggal</td>
                <td>{{ $report['generated_at'] }}</td>
                <td class="meta-label">Engine AI</td>
                <td>{{ $report['model'] }}</td>
            </tr>
        </table>
    </div>

    @foreach($report['sections'] as $sec)
        <div class="section">
            <div class="section-title">{{ $sec['title'] }}</div>
            <ul>
                @foreach($sec['bullets'] as $b)
                    <li>{{ $b }}</li>
                @endforeach
            </ul>
        </div>
    @endforeach

    @if(! empty($report['fishbone']))
        @php
            $fb = $report['fishbone'];
            $fbCats = $fb['categories'] ?? [];
            $topRow = array_values(array_intersect(array_keys($fbCats), ['Man', 'Machine', 'Material']));
            $botRow = array_values(array_intersect(array_keys($fbCats), ['Method', 'Environment', 'Measurement']));
        @endphp
        <div class="fb-wrap">
            <div class="fb-title">Diagram Fishbone (Ishikawa — Analisis Akar Penyebab 4M1E)</div>
            <table class="fb-grid">
                <tr>
                    @foreach($topRow as $cat)
                        <td>
                            <div class="fb-cat">{{ $cat }}</div>
                            <ul>
                                @foreach($fbCats[$cat] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </td>
                    @endforeach
                    <td rowspan="2" class="fb-effect">
                        <div style="font-size:8px; letter-spacing:0.5px; margin-bottom:4px;">EFFECT / MASALAH</div>
                        <div>{{ $fb['effect'] }}</div>
                    </td>
                </tr>
                <tr>
                    @foreach($botRow as $cat)
                        <td @if(count($botRow) === 2 && $loop->last) colspan="2" @endif>
                            <div class="fb-cat" style="background:#0f766e;">{{ $cat }}</div>
                            <ul>
                                @foreach($fbCats[$cat] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </td>
                    @endforeach
                </tr>
            </table>
        </div>
    @endif

    @if(! empty($report['evidences']))
        <div class="evidence-box">
            <b>Sumber Data &amp; Evidence Internal (Audit Trail):</b>
            <ul>
                @foreach($report['evidences'] as $ev)
                    <li>{{ $ev }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <table class="sig-table">
        <thead>
            <tr>
                <th>Disusun Oleh (Engineering / PIC)</th>
                <th>Diperiksa Oleh (Supervisor / Ka. Bagian)</th>
                <th>Disetujui Oleh (Kepala Divisi / Manajemen)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="sig-space"></td>
                <td class="sig-space"></td>
                <td class="sig-space"></td>
            </tr>
            <tr>
                <td>{{ $report['author'] }}</td>
                <td>( .......................................... )</td>
                <td>( .......................................... )</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
