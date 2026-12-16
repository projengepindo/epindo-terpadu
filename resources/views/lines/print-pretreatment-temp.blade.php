<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Check Sheet Degreasing, Anodic 1, Cathodic &amp; Anodic 2 — {{ $profile['name'] }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 5mm 6mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: 12px;
            color: #111827;
        }
        .toolbar {
            max-width: 1180px;
            margin: 0 auto 10px auto;
            background: #1e293b;
            color: #fff;
            padding: 8px 14px;
            border-radius: 8px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            font-size: 12px;
        }
        .toolbar form { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .toolbar select {
            padding: 4px 8px;
            border-radius: 5px;
            border: 1px solid #475569;
            background: #fff;
            color: #0f172a;
            font-size: 11px;
            font-weight: 700;
        }
        .btn {
            border: 0;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-print { background: #10b981; color: #fff; }
        .btn-blue { background: #2563eb; color: #fff; }
        .btn-back { background: #475569; color: #fff; }
        .sheet-page {
            max-width: 1180px;
            margin: 0 auto 16px auto;
            background: #fff;
            padding: 8px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
            page-break-after: always;
            break-after: page;
        }
        .sheet-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
            .sheet-page {
                max-width: none;
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
@php
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $procLabels = [
        'degreasing' => 'Degreasing',
        'anodic1' => 'Anodic 1',
        'cathodic' => 'Cathodic',
        'anodic2' => 'Anodic 2',
    ];
    $firstSheet = $sheets[0] ?? null;
    $weeks = $firstSheet['weeks'] ?? [];
    $selectedWeek = $firstSheet['week'] ?? 1;
@endphp

<div class="toolbar no-print">
    <div>
        <strong>{{ $firstSheet['form_code'] ?? 'FES-PZ6-0-001-0225' }}</strong> — Check Sheet Pretreatment ({{ $profile['name'] }})
    </div>
    <form method="GET" action="{{ route('line.checksheet.pretreatment-print', ['line' => $profile['slug']]) }}">
        <select name="proc">
            <option value="all" @selected($proc === 'all')>Semua (Degreasing, Anodic 1, Cathodic, Anodic 2)</option>
            @foreach($procLabels as $pk => $pl)
                <option value="{{ $pk }}" @selected($proc === $pk)>{{ $pl }}</option>
            @endforeach
        </select>
        <select name="week">
            @foreach($weeks as $wMeta)
                <option value="{{ $wMeta['number'] }}" @selected($selectedWeek === $wMeta['number'])>{{ $wMeta['label'] }}</option>
            @endforeach
        </select>
        <select name="month">
            @foreach($monthsList as $mNum => $mLabel)
                <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mLabel }}</option>
            @endforeach
        </select>
        <select name="year">
            @for($y = 2024; $y <= 2030; $y++)
                <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
            @endfor
        </select>
        <button type="submit" class="btn btn-blue">Tampilkan</button>
        <button type="button" class="btn btn-print" onclick="window.print()">🖨️ Cetak / Print</button>
        <a href="{{ route('line.home', ['line' => $profile['slug'], 'month' => $month, 'year' => $year, 'module' => 'checksheet']) }}" class="btn btn-back">← Kembali</a>
    </form>
</div>

@foreach($sheets as $idx => $sheet)
    <div class="sheet-page">
        @include('lines._pretreatment_temp_sheet', [
            'sheet' => $sheet,
            'profile' => $profile,
            'pageNumber' => 1,
            'pageTotal' => 1,
        ])
    </div>
@endforeach
</body>
</html>
