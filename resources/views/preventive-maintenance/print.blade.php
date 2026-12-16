<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Check Sheet Preventive Maintenance (15 Hari Kerja) — EPINDO</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 6mm 7mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111827;
            margin: 0;
            padding: 12px;
            background: #f3f4f6;
            font-size: 10.5px;
        }
        .toolbar {
            background: #ffffff;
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
        .toolbar-form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .toolbar select, .toolbar input[type="date"] {
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 11px;
        }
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
        .btn-amber { background: #d97706; color: #fff; }
        .btn-light { background: #fff; color: #334155; border-color: #cbd5e1; }

        .flash-ok {
            background: #ecfdf5;
            border: 1px solid #6ee7b7;
            color: #065f46;
            padding: 10px 14px;
            border-radius: 8px;
            margin-bottom: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .sheet-page {
            background: #ffffff;
            padding: 8px 10px;
            margin: 0 auto 18px auto;
            max-width: 1180px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            page-break-after: always;
            break-after: page;
        }
        .sheet-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .sheet-action-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
            padding-bottom: 6px;
            border-bottom: 1px dashed #cbd5e1;
        }

        table.cs-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.cs-table th, table.cs-table td {
            border: 1px solid #111827;
            padding: 2px 3px;
            vertical-align: middle;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }
        .header-title {
            font-size: 14px;
            font-weight: 700;
            text-align: center;
            letter-spacing: 0.3px;
        }
        .brand-box {
            text-align: center;
            font-weight: 800;
            color: #b91c1c;
            font-size: 11px;
            line-height: 1.15;
        }
        .iso-bar {
            font-size: 8px;
            font-weight: 700;
            color: #1e3a8a;
        }
        .vertical-cell {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            text-align: center;
            font-weight: 700;
            font-size: 7.5px;
            line-height: 1.15;
            padding: 3px 2px !important;
            white-space: normal;
            word-break: break-word;
        }
        .item-cell {
            font-size: 9px;
            line-height: 1.25;
            white-space: normal;
            word-break: break-word;
        }
        .day-col {
            width: 17px;
            text-align: center;
            font-size: 8px;
            padding: 2px 1px !important;
        }
        .day-sat {
            background-color: #eff6ff !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .day-red {
            color: #dc2626 !important;
            font-weight: 800;
            background-color: #fef2f2 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .sym-circle {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1.3px solid #111827;
            border-radius: 9999px;
            vertical-align: middle;
        }
        .sym-circle-filled {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1.3px solid #111827;
            background: #111827;
            border-radius: 9999px;
            vertical-align: middle;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .sym-square {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1.3px solid #111827;
            vertical-align: middle;
        }
        .sym-square-filled {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1.3px solid #111827;
            background: #111827;
            vertical-align: middle;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .legend-box {
            border: 1px solid #111827;
            border-top: none;
            padding: 4px 6px;
            font-size: 8.5px;
            line-height: 1.45;
        }
        .footer-meta {
            display: flex;
            justify-content: space-between;
            font-size: 8.5px;
            font-weight: 700;
            color: #1e3a8a;
            margin-top: 3px;
        }

        /* Modal Isi Checksheet */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            z-index: 50;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .modal-backdrop.open {
            display: flex;
        }
        .modal-card {
            background: #fff;
            border-radius: 10px;
            max-width: 780px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            padding: 18px 20px;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2);
        }
        .modal-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 11px;
        }
        .modal-table th, .modal-table td {
            border: 1px solid #e2e8f0;
            padding: 6px 8px;
            text-align: left;
        }
        .modal-table th {
            background: #f8fafc;
            font-weight: 700;
        }
        .form-input {
            width: 100%;
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 11px;
        }

        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .sheet-page {
                box-shadow: none;
                margin: 0;
                padding: 0;
                max-width: none;
                width: 100%;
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
    $monthName = $monthsList[$printData['month']] ?? $printData['month'];
    $displayDays = $printData['display_days'];
    $dayCount = count($displayDays);
    $sheets = $printData['sheets'];
    $workPeriod = $printData['work_period'];
    $totalPeriods = $printData['total_periods'];
    $sigs = $printData['signatories'];
    $statusFilter = $printData['status_filter'] ?? 'pending';
    $machineIdFilter = $printData['machine_id'] ?? null;
    $fillingDate = session('sim_date') ? \Carbon\Carbon::parse(session('sim_date'))->format('Y-m-d') : now()->format('Y-m-d');
    $canManagePm = in_array(auth()->user()?->role?->value, ['super_admin', 'division_head'], true);
    $updateChecksheetUrlTemplate = route('preventive-maintenance.machines.checksheet.update', ['machine' => '__ID__']);
@endphp

<div class="toolbar no-print">
    <form method="GET" action="{{ route('preventive-maintenance.print') }}" class="toolbar-form">
        <strong>Filter Check Sheet:</strong>
        <select name="status" style="font-weight:700; border-color:#2563eb; background:#eff6ff; color:#1e40af;">
            <option value="pending" @selected($statusFilter === 'pending')>Belum Diisi</option>
            <option value="done" @selected($statusFilter === 'done')>Sudah Diisi (Selesai)</option>
            <option value="all" @selected($statusFilter === 'all')>Semua (Terisi &amp; Belum)</option>
        </select>
        @if($machineIdFilter)
            <input type="hidden" name="machine_id" value="{{ $machineIdFilter }}">
        @endif
        <select name="line">
            <option value="">Semua Line</option>
            @foreach($lineCodes as $lc)
                <option value="{{ $lc }}" @selected($printData['line_code'] === $lc)>{{ $lc }}</option>
            @endforeach
        </select>
        <select name="department">
            <option value="">Semua Departemen</option>
            @foreach($printData['departments'] ?? [] as $dept)
                <option value="{{ $dept }}" @selected(($printData['department'] ?? '') === $dept)>{{ $dept }}</option>
            @endforeach
        </select>
        <select name="month">
            @foreach($monthsList as $mNum => $mLabel)
                <option value="{{ $mNum }}" @selected($printData['month'] === $mNum)>{{ $mLabel }}</option>
            @endforeach
        </select>
        <select name="year">
            @foreach([2025, 2026, 2027] as $yr)
                <option value="{{ $yr }}" @selected($printData['year'] === $yr)>{{ $yr }}</option>
            @endforeach
        </select>
        <label style="font-size:11px;">
            Tanggal Spesifik:
            <input type="date" name="task_date" value="{{ $printData['task_date'] }}">
        </label>
        <button type="submit" class="btn btn-primary">Terapkan</button>
        @if($machineIdFilter)
            <a href="{{ route('preventive-maintenance.print', ['status' => $statusFilter, 'line' => $printData['line_code'], 'department' => $printData['department'] ?? '', 'month' => $printData['month'], 'year' => $printData['year']]) }}" class="btn btn-light">Semua Mesin</a>
        @endif
    </form>

    <div style="display:flex; gap:8px; align-items:center;">
        <span style="font-size:11px; color:#475569;">
            <strong>{{ count($sheets) }}</strong> mesin
            ({{ $statusFilter === 'done' ? 'sudah diisi' : ($statusFilter === 'all' ? 'semua status' : 'belum diisi') }})
        </span>
        <button type="button" onclick="window.print()" class="btn btn-green">Cetak / Simpan PDF</button>
        <a href="{{ route('preventive-maintenance.index', ['line' => $printData['line_code'], 'month' => $printData['month'], 'year' => $printData['year'], 'task_date' => $printData['task_date']]) }}" class="btn btn-light">Kembali</a>
    </div>
</div>

@if(session('success'))
    <div class="flash-ok no-print">{{ session('success') }}</div>
@endif

@forelse($sheets as $sheetIdx => $sheet)
    @php
        $rowCount = count($sheet['items']);
        $totalCols = 7 + $dayCount + 1;
        $midSpan = max(1, $totalCols - 17);
    @endphp
    <div class="sheet-page">
        <div class="sheet-action-bar no-print">
            <div style="font-size:11px; color:#334155;">
                <strong>{{ $sheet['line_code'] }}</strong> &bull;
                <strong>{{ $sheet['machine_name'] }}</strong>
                (<span style="font-family:monospace;">{{ $sheet['machine_code'] }}</span>) &bull;
                @if(($sheet['executed_count'] ?? 0) > 0)
                    <span style="color:#047857; font-weight:700;">{{ $sheet['executed_count'] }} jadwal sudah diisi</span>
                    @if(count($sheet['fillable_tasks']) > 0) &bull; @endif
                @endif
                @if(count($sheet['fillable_tasks']) > 0)
                    <span>{{ count($sheet['fillable_tasks']) }} jadwal belum diisi</span>
                @endif
            </div>
            <div style="display:flex; gap:6px; align-items:center;">
                @if(!empty($sheet['machine_id']) && !$machineIdFilter)
                    <a href="{{ route('preventive-maintenance.print', ['status' => $statusFilter === 'pending' && ($sheet['executed_count'] ?? 0) > 0 ? 'all' : $statusFilter, 'machine_id' => $sheet['machine_id'], 'line' => $sheet['line_code'], 'month' => $printData['month'], 'year' => $printData['year']]) }}"
                        class="btn btn-light">
                        Cetak Mesin Ini Saja
                    </a>
                @endif
                @if($canManagePm && !empty($sheet['machine_id']))
                    <button type="button"
                        class="btn btn-primary"
                        onclick="openEditChecksheetModal({{ $sheetIdx }})">
                        &#9998; Update Checksheet
                    </button>
                @endif
                @if(count($sheet['fillable_tasks']) > 0)
                    <button type="button"
                        class="btn btn-amber"
                        onclick="openFillModal({{ $sheetIdx }})">
                        Isi Checksheet
                    </button>
                @endif
            </div>
        </div>

        <table class="cs-table">
            <colgroup>
                <col style="width:20px;">
                <col style="width:28px;">
                <col style="width:28px;">
                <col>
                <col style="width:52px;">
                <col style="width:60px;">
                <col style="width:36px;">
                @foreach($displayDays as $dInfo)
                    <col style="width:17px;">
                @endforeach
                <col style="width:56px;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="3" rowspan="2" class="brand-box">
                        EPINDO<br>
                        <span style="font-size:7px; color:#111827; font-weight:700;">PREVENTIVE MTC</span>
                    </th>
                    <th colspan="{{ $midSpan }}" rowspan="2" class="header-title">
                        CHECK SHEET MESIN LINE {{ $sheet['line_code'] }}
                    </th>
                    <th colspan="5" style="font-size:8px; text-align:center; line-height:1.15;">Diapproval<br>(Manager MTC)</th>
                    <th colspan="5" style="font-size:8px; text-align:center; line-height:1.15;">Diperiksa<br>(Supervisor MTC)</th>
                    <th colspan="4" style="font-size:8px; text-align:center; line-height:1.15;">Dibuat<br>(Leader MTC)</th>
                </tr>
                <tr style="height:34px; font-size:8px; text-align:center; font-weight:700; line-height:1.15;">
                    <th colspan="5" style="vertical-align:bottom; padding-bottom:3px;">
                        <div style="font-size:7px; color:#047857; margin-bottom:2px;">[Digitally Signed]</div>
                        {{ $sigs['manager']['name'] }}
                    </th>
                    <th colspan="5" style="vertical-align:bottom; padding-bottom:3px;">
                        <div style="font-size:7px; color:#047857; margin-bottom:2px;">[Digitally Signed]</div>
                        {{ $sigs['supervisor']['name'] }}
                    </th>
                    <th colspan="4" style="vertical-align:bottom; padding-bottom:3px;">
                        <div style="font-size:7px; color:#047857; margin-bottom:2px;">[Digitally Signed]</div>
                        {{ $sigs['leader']['name'] }}
                    </th>
                </tr>
                <tr>
                    <th colspan="3" class="iso-bar" style="text-align:center;">ISO 9001 &amp; 14001</th>
                    <th colspan="{{ $totalCols - 3 }}" style="text-align:center; font-size:9px;">
                        Bulan : {{ $monthName }} {{ $printData['year'] }}
                        &nbsp;|&nbsp; Semua Tanggal (1–{{ $dayCount }}) · <span style="color:#dc2626;">Merah = Minggu / Libur Nasional</span>
                        @if($printData['task_date'])
                            &nbsp;|&nbsp; Khusus Tanggal : {{ \Carbon\Carbon::parse($printData['task_date'])->format('d-m-Y') }}
                        @endif
                    </th>
                </tr>
                <tr style="background:#f8fafc; font-size:8px; text-align:center; line-height:1.15;">
                    <th rowspan="2">No</th>
                    <th rowspan="2">Nama<br>Mesin</th>
                    <th rowspan="2">Id<br>Mesin</th>
                    <th rowspan="2" style="font-size:9px;">Item Check</th>
                    <th rowspan="2">Metode</th>
                    <th rowspan="2">Standar</th>
                    <th rowspan="2">Frek</th>
                    <th colspan="{{ max(1, $dayCount) }}" style="font-size:8.5px;">Tanggal (Hari Kerja)</th>
                    <th rowspan="2">Ket.</th>
                </tr>
                <tr style="background:#f8fafc;">
                    @foreach($displayDays as $dInfo)
                        @php
                            $dayClass = $dInfo['is_red'] ? 'day-red' : ($dInfo['is_saturday'] ? 'day-sat' : '');
                        @endphp
                        <th class="day-col {{ $dayClass }}" title="{{ $dInfo['iso'] }}{{ $dInfo['is_red'] ? ' (Tanggal Merah)' : '' }}">
                            {{ $dInfo['day'] }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($sheet['items'] as $idx => $item)
                    <tr style="min-height:20px;">
                        <td style="text-align:center; font-size:9px;">{{ $item['no'] }}</td>
                        @if($idx === 0)
                            <td rowspan="{{ $rowCount }}" class="vertical-cell">{{ $sheet['machine_name'] }}</td>
                            <td rowspan="{{ $rowCount }}" class="vertical-cell">{{ $sheet['machine_code'] }}</td>
                        @endif
                        <td class="item-cell">{{ $item['item'] }}</td>
                        <td style="text-align:center; font-size:8.5px; word-break:break-word;">{{ $item['metode'] }}</td>
                        <td style="text-align:center; font-size:8.5px; word-break:break-word;">{{ $item['standar'] }}</td>
                        <td style="text-align:center; font-size:8.5px;">{{ $item['freq_short'] }}</td>
                        @foreach($displayDays as $dInfo)
                            @php
                                $dNum = $dInfo['day'];
                                $isScheduled = isset($item['scheduled_days'][$dNum]);
                                $isExecuted = isset($item['executed_days'][$dNum]);
                                $rawVal = $item['day_values'][$dNum] ?? null;
                                $isNumType = strcasecmp($item['input_type'], 'Angka') === 0;
                                $dayClass = $dInfo['is_red'] ? 'day-red' : ($dInfo['is_saturday'] ? 'day-sat' : '');
                            @endphp
                            <td class="day-col {{ $dayClass }}">
                                @if($isScheduled)
                                    @if($isExecuted)
                                        @if($isNumType && $rawVal !== null && !in_array(strtoupper((string) $rawVal), ['OK', 'NG'], true))
                                            <span style="font-size:7.5px; font-weight:700; color:#047857;" title="Hasil ukur: {{ $rawVal }}">{{ $rawVal }}</span>
                                        @elseif(strcasecmp((string) $rawVal, 'NG') === 0)
                                            <span style="font-size:10px; font-weight:800; color:#dc2626;" title="NG">&#8855;</span>
                                        @elseif((string) $rawVal === '-')
                                            <span style="font-size:8px; color:#64748b;" title="Tidak Dilakukan">-</span>
                                        @else
                                            <span class="{{ $isNumType ? 'sym-square-filled' : 'sym-circle-filled' }}" title="OK (Sudah dilaksanakan)"></span>
                                        @endif
                                    @else
                                        @if($isNumType)
                                            <span class="sym-square" title="Planning (Isi angka pengukuran)"></span>
                                        @else
                                            <span class="sym-circle" title="Planning (OK / NG)"></span>
                                        @endif
                                    @endif
                                @endif
                            </td>
                        @endforeach
                        @if($idx === 0)
                            <td rowspan="{{ $rowCount }}" style="font-size:7.5px; vertical-align:top; padding:3px;">
                                @if(!empty($sheet['notes']))
                                    {!! implode('<br>', array_map('e', $sheet['notes'])) !!}
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Judgment</td>
                    @foreach($displayDays as $dInfo)
                        @php $dm = $sheet['day_meta'][$dInfo['day']] ?? null; @endphp
                        <td class="day-col" style="font-size:7px; font-weight:700; color:{{ ($dm['judgment'] ?? '') === 'NG' ? '#dc2626' : '#047857' }};">
                            {{ $dm['judgment'] ?? '' }}
                        </td>
                    @endforeach
                    <td></td>
                </tr>
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Teknisi</td>
                    @foreach($displayDays as $dInfo)
                        @php $dm = $sheet['day_meta'][$dInfo['day']] ?? null; @endphp
                        <td class="day-col" style="font-size:6.5px; font-weight:700;" title="{{ $dm['executor_full'] ?? '' }}">
                            {{ $dm ? \Illuminate\Support\Str::limit($dm['executor'], 4, '') : '' }}
                        </td>
                    @endforeach
                    <td></td>
                </tr>
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Senior Teknisi</td>
                    @foreach($displayDays as $dInfo)
                        @php $dm = $sheet['day_meta'][$dInfo['day']] ?? null; @endphp
                        <td class="day-col" style="font-size:6.5px; font-weight:700;">
                            {{ !empty($dm['verified_by']) ? \Illuminate\Support\Str::limit($dm['verified_by'], 4, '') : '' }}
                        </td>
                    @endforeach
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="legend-box">
            <strong>* Catatan:</strong><br>
            <span class="sym-circle"></span> : Planning &nbsp;=&gt;&nbsp; &#9679; Aktual Jika OK, &nbsp;&#8855; Aktual Jika NG &nbsp;&nbsp;|&nbsp;&nbsp;
            <span class="sym-square"></span> : Planning &nbsp;=&gt;&nbsp; [123] Aktual isi angka hasil pengukuran/pengecekan<br>
            <strong>N</strong> : Jika kondisi NG/tidak bagus, tulis pada laporan ketidaknormalan &nbsp;&nbsp;|&nbsp;&nbsp;
            <strong>P</strong> : Jika kondisi mesin memerlukan perhatian khusus
        </div>
        <div class="footer-meta">
            <span>FES-PWS-{{ $sheet['line_code'] }}</span>
            <span>PT. Elektroplating Superindo</span>
        </div>
    </div>
@empty
    <div class="sheet-page" style="text-align:center; padding:30px; color:#64748b;">
        @if($statusFilter === 'done')
            Belum ada check sheet yang sudah diisi pada filter periode/line ini.
        @else
            Semua check sheet yang terjadwal pada filter ini sudah diisi, atau tidak ada jadwal yang cocok. Pilih status <strong>"Sudah Diisi (Selesai)"</strong> di atas untuk mencetak checksheet yang sudah dikerjakan.
        @endif
    </div>
@endforelse

{{-- Modal Update Item Checksheet --}}
@if($canManagePm)
<div id="editChecksheetModal" class="modal-backdrop no-print">
    <div class="modal-card" style="max-width:920px;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">
            <div>
                <h3 id="editCsTitle" style="margin:0; font-size:14px; color:#1e3a8a;">Update Check Sheet Mesin</h3>
                <div id="editCsSubtitle" style="font-size:11px; color:#64748b;"></div>
            </div>
            <button type="button" onclick="closeEditChecksheetModal()" class="btn btn-light">Tutup</button>
        </div>

        <form id="editChecksheetForm" method="POST" action="" style="margin-top:12px;">
            @csrf
            @method('PUT')
            <input type="hidden" name="return_line" value="{{ $printData['line_code'] }}">
            <input type="hidden" name="return_department" value="{{ $printData['department'] ?? '' }}">
            <input type="hidden" name="return_month" value="{{ $printData['month'] }}">
            <input type="hidden" name="return_year" value="{{ $printData['year'] }}">
            <input type="hidden" name="return_task_date" value="{{ $printData['task_date'] }}">
            <input type="hidden" name="return_status" value="{{ $statusFilter }}">
            <input type="hidden" name="return_machine_id" value="{{ $machineIdFilter }}">

            <div style="overflow-x:auto;">
                <table class="modal-table">
                    <thead>
                        <tr>
                            <th style="width:28px; text-align:center;">No</th>
                            <th>Item Check *</th>
                            <th style="width:125px;">Metode *</th>
                            <th style="width:135px;">Standar *</th>
                            <th style="width:110px;">Frekuensi *</th>
                            <th style="width:110px;">Tipe Input *</th>
                            <th style="width:46px; text-align:center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="editCsItemsBody"></tbody>
                </table>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px; flex-wrap:wrap; gap:8px;">
                <button type="button" onclick="addEditCsRow()" class="btn btn-light" style="border-color:#2563eb; color:#1d4ed8;">
                    + Tambah Item Check
                </button>
                <div style="display:flex; gap:8px;">
                    <button type="button" onclick="closeEditChecksheetModal()" class="btn btn-light">Batal</button>
                    <button type="submit" class="btn btn-green">Simpan Perubahan Checksheet</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Modal Pengisian Checksheet --}}
<div id="fillModal" class="modal-backdrop no-print">
    <div class="modal-card">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">
            <div>
                <h3 id="modalTitle" style="margin:0; font-size:14px; color:#1e3a8a;">Isi Check Sheet Preventive</h3>
                <div id="modalSubtitle" style="font-size:11px; color:#64748b;"></div>
            </div>
            <button type="button" onclick="closeFillModal()" class="btn btn-light">Tutup</button>
        </div>

        <form method="POST" action="{{ route('preventive-maintenance.executions.store') }}" style="margin-top:12px;">
            @csrf
            <input type="hidden" name="redirect_to" value="print">
            <input type="hidden" name="return_line" value="{{ $printData['line_code'] }}">
            <input type="hidden" name="return_month" value="{{ $printData['month'] }}">
            <input type="hidden" name="return_year" value="{{ $printData['year'] }}">
            <input type="hidden" name="return_period" value="{{ $workPeriod }}">
            <input type="hidden" name="return_task_date" value="{{ $printData['task_date'] }}">
            <input type="hidden" name="maintenance_pm_plan_id" id="modalPlanId">
            <input type="hidden" name="scheduled_date" id="modalScheduledDate">

            <div style="margin-bottom:10px;">
                <label style="display:block; font-weight:700; font-size:11px; margin-bottom:4px;">Pilih Jadwal Check Sheet yang Dikerjakan:</label>
                <select id="modalTaskSelect" onchange="onSelectFillTask(this.value)" class="form-input"></select>
            </div>

            <table class="modal-table">
                <thead>
                    <tr>
                        <th style="width:32px;">No</th>
                        <th>Item Check</th>
                        <th style="width:110px;">Metode</th>
                        <th style="width:120px;">Standar</th>
                        <th style="width:140px;">Hasil Aktual *</th>
                    </tr>
                </thead>
                <tbody id="modalItemsBody"></tbody>
            </table>

            <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:10px; margin-top:12px;">
                <div>
                    <label style="display:block; font-weight:700; font-size:11px; margin-bottom:3px;">Tgl Pelaksanaan (Tanggal Pengisian) *</label>
                    <input type="date" name="execution_date" id="modalExecDate" value="{{ $fillingDate }}" required class="form-input">
                </div>
                <div>
                    <label style="display:block; font-weight:700; font-size:11px; margin-bottom:3px;">Status *</label>
                    <select name="status" required class="form-input">
                        <option value="selesai" selected>Selesai (Hilangkan dari View)</option>
                        <option value="sebagian">Sebagian (Tetap Tampil)</option>
                        <option value="tidak_dilakukan">Tidak Dilakukan</option>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-weight:700; font-size:11px; margin-bottom:3px;">Teknisi / Pelaksana</label>
                    <input type="text" name="executor_name" value="{{ auth()->user()?->name }}" placeholder="Nama teknisi" class="form-input">
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-top:10px;">
                <div>
                    <label style="display:block; font-weight:700; font-size:11px; margin-bottom:3px;">Temuan (jika NG / Perhatian)</label>
                    <input type="text" name="findings" placeholder="Opsional" class="form-input">
                </div>
                <div>
                    <label style="display:block; font-weight:700; font-size:11px; margin-bottom:3px;">Tindakan Perbaikan</label>
                    <input type="text" name="action_taken" placeholder="Opsional" class="form-input">
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:14px;">
                <button type="button" onclick="closeFillModal()" class="btn btn-light">Batal</button>
                <button type="submit" class="btn btn-green">Simpan Checksheet</button>
            </div>
        </form>
    </div>
</div>

<script>
    const sheetsData = @json($sheets);
    const defaultFillingDate = @json($fillingDate);
    const updateChecksheetUrlTemplate = @json($updateChecksheetUrlTemplate);
    const pmFrequencies = @json(\App\Models\MaintenancePmPlan::FREQUENCIES);
    let activeTasks = [];

    function openEditChecksheetModal(sheetIdx) {
        const sheet = sheetsData[sheetIdx];
        const modal = document.getElementById('editChecksheetModal');
        const form = document.getElementById('editChecksheetForm');
        const tbody = document.getElementById('editCsItemsBody');
        if (!sheet || !modal || !form || !tbody) return;

        form.action = updateChecksheetUrlTemplate.replace('__ID__', String(sheet.machine_id));
        document.getElementById('editCsTitle').textContent = 'Update Check Sheet — ' + sheet.machine_name;
        document.getElementById('editCsSubtitle').textContent = sheet.line_code + ' • ' + sheet.machine_code + ' • Ubah Item Check, Metode, Standar, Frekuensi, atau Tipe Input';

        tbody.innerHTML = '';
        (sheet.items || []).forEach(it => appendEditCsRow(it));
        if (tbody.children.length === 0) {
            appendEditCsRow({});
        }
        reindexEditCsRows();
        modal.classList.add('open');
    }

    function addEditCsRow() {
        appendEditCsRow({ item: '', metode: 'Visual', standar: 'Berfungsi', frequency: 'Bulanan', input_type: 'OK/NG' });
        reindexEditCsRows();
    }

    function appendEditCsRow(it) {
        const tbody = document.getElementById('editCsItemsBody');
        if (!tbody) return;
        const tr = document.createElement('tr');
        const curFreq = it.frequency || 'Bulanan';
        const curInput = (it.input_type || '').toLowerCase() === 'angka' ? 'Angka' : 'OK/NG';
        const freqOpts = pmFrequencies.map(f => `<option value="${escapeHtml(f)}" ${f === curFreq ? 'selected' : ''}>${escapeHtml(f)}</option>`).join('');

        tr.innerHTML = `
            <td class="cs-row-no" style="text-align:center; font-weight:700;"></td>
            <td><input type="text" data-field="item" value="${escapeHtml(it.item || '')}" required class="form-input" placeholder="Nama item check"></td>
            <td><input type="text" data-field="metode" value="${escapeHtml(it.metode || 'Visual')}" required class="form-input" placeholder="Visual / Thermo Gun"></td>
            <td><input type="text" data-field="standar" value="${escapeHtml(it.standar || 'OK')}" required class="form-input" placeholder="Bersih / 5 - 15 oC"></td>
            <td><select data-field="frequency" class="form-input">${freqOpts}</select></td>
            <td>
                <select data-field="input_type" class="form-input">
                    <option value="OK/NG" ${curInput === 'OK/NG' ? 'selected' : ''}>&#9675; OK / NG</option>
                    <option value="Angka" ${curInput === 'Angka' ? 'selected' : ''}>&#9633; Angka</option>
                </select>
            </td>
            <td style="text-align:center;">
                <button type="button" onclick="removeEditCsRow(this)" title="Hapus item" style="background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; border-radius:5px; padding:3px 7px; font-weight:700; cursor:pointer;">&times;</button>
            </td>
        `;
        tbody.appendChild(tr);
    }

    function removeEditCsRow(btn) {
        const tbody = document.getElementById('editCsItemsBody');
        if (!tbody || tbody.children.length <= 1) {
            alert('Minimal harus ada 1 item check pada checksheet.');
            return;
        }
        btn.closest('tr')?.remove();
        reindexEditCsRows();
    }

    function reindexEditCsRows() {
        const tbody = document.getElementById('editCsItemsBody');
        if (!tbody) return;
        Array.from(tbody.children).forEach((tr, idx) => {
            const noCell = tr.querySelector('.cs-row-no');
            if (noCell) noCell.textContent = String(idx + 1);
            tr.querySelectorAll('[data-field]').forEach(el => {
                el.name = `items[${idx}][${el.dataset.field}]`;
            });
        });
    }

    function closeEditChecksheetModal() {
        document.getElementById('editChecksheetModal')?.classList.remove('open');
    }

    function openFillModal(sheetIdx) {
        const sheet = sheetsData[sheetIdx];
        if (!sheet || !sheet.fillable_tasks || sheet.fillable_tasks.length === 0) return;
        activeTasks = sheet.fillable_tasks;

        document.getElementById('modalTitle').textContent = 'Isi Check Sheet — ' + sheet.machine_name;
        document.getElementById('modalSubtitle').textContent = sheet.line_code + ' • ' + sheet.machine_code;

        const sel = document.getElementById('modalTaskSelect');
        sel.innerHTML = '';
        activeTasks.forEach((t, idx) => {
            const opt = document.createElement('option');
            opt.value = idx;
            opt.textContent = t.scheduled_date + ' — ' + t.plan_name + ' (' + t.frequency + ')';
            sel.appendChild(opt);
        });

        onSelectFillTask(0);
        document.getElementById('fillModal').classList.add('open');
    }

    function onSelectFillTask(idx) {
        const task = activeTasks[Number(idx)];
        if (!task) return;

        document.getElementById('modalPlanId').value = task.plan_id;
        document.getElementById('modalScheduledDate').value = task.scheduled_date_iso;
        document.getElementById('modalExecDate').value = defaultFillingDate;

        const tbody = document.getElementById('modalItemsBody');
        tbody.innerHTML = '';
        task.items.forEach((it, i) => {
            const tr = document.createElement('tr');
            const isNumeric = (it.input_type || '').toLowerCase() === 'angka';
            const inputHtml = isNumeric
                ? `<input type="text" name="checklist_result[${i}][value]" placeholder="Angka ukur..." required class="form-input">`
                : `<select name="checklist_result[${i}][value]" class="form-input">
                        <option value="OK" selected>OK (&#9679;)</option>
                        <option value="NG">NG (&#8855;)</option>
                   </select>`;

            tr.innerHTML = `
                <td style="text-align:center;">${i + 1}</td>
                <td>
                    <strong>${escapeHtml(it.item)}</strong>
                    <input type="hidden" name="checklist_result[${i}][item]" value="${escapeHtml(it.item)}">
                </td>
                <td>${escapeHtml(it.metode)}</td>
                <td>${escapeHtml(it.standar)}</td>
                <td>${inputHtml}</td>
            `;
            tbody.appendChild(tr);
        });
    }

    function closeFillModal() {
        document.getElementById('fillModal').classList.remove('open');
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
</script>
</body>
</html>
