<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Master Schedule Preventive Maintenance {{ $masterSchedule['year'] }} — EPINDO</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111827;
            margin: 0;
            padding: 12px;
            background: #f3f4f6;
            font-size: 10px;
        }
        .toolbar {
            background: #fff;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 12px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .toolbar-form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .toolbar select { padding: 5px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 11px; }
        .btn {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-primary { background: #1d4ed8; color: #fff; }
        .btn-green { background: #059669; color: #fff; }
        .btn-light { background: #fff; color: #334155; border-color: #cbd5e1; }
        .sheet-wrap {
            background: #fff;
            padding: 12px 14px;
            margin: 0 auto;
            max-width: 1180px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        table.ms-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.ms-table th, table.ms-table td {
            border: 1px solid #111827;
            padding: 4px 5px;
            vertical-align: middle;
        }
        table.ms-table th {
            background: #f8fafc;
            font-weight: 700;
            text-align: center;
        }
        .brand-box {
            text-align: center;
            font-weight: 800;
            color: #b91c1c;
            font-size: 12px;
            line-height: 1.2;
        }
        .legend {
            margin-top: 8px;
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
            font-size: 9.5px;
            color: #374151;
        }
        .sig-grid {
            margin-top: 14px;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
        }
        .sig-box {
            border: 1px solid #111827;
            text-align: center;
        }
        .sig-head {
            background: #f8fafc;
            border-bottom: 1px solid #111827;
            padding: 4px 6px;
            font-weight: 700;
            font-size: 9.5px;
        }
        .sig-body {
            height: 54px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 8.5px;
            color: #047857;
        }
        .sig-badge {
            border: 1px dashed #10b981;
            background: #ecfdf5;
            padding: 2px 8px;
            border-radius: 4px;
            font-weight: 700;
        }
        .sig-foot {
            border-top: 1px solid #111827;
            padding: 4px 6px;
            font-weight: 700;
            font-size: 9.5px;
        }
        .sig-sub {
            font-weight: 400;
            font-size: 8.5px;
            color: #4b5563;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .sheet-wrap { box-shadow: none; max-width: none; padding: 0; }
        }
    </style>
</head>
<body>
@php
    $shortMonths = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
    $sigs = $masterSchedule['signatories'];
@endphp

<div class="toolbar no-print">
    <form method="GET" action="{{ route('preventive-maintenance.master-schedule-print') }}" class="toolbar-form">
        <strong>Filter Master Schedule:</strong>
        <select name="line">
            <option value="">Semua Line</option>
            @foreach($lineCodes as $lc)
                <option value="{{ $lc }}" @selected($masterSchedule['line_code'] === $lc)>{{ $lc }}</option>
            @endforeach
        </select>
        <select name="department">
            <option value="">Semua Departemen / Kategori</option>
            @foreach($masterSchedule['departments'] as $dept)
                <option value="{{ $dept }}" @selected($masterSchedule['department'] === $dept)>{{ $dept }}</option>
            @endforeach
        </select>
        <select name="year">
            @foreach([2025, 2026, 2027] as $yr)
                <option value="{{ $yr }}" @selected($masterSchedule['year'] === $yr)>{{ $yr }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary">Terapkan</button>
    </form>
    <div style="display:flex; gap:8px;">
        <button type="button" onclick="window.print()" class="btn btn-green">Cetak / Simpan PDF</button>
        <a href="{{ route('preventive-maintenance.index', ['line' => $masterSchedule['line_code'], 'year' => $masterSchedule['year'], 'department' => $masterSchedule['department']]) }}#master-schedule" class="btn btn-light">Kembali</a>
    </div>
</div>

<div class="sheet-wrap">
    <table class="ms-table" style="margin-bottom:8px;">
        <tr>
            <td style="width:14%;" class="brand-box">
                PT. EPINDO<br>
                <span style="font-size:8px; color:#111827; font-weight:600;">PREVENTIVE MTC</span>
            </td>
            <td style="text-align:center; font-size:14px; font-weight:800; letter-spacing:0.4px;">
                MASTER SCHEDULE PREVENTIVE MAINTENANCE TAHUN {{ $masterSchedule['year'] }}
                <div style="font-size:9.5px; font-weight:600; color:#4b5563; margin-top:2px;">
                    Line: {{ $masterSchedule['line_code'] ?: 'Semua Line' }}
                    &nbsp;|&nbsp;
                    Departemen / Kategori: {{ $masterSchedule['department'] ?: 'Semua' }}
                </div>
            </td>
            <td style="width:20%; font-size:9px; text-align:left; padding:4px 8px;">
                <div><strong>Dok:</strong> ISO 9001 &amp; 14001</div>
                <div><strong>Tahun:</strong> {{ $masterSchedule['year'] }}</div>
                <div><strong>Total Mesin:</strong> {{ count($masterSchedule['rows']) }}</div>
            </td>
        </tr>
    </table>

    <table class="ms-table">
        <thead>
            <tr>
                <th rowspan="2" style="width:32px;">No</th>
                <th rowspan="2" style="width:55px;">Line</th>
                <th rowspan="2">Nama Mesin</th>
                <th colspan="12">Bulan ({{ $masterSchedule['year'] }})</th>
                <th rowspan="2" style="width:170px;">Keterangan</th>
            </tr>
            <tr>
                @foreach($shortMonths as $mLabel)
                    <th style="width:34px;">{{ $mLabel }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($masterSchedule['rows'] as $row)
                <tr>
                    <td style="text-align:center; font-family:monospace;">{{ $row['no'] }}</td>
                    <td style="text-align:center; font-weight:700; font-family:monospace;">{{ $row['line_code'] }}</td>
                    <td>
                        <div style="font-weight:700;">{{ $row['machine_name'] }}</div>
                        <div style="font-size:8.5px; color:#6b7280; font-family:monospace;">{{ $row['machine_code'] }} · {{ $row['category'] }}</div>
                    </td>
                    @for($m = 1; $m <= 12; $m++)
                        @php $mInfo = $row['months'][$m]; @endphp
                        <td style="text-align:center;">
                            @include('preventive-maintenance.partials.circle-progress', ['pct' => $mInfo['pct'], 'size' => 16])
                        </td>
                    @endfor
                    <td style="font-size:8.5px; color:#374151;">{{ $row['keterangan'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="16" style="text-align:center; padding:18px; color:#6b7280;">Tidak ada jadwal mesin untuk filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="legend">
        <span><strong>Keterangan Simbol:</strong></span>
        <span>@include('preventive-maintenance.partials.circle-progress', ['pct' => 0, 'size' => 13]) Planning (0% selesai)</span>
        <span>@include('preventive-maintenance.partials.circle-progress', ['pct' => 25, 'size' => 13]) Sebagian (25%)</span>
        <span>@include('preventive-maintenance.partials.circle-progress', ['pct' => 50, 'size' => 13]) Sebagian (50%)</span>
        <span>@include('preventive-maintenance.partials.circle-progress', ['pct' => 75, 'size' => 13]) Sebagian (75%)</span>
        <span>@include('preventive-maintenance.partials.circle-progress', ['pct' => 100, 'size' => 13]) Selesai Semua (100%)</span>
    </div>

    <div class="sig-grid">
        <div class="sig-box">
            <div class="sig-head">Dibuat Oleh</div>
            <div class="sig-body">
                <span class="sig-badge">Digitally Signed</span>
                <span style="margin-top:2px; color:#6b7280;">NIK {{ $sigs['leader']['nik'] }}</span>
            </div>
            <div class="sig-foot">
                {{ $sigs['leader']['name'] }}
                <div class="sig-sub">{{ $sigs['leader']['title'] }}</div>
            </div>
        </div>
        <div class="sig-box">
            <div class="sig-head">Diperiksa Oleh</div>
            <div class="sig-body">
                <span class="sig-badge">Digitally Signed</span>
                <span style="margin-top:2px; color:#6b7280;">NIK {{ $sigs['supervisor']['nik'] }}</span>
            </div>
            <div class="sig-foot">
                {{ $sigs['supervisor']['name'] }}
                <div class="sig-sub">{{ $sigs['supervisor']['title'] }}</div>
            </div>
        </div>
        <div class="sig-box">
            <div class="sig-head">Diapproval Oleh</div>
            <div class="sig-body">
                <span class="sig-badge">Digitally Signed</span>
                <span style="margin-top:2px; color:#6b7280;">NIK {{ $sigs['manager']['nik'] }}</span>
            </div>
            <div class="sig-foot">
                {{ $sigs['manager']['name'] }}
                <div class="sig-sub">{{ $sigs['manager']['title'] }}</div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
