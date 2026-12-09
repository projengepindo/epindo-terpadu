<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan KPI {{ $period->label }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8pt;
            color: #1e293b;
            margin: 0;
        }
        @page { margin: 12mm 10mm 14mm 10mm; }

        .header {
            background: #0f172a;
            color: #ffffff;
            padding: 10px 14px;
        }
        .header-table { width: 100%; border-collapse: collapse; }
        .logo {
            width: 34px; height: 34px;
            background: #ffffff;
            text-align: center;
            vertical-align: middle;
        }
        .company { font-size: 11pt; font-weight: bold; }
        .subtitle { font-size: 7.5pt; color: #cbd5e1; }
        .doc-title { font-size: 16pt; font-weight: bold; text-align: right; }
        .doc-sub { font-size: 8pt; color: #cbd5e1; text-align: right; }

        .meta {
            margin-top: 10px;
            width: 100%;
            border-collapse: collapse;
        }
        .meta td {
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            padding: 6px 8px;
            font-size: 7.5pt;
        }
        .meta .label { color: #64748b; font-weight: bold; width: 90px; }
        .meta .value { font-weight: bold; }

        .summary {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .summary td {
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            width: 20%;
        }
        .summary .label { color: #64748b; font-size: 7pt; }
        .summary .value { font-size: 13pt; font-weight: bold; color: #0f172a; }
        .summary .accent { color: #059669; }

        h3 {
            font-size: 10pt;
            margin: 14px 0 6px 0;
            color: #0f172a;
        }

        table.detail {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.detail thead { display: table-header-group; }
        table.detail th {
            background: #1e293b;
            color: #ffffff;
            font-size: 7pt;
            text-transform: uppercase;
            padding: 5px 4px;
            text-align: left;
            border: 1px solid #1e293b;
        }
        table.detail td {
            border: 1px solid #e2e8f0;
            padding: 4px;
            vertical-align: top;
            font-size: 7.2pt;
        }
        table.detail tr { page-break-inside: avoid; }
        table.detail tr:nth-child(even) td { background: #f8fafc; }
        .r { text-align: right; }
        .c { text-align: center; }
        .code { font-family: 'DejaVu Sans Mono', monospace; font-size: 6.8pt; color: #475569; }
        .name { font-weight: bold; }
        .muted { color: #94a3b8; }
        .good { color: #047857; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .bad { color: #be123c; font-weight: bold; }

        .note {
            margin-top: 12px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 7pt;
            color: #64748b;
        }
        .empty {
            border: 1px dashed #cbd5e1;
            padding: 24px;
            text-align: center;
            color: #64748b;
        }
    </style>
</head>
<body>
<div class="header">
    <table class="header-table">
        <tr>
            <td class="logo" style="width:34px; padding:2px;">
                <img src="{{ public_path('images/epindo-logo.png') }}" alt="EPINDO" style="width:30px; height:auto;">
            </td>
            <td style="padding-left:10px;">
                <div class="company">PT ELEKTROPLATING SUPERINDO (EPINDO)</div>
                <div class="subtitle">Sistem Manajemen Kinerja | Divisi &amp; Departemen</div>
            </td>
            <td>
                <div class="doc-title">LAPORAN KPI</div>
                <div class="doc-sub">Periode {{ $period->label }}</div>
            </td>
        </tr>
    </table>
</div>

<table class="meta">
    <tr>
        <td class="label">Periode</td>
        <td class="value">{{ $period->label }} ({{ $period->status->label() }})</td>
        <td class="label">Cakupan</td>
        <td class="value">
            @if ($department)
                {{ $department->division->name }} / {{ $department->name }}
            @elseif ($division)
                {{ $division->name }}
            @else
                Seluruh Perusahaan
            @endif
        </td>
        <td class="label">Dasar Penilaian</td>
        <td class="value">{{ $basis === 'approved' ? 'Hanya yang disetujui' : 'Semua input' }}</td>
    </tr>
</table>

<table class="summary">
    <tr>
        <td>
            <div class="label">SKOR</div>
            <div class="value accent">{{ number_format($score, 2, ',', '.') }}</div>
        </td>
        <td>
            <div class="label">GRADE</div>
            <div class="value">{{ $summary['grade']['label'] }} <span style="font-size:8pt;">- {{ $summary['grade']['name'] }}</span></div>
        </td>
        <td>
            <div class="label">KPI TERISI</div>
            <div class="value">{{ $summary['filled_count'] }}<span style="font-size:9pt;"> / {{ $summary['kpi_count'] }}</span></div>
        </td>
        <td>
            <div class="label">DISETUJUI</div>
            <div class="value">{{ $summary['approved_count'] }}</div>
        </td>
        <td>
            <div class="label">MENUNGGU REVIEW</div>
            <div class="value">{{ $summary['submitted_count'] }}</div>
        </td>
    </tr>
</table>

<h3>Rincian Realisasi KPI</h3>

@if (count($rows) === 0)
    <div class="empty">Tidak ada data KPI pada filter ini.</div>
@else
    <table class="detail">
        <colgroup>
            <col style="width:10%">
            <col style="width:10%">
            <col style="width:6%">
            <col style="width:24%">
            <col style="width:6%">
            <col style="width:6%">
            <col style="width:8%">
            <col style="width:8%">
            <col style="width:7%">
            <col style="width:5%">
            <col style="width:10%">
        </colgroup>
        <thead>
        <tr>
            <th>Divisi</th>
            <th>Departemen</th>
            <th>Kode</th>
            <th>KPI</th>
            <th>Satuan</th>
            <th class="r">Bobot</th>
            <th class="r">Target</th>
            <th class="r">Realisasi</th>
            <th class="r">Capaian (%)</th>
            <th class="r">Skor</th>
            <th>Status</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            @php
                $item = $row['item'];
                $achievement = $item['achievement_percent'];
                $achievementClass = $achievement === null ? 'muted'
                    : ($achievement >= 100 ? 'good' : ($achievement >= 90 ? 'warn' : 'bad'));
            @endphp
            <tr>
                <td>{{ $row['division']->name }}</td>
                <td>{{ $row['department']->name }}</td>
                <td class="code">{{ $item['kpi']->code }}</td>
                <td>
                    <span class="name">{{ $item['kpi']->name }}</span>
                    @if ($item['kpi']->productionLine)
                        <div class="muted">Line {{ $item['kpi']->productionLine->name }}</div>
                    @endif
                </td>
                <td>{{ $item['kpi']->unit }}</td>
                <td class="r">{{ number_format($item['weight'], 1, ',', '.') }}%</td>
                <td class="r">{{ $item['target'] !== null ? number_format($item['target'], 2, ',', '.') : '-' }}</td>
                <td class="r">{{ $item['value'] !== null ? number_format($item['value'], 2, ',', '.') : '-' }}</td>
                <td class="r {{ $achievementClass }}">{{ $achievement !== null ? number_format($achievement, 1, ',', '.').'%' : '-' }}</td>
                <td class="r">{{ $item['score'] !== null ? number_format($item['score'], 2, ',', '.') : '-' }}</td>
                <td>
                    {{ $item['status']?->label() ?? 'Belum diisi' }}
                    @if ($item['source'])
                        <div class="muted">{{ strtoupper($item['source']) }}</div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="note">
    Skor = bobot x pencapaian dengan batas atas 120%. Total bobot setiap departemen adalah 100%.<br>
    Dicetak pada {{ $printedAt }} | {{ $rows !== [] ? count($rows).' baris KPI' : '0 baris KPI' }} | PT Elektroplating Superindo (EPINDO)
</div>
</body>
</html>
