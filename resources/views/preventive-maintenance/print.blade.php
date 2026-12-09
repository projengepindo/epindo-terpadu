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
    $fillingDate = session('sim_date') ? \Carbon\Carbon::parse(session('sim_date'))->format('Y-m-d') : now()->format('Y-m-d');
@endphp

<div class="toolbar no-print">
    <form method="GET" action="{{ route('preventive-maintenance.print') }}" class="toolbar-form">
        <strong>Filter Check Sheet:</strong>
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
    </form>

    <div style="display:flex; gap:8px; align-items:center;">
        <span style="font-size:11px; color:#475569;"><strong>{{ count($sheets) }}</strong> mesin belum diisi</span>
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
                {{ count($sheet['fillable_tasks']) }} jadwal belum diisi
            </div>
            @if(count($sheet['fillable_tasks']) > 0)
                <button type="button"
                    class="btn btn-amber"
                    onclick="openFillModal({{ $sheetIdx }})">
                    Isi Checksheet
                </button>
            @endif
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
                                $isScheduled = isset($item['scheduled_days'][$dInfo['day']]);
                                $isExecuted = isset($item['executed_days'][$dInfo['day']]);
                                $dayClass = $dInfo['is_red'] ? 'day-red' : ($dInfo['is_saturday'] ? 'day-sat' : '');
                            @endphp
                            <td class="day-col {{ $dayClass }}">
                                @if($isScheduled)
                                    @if(strcasecmp($item['input_type'], 'Angka') === 0)
                                        <span class="{{ $isExecuted ? 'sym-square-filled' : 'sym-square' }}" title="{{ $isExecuted ? 'Sudah dilaksanakan' : 'Planning (Isi angka pengukuran)' }}"></span>
                                    @else
                                        <span class="{{ $isExecuted ? 'sym-circle-filled' : 'sym-circle' }}" title="{{ $isExecuted ? 'Sudah dilaksanakan' : 'Planning (OK / NG)' }}"></span>
                                    @endif
                                @endif
                            </td>
                        @endforeach
                        <td></td>
                    </tr>
                @endforeach
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Judgment</td>
                    <td colspan="{{ max(1, $dayCount) }}"></td>
                    <td></td>
                </tr>
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Teknisi</td>
                    <td colspan="{{ max(1, $dayCount) }}"></td>
                    <td></td>
                </tr>
                <tr style="height:18px;">
                    <td colspan="7" style="text-align:right; font-weight:700; font-size:8.5px; padding-right:6px;">Senior Teknisi</td>
                    <td colspan="{{ max(1, $dayCount) }}"></td>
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
        Semua check sheet yang terjadwal pada filter ini sudah diisi, atau tidak ada jadwal yang belum dilaksanakan.
    </div>
@endforelse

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
    let activeTasks = [];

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
