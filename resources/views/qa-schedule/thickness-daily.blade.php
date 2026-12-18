@extends('layouts.erp')

@section('title', 'Schedule & Input Thickness Harian (FES-PQA-1-017)')

@section('content')
@php
    $thkInstruments = ($thicknessInstruments ?? collect())->map(function ($mi) {
        $catCode = strtoupper((string) ($mi->category?->code ?? ''));
        $nm = strtolower((string) $mi->name);
        $isPrimary = $catCode === 'THK' || str_contains($nm, 'thickness') || str_contains($nm, 'x ray') || str_contains($nm, 'x-ray');

        return [
            'id' => $mi->id,
            'code' => $mi->code,
            'name' => $mi->name,
            'brand' => $mi->brand ?: '',
            'serial' => $mi->serial_number ?: '',
            'is_primary' => $isPrimary,
            'label' => trim($mi->code.' · '.$mi->name.($mi->brand ? ' ('.$mi->brand.')' : '').($mi->serial_number ? ' · '.$mi->serial_number : '')),
        ];
    })->values()->all();

    $defaultDateIso = now()->year === (int) $year && now()->month === (int) $month
        ? now()->format('Y-m-d')
        : sprintf('%04d-%02d-01', $year, $month);

    $defaultPicName = auth()->user()?->name ?? 'Staff QA';
    $thkLinesList = $lines ?? ['PZ6', 'PZIR', 'PBR', 'PN1', 'PHC', 'PEN'];
@endphp

<div class="space-y-4">
    {{-- HEADER HALAMAN + TOMBOL KEMBALI KE PAGE SEBELUMNYA (SST) --}}
    <div class="bg-white border-2 border-slate-900 rounded-lg p-3.5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 bg-slate-900 text-white font-mono text-[10px] font-bold tracking-wider">FES-PQA-1-017</span>
                <span class="text-[10px] font-bold uppercase tracking-widest text-slate-500">PT. EPINDO · DIVISI QUALITY ASSURANCE</span>
            </div>
            <h1 class="text-base font-extrabold text-slate-900 mt-1">Schedule &amp; Pelaksanaan Pengechekan Thickness Harian</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Periode: <strong class="font-mono text-slate-800">{{ $monthNames[$month] }} {{ $year }}</strong> · Pilih Customer &amp; Part melalui popup database part (Spesifikasi &amp; Standar otomatis terisi), hingga <strong>10 titik pengukuran</strong>.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('qa-schedule.index', ['tab' => 'sst', 'sub' => 'schedule', 'year' => $year, 'month' => $month]) }}"
               class="px-3 py-1.5 rounded bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold inline-flex items-center gap-1.5">
                ← Kembali ke Halaman Sebelumnya (SST)
            </a>
            <a href="{{ route('qa-schedule.thickness-customer.index') }}"
               style="background:#1d4ed8; color:#ffffff; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:800; text-decoration:none;">
                📄 Request Customer (FES-PQA-0-009)
            </a>
            <a href="{{ route('qa-schedule.index', ['tab' => 'thickness', 'sub' => 'schedule', 'year' => $year, 'month' => $month]) }}"
               class="px-3 py-1.5 rounded bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 text-xs font-bold">
                Tab Thickness QA
            </a>
        </div>
    </div>

    {{-- FLASH MESSAGES --}}
    @if(session('success'))
        <div class="px-4 py-2.5 rounded border-l-4 border-emerald-600 bg-emerald-50 text-emerald-900 text-xs font-semibold flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 font-bold">×</button>
        </div>
    @endif
    @if($errors->any())
        <div class="px-4 py-2.5 rounded border-l-4 border-rose-600 bg-rose-50 text-rose-900 text-xs font-semibold">
            {{ $errors->first() }}
        </div>
    @endif
    @if(session('thickness_sheet_id'))
        <div class="px-4 py-2.5 rounded-lg border-2 border-emerald-600 bg-emerald-50 text-emerald-950 text-xs font-semibold flex flex-wrap items-center justify-between gap-2">
            <span>Laporan Pengechekan Thickness Harian (<strong>FES-PQA-1-017</strong>) tersimpan dan siap dicetak.</span>
            <a href="{{ route('qa-schedule.thickness-daily.print', session('thickness_sheet_id')) }}" target="_blank"
               class="px-3 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-extrabold">
                🖨️ Cetak Laporan FES-PQA-1-017
            </a>
        </div>
    @endif

    {{-- MATRIKS SCHEDULE THICKNESS BULANAN (KLIK TANGGAL UNTUK MUAT KE FORM) --}}
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="bg-slate-800 text-white px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
            <div class="flex flex-wrap items-center gap-2">
                <span>Master Schedule Thickness — {{ $monthNames[$month] }} {{ $year }}</span>
                <span class="text-[10px] font-normal text-slate-300">(Klik angka tanggal pada header untuk memuat jadwal tanggal tersebut ke form input)</span>
            </div>
            <form method="GET" action="{{ route('qa-schedule.thickness-daily.index') }}" class="flex items-center gap-1.5 text-slate-900">
                <select name="month" onchange="this.form.submit()" class="px-2 py-0.5 rounded bg-white text-[11px] font-bold">
                    @foreach($monthNames as $mNum => $mLbl)
                        <option value="{{ $mNum }}" @selected((int) $month === $mNum)>{{ $mLbl }}</option>
                    @endforeach
                </select>
                <select name="year" onchange="this.form.submit()" class="px-2 py-0.5 rounded bg-white text-[11px] font-mono font-bold">
                    @foreach(range(now()->year - 1, now()->year + 2) as $y)
                        <option value="{{ $y }}" @selected((int) $year === $y)>{{ $y }}</option>
                    @endforeach
                </select>
                <select name="line" onchange="this.form.submit()" class="px-2 py-0.5 rounded bg-white text-[11px] font-bold">
                    <option value="">Semua Line</option>
                    @foreach($thkLinesList as $lc)
                        <option value="{{ $lc }}" @selected($lineFilter === $lc)>Line {{ $lc }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                        <th class="py-1.5 px-2.5 border-r border-slate-300 sticky left-0 bg-slate-100 z-10 min-w-[65px]">Line</th>
                        <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Capaian</th>
                        @foreach($daysInMonth as $dInfo)
                            <th class="py-1 px-1 border-r border-slate-200 text-center min-w-[28px] {{ $dInfo['is_sunday'] ? 'bg-rose-50 text-rose-600' : ($dInfo['is_today'] ? 'bg-blue-100 text-[#4e73df]' : '') }}">
                                <button type="button" onclick="selectDateFromMatrix('{{ $dInfo['iso'] }}')" title="Muat jadwal tanggal {{ $dInfo['iso'] }}" class="w-full hover:underline cursor-pointer">
                                    <div class="font-mono leading-none font-extrabold">{{ sprintf('%02d', $dInfo['day']) }}</div>
                                    <div class="text-[8px] font-normal mt-0.5 leading-none opacity-80">{{ $dInfo['dow'] }}</div>
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($matrixRows as $mRow)
                        <tr class="hover:bg-slate-50">
                            <td class="py-1.5 px-2.5 border-r border-slate-300 sticky left-0 bg-white z-10 font-mono font-extrabold text-[#4e73df]">{{ $mRow['line_code'] }}</td>
                            <td class="py-1.5 px-2 border-r border-slate-300 text-center font-mono font-bold">{{ $mRow['done'] }}/{{ $mRow['total'] }}</td>
                            @foreach($daysInMonth as $dNum => $dInfo)
                                @php $dayItems = $mRow['cells'][$dNum] ?? []; @endphp
                                <td class="p-0.5 border-r border-slate-200 text-center align-middle {{ $dInfo['is_sunday'] ? 'bg-rose-50/60' : ($dInfo['is_today'] ? 'bg-blue-50/60' : '') }}">
                                    @foreach($dayItems as $sc)
                                        @php
                                            $v = $sc->result?->verdict;
                                            if ($v === 'fail') { $cls = 'bg-rose-600 text-white border-rose-700'; $sym = 'NG'; }
                                            elseif ($v === 'pass' || $sc->status === 'done') { $cls = 'bg-emerald-600 text-white border-emerald-700'; $sym = 'OK'; }
                                            elseif ($sc->status === 'in_progress') { $cls = 'bg-amber-500 text-white border-amber-600'; $sym = '▶'; }
                                            else { $cls = 'bg-white text-[#4e73df] border-2 border-[#4e73df]'; $sym = ''; }
                                        @endphp
                                        <button type="button" onclick="selectDateFromMatrix('{{ $dInfo['iso'] }}')"
                                                title="{{ $sc->document_no ?: '#'.$sc->id }} · {{ $sc->line_code }} · Klik untuk input tanggal {{ $dInfo['iso'] }}"
                                                class="inline-flex items-center justify-center w-5 h-5 rounded-full border text-[8px] font-extrabold leading-none hover:opacity-80 {{ $cls }}">
                                            {{ $sym }}
                                        </button>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($daysInMonth) + 2 }}" class="py-5 text-center text-slate-400">Belum ada jadwal Thickness bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- FORM PENGINPUTAN LAPORAN PENGECHEKAN THICKNESS HARIAN (FES-PQA-1-017) --}}
    <div class="bg-white border border-slate-400 rounded-lg p-4 space-y-3">
        @if(!empty($editingSheet))
            <div class="px-3.5 py-2 rounded border-2 border-blue-600 bg-blue-50 text-blue-950 text-xs font-bold flex flex-wrap items-center justify-between gap-2">
                <span>✏️ Sedang mengedit dokumen <span class="font-mono">{{ $editingSheet['document_no'] ?? $editingSheet['id'] }}</span> (status belum terkunci — dapat dilengkapi sampai semua bagian terkait menyetujui).</span>
                <a href="{{ route('qa-schedule.thickness-daily.index', ['year' => $year, 'month' => $month]) }}"
                   style="background:#fff; color:#1e3a8a; border:1px solid #93c5fd; padding:3px 10px; border-radius:4px; font-size:11px; font-weight:700; text-decoration:none;">
                    Batal Edit / Buat Baru
                </a>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono text-[10px] font-bold">FES-PQA-1-017</span>
                <h2 class="text-xs font-extrabold uppercase text-slate-900">Form Input Thickness Harian</h2>
                <span id="thk-point-badge" style="background:#e0e7ff; color:#1e3a8a; padding:2px 8px; border-radius:4px; font-family:monospace; font-size:10px; font-weight:800;">2 Titik Ukur (maks 10)</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <input type="date" id="thk-daily-date-picker" value="{{ $editingSheet['report_date'] ?? $defaultDateIso }}"
                       onchange="syncThicknessDailyDate(this.value)"
                       class="px-2.5 py-1 border border-slate-300 rounded font-mono text-xs font-bold text-slate-800 bg-white">
                <button type="button" onclick="loadThicknessSchedulesForDate(document.getElementById('thk-daily-date-picker').value)"
                        style="background:#2563eb; color:#ffffff; border:1px solid #1d4ed8; padding:5px 10px; border-radius:4px; font-size:11px; font-weight:700; cursor:pointer;">
                    Muat Jadwal Tanggal Ini
                </button>
                <button type="button" onclick="changeThicknessPointCount(-1)" id="btn-dec-point"
                        style="background:#f1f5f9; color:#0f172a; border:1px solid #94a3b8; padding:5px 10px; border-radius:4px; font-size:11px; font-weight:700; cursor:pointer;">
                    − Kurangi Poin
                </button>
                <button type="button" onclick="changeThicknessPointCount(1)" id="btn-inc-point"
                        style="background:#4338ca; color:#ffffff; border:1px solid #3730a3; padding:5px 10px; border-radius:4px; font-size:11px; font-weight:800; cursor:pointer;">
                    + Tambah Poin (s/d 10)
                </button>
                <button type="button" onclick="addThicknessDailyRow()"
                        style="background:#0f172a; color:#ffffff; border:1px solid #0f172a; padding:5px 10px; border-radius:4px; font-size:11px; font-weight:700; cursor:pointer;">
                    + Tambah Baris
                </button>
            </div>
        </div>

        <form method="POST" action="{{ route('qa-schedule.thickness-daily.store') }}" enctype="multipart/form-data" id="thickness-daily-form" class="space-y-3 text-xs">
            @csrf
            <input type="hidden" name="sheet_id" value="{{ $editingSheet['id'] ?? '' }}">
            <input type="hidden" name="report_date" id="thk-report-date-hidden" value="{{ $editingSheet['report_date'] ?? $defaultDateIso }}">
            <input type="hidden" name="point_count" id="thk-point-count-hidden" value="{{ (int) ($editingSheet['point_count'] ?? 2) }}">

            <div class="overflow-x-auto border-2 border-slate-900 rounded bg-white">
                {{-- KOP DOKUMEN FES-PQA-1-017 --}}
                <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:1280px;">
                    <colgroup>
                        <col style="width:11%;">
                        <col style="width:62%;">
                        <col style="width:9%;">
                        <col style="width:9%;">
                        <col style="width:9%;">
                    </colgroup>
                    <tr>
                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 4px; vertical-align:middle;">
                            <div style="font-size:15px; font-weight:900; letter-spacing:1px; color:#0f172a;">EPINDO</div>
                            <div style="font-size:10px; font-weight:700; color:#334155; border-top:1px solid #0f172a; margin-top:4px; padding-top:2px;">ISO 9001</div>
                        </td>
                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 8px; vertical-align:middle;">
                            <div style="font-size:15px; font-weight:900; letter-spacing:0.5px; color:#0f172a;">LAPORAN PENGECHEKAN THICKNESS HARIAN</div>
                            <div style="font-size:11px; font-weight:700; color:#1e293b; border-top:1px solid #0f172a; margin-top:4px; padding-top:3px;">
                                TANGGAL : <span id="thk-kop-tanggal">{{ \Carbon\Carbon::parse($defaultDateIso)->translatedFormat('d F Y') }}</span>
                            </div>
                        </td>
                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                            <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Disetujui</div>
                            <div style="height:34px;"></div>
                            <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">SPV QA</div>
                        </td>
                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                            <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Diperiksa</div>
                            <div style="height:34px;"></div>
                            <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">SPV QA</div>
                        </td>
                        <td style="border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                            <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Dibuat</div>
                            <div style="height:34px; display:flex; align-items:center; justify-content:center; font-size:9px; color:#334155; font-weight:600;">{{ $defaultPicName }}</div>
                            <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">STAFF QA</div>
                        </td>
                    </tr>
                </table>

                {{-- TABEL DINAMIS 2..10 TITIK --}}
                <table id="thk-daily-table" style="width:100%; border-collapse:collapse; min-width:1280px; font-size:11px;">
                    <thead>
                        <tr style="background:#e2e8f0; color:#0f172a; font-weight:800; text-align:center;">
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:95px;">SCHEDULE</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:65px;">LINE</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:115px;">ID CUST. <span style="font-size:9px; color:#1d4ed8;">(Popup)</span></th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:160px;">NAMA PART <span style="font-size:9px; color:#1d4ed8;">(Popup)</span></th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:110px;">SPECIFICATION</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:170px;">ALAT UKUR (QA)</th>
                            <th colspan="2" style="border:1px solid #0f172a; padding:3px 2px;">STANDAR (MIKRON)</th>
                            <th id="thk-hasil-cek-th" colspan="2" style="border:1px solid #0f172a; padding:3px 2px;">HASIL CEK (POIN 1–2)</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:65px;">KEPUTUSAN</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:95px;">LAMPIRAN</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:105px;">TINDAKAN</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; min-width:85px;">PIC</th>
                            <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px; width:28px;">×</th>
                        </tr>
                        <tr id="thk-sub-header-row" style="background:#f1f5f9; color:#0f172a; font-weight:800; text-align:center; font-size:10px;">
                            <th style="border:1px solid #0f172a; padding:2px; min-width:52px;">MIN</th>
                            <th style="border:1px solid #0f172a; padding:2px; min-width:52px;">MAK</th>
                            <th class="thk-pt-th" data-pt="1" style="border:1px solid #0f172a; padding:2px; min-width:54px;">POIN 1</th>
                            <th class="thk-pt-th" data-pt="2" style="border:1px solid #0f172a; padding:2px; min-width:54px;">POIN 2</th>
                        </tr>
                    </thead>
                    <tbody id="thk-daily-rows-container">
                        {{-- Diisi dinamis oleh JS --}}
                    </tbody>
                </table>

                {{-- FOOTER FORM FES-PQA-1-017 --}}
                <div style="display:flex; justify-content:space-between; align-items:center; padding:4px 10px; background:#f8fafc; border-top:1px solid #0f172a; font-size:10px; font-weight:700; color:#334155;">
                    <span style="font-family:monospace;">FES-PQA-1-017</span>
                    <span>PT. Elektroplating Superindo</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex-1 min-w-[240px]">
                    <input type="text" name="notes" value="{{ $editingSheet['notes'] ?? '' }}" placeholder="Catatan umum pengecekan Thickness harian (opsional)..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs">
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="addThicknessDailyRow()"
                            style="background:#f1f5f9; color:#0f172a; border:1px solid #94a3b8; padding:6px 12px; border-radius:4px; font-size:12px; font-weight:700; cursor:pointer;">
                        + Tambah Baris
                    </button>
                    <button type="submit"
                            style="background:#047857; color:#ffffff; border:1px solid #065f46; padding:6px 14px; border-radius:4px; font-size:12px; font-weight:800; cursor:pointer;">
                        {{ !empty($editingSheet) ? 'Simpan Perubahan Dokumen' : 'Simpan Laporan Thickness Harian (FES-PQA-1-017)' }}
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- ARSIP LAPORAN PENGECHEKAN THICKNESS HARIAN (FES-PQA-1-017) --}}
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="px-3.5 py-2 bg-slate-900 text-white text-xs font-extrabold flex items-center justify-between">
            <span>Arsip Laporan Pengechekan Thickness Harian (FES-PQA-1-017) — {{ $monthNames[$month] }} {{ $year }} ({{ count($thicknessDailySheets) }} dokumen)</span>
            <span class="text-[10px] font-mono text-slate-300">ISO 9001 · A4 Landscape</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-slate-100 border-b border-slate-300 text-slate-700">
                        <th class="py-1.5 px-2.5">No. Dokumen</th>
                        <th class="py-1.5 px-2.5">Tanggal</th>
                        <th class="py-1.5 px-2.5 text-center">Titik Ukur</th>
                        <th class="py-1.5 px-2.5 text-center">Hasil (OK / NG)</th>
                        <th class="py-1.5 px-2.5 text-center">Lampiran</th>
                        <th class="py-1.5 px-2.5 text-center">Pengesahan</th>
                        <th class="py-1.5 px-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($thicknessDailySheets as $tds)
                        @php
                            $tdsLocked = (bool) ($tds['is_locked'] ?? (! empty($tds['dibuat_by']) && ! empty($tds['diperiksa_by']) && ! empty($tds['disetujui_by'])));
                        @endphp
                        <tr>
                            <td class="py-1.5 px-2.5 font-mono font-bold text-slate-900">{{ $tds['document_no'] ?? $tds['id'] }}</td>
                            <td class="py-1.5 px-2.5 font-mono">{{ $tds['report_date'] ?? '-' }}</td>
                            <td class="py-1.5 px-2.5 text-center font-mono font-bold text-indigo-700">{{ (int) ($tds['point_count'] ?? 2) }} Titik</td>
                            <td class="py-1.5 px-2.5 text-center font-mono">
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">OK: {{ $tds['summary']['ok'] ?? 0 }}</span>
                                @if(($tds['summary']['ng'] ?? 0) > 0)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">NG: {{ $tds['summary']['ng'] }}</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-center font-mono text-[10px]">
                                @php $attCnt = (int) ($tds['summary']['attachments'] ?? 0); @endphp
                                @if($attCnt > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 font-bold">📎 {{ $attCnt }} file</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-center text-[10px]">
                                <div class="flex flex-wrap items-center justify-center gap-1">
                                    <span style="padding:1px 6px; border-radius:3px; font-weight:700; background:#dcfce7; color:#166534;">Dibuat ✓</span>
                                    <span style="padding:1px 6px; border-radius:3px; font-weight:700; {{ !empty($tds['diperiksa_by']) ? 'background:#dcfce7; color:#166534;' : 'background:#fef3c7; color:#92400e;' }}">
                                        Diperiksa {{ !empty($tds['diperiksa_by']) ? '✓' : '⏳' }}
                                    </span>
                                    <span style="padding:1px 6px; border-radius:3px; font-weight:700; {{ !empty($tds['disetujui_by']) ? 'background:#dcfce7; color:#166534;' : 'background:#fef3c7; color:#92400e;' }}">
                                        Disetujui {{ !empty($tds['disetujui_by']) ? '✓' : '⏳' }}
                                    </span>
                                    @if($tdsLocked)
                                        <span style="padding:1px 6px; border-radius:3px; font-weight:800; background:#0f172a; color:#ffffff;">🔒 TERKUNCI</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                @if(! $tdsLocked)
                                    <a href="{{ route('qa-schedule.thickness-daily.index', ['year' => $year, 'month' => $month, 'edit' => $tds['id']]) }}"
                                       style="display:inline-block; padding:3px 8px; border-radius:4px; background:#eff6ff; color:#1d4ed8; border:1px solid #93c5fd; font-size:10px; font-weight:700; text-decoration:none; margin-right:3px;">
                                        ✏️ Edit
                                    </a>
                                @endif
                                <a href="{{ route('qa-schedule.thickness-daily.print', $tds['id']) }}" target="_blank"
                                   style="display:inline-block; padding:3px 8px; border-radius:4px; background:#047857; color:#ffffff; font-size:10px; font-weight:700; text-decoration:none;">
                                    🖨️ Cetak
                                </a>
                                @if(!empty($canApproveQa) && empty($tds['diperiksa_by']))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $tds['id']) }}" class="inline ml-1">
                                        @csrf
                                        <input type="hidden" name="stage" value="diperiksa">
                                        <button type="submit" style="padding:3px 8px; border-radius:4px; background:#1d4ed8; color:#ffffff; border:none; font-size:10px; font-weight:700; cursor:pointer;">Diperiksa</button>
                                    </form>
                                @endif
                                @if(!empty($canApproveQa) && empty($tds['disetujui_by']))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $tds['id']) }}" class="inline ml-1">
                                        @csrf
                                        <input type="hidden" name="stage" value="disetujui">
                                        <button type="submit" style="padding:3px 8px; border-radius:4px; background:#0f172a; color:#ffffff; border:none; font-size:10px; font-weight:700; cursor:pointer;">Disetujui</button>
                                    </form>
                                @endif
                                @if($tdsLocked && !empty($isSuperAdmin))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-daily.unlock', $tds['id']) }}" class="inline ml-1">
                                        @csrf
                                        <button type="submit" onclick="return confirm('Buka kunci dokumen {{ $tds['document_no'] ?? $tds['id'] }} untuk revisi?')"
                                                style="padding:3px 8px; border-radius:4px; background:#dc2626; color:#ffffff; border:none; font-size:10px; font-weight:700; cursor:pointer;">🔓 Unlock</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-center text-slate-400">Belum ada arsip laporan Thickness harian untuk {{ $monthNames[$month] }} {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL POPUP SELECTOR CUSTOMER ID & NAMA PART (DATABASE PART) --}}
<div id="thk-part-popup-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-4xl w-full shadow-2xl border-2 border-slate-800 overflow-hidden flex flex-col max-h-[85vh]">
        <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold">Pilih Customer ID &amp; Nama Part (Database Part ERP)</h3>
                <p class="text-[11px] text-slate-300">Memilih part otomatis mengisi <strong>ID Cust.</strong>, <strong>Nama Part</strong>, <strong>Specification</strong>, serta <strong>Standar Mikron (Min / Mak)</strong>.</p>
            </div>
            <button type="button" onclick="closePartPopupSelector()" class="w-7 h-7 rounded bg-slate-700 hover:bg-slate-600 text-white font-bold">×</button>
        </div>
        <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
            <input type="text" id="thk-part-search-input" placeholder="Ketik ID Customer, Nama Customer, Nama Part, No Part, atau Spesifikasi..."
                   oninput="debouncedSearchParts(this.value)"
                   class="flex-1 min-w-[240px] px-3 py-2 border border-slate-300 rounded text-xs font-semibold bg-white">
            <button type="button" onclick="fetchPartsFromServer(document.getElementById('thk-part-search-input').value)"
                    class="px-3.5 py-2 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-xs font-bold">
                🔍 Cari
            </button>
        </div>
        <div class="overflow-y-auto flex-1">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-slate-100 border-b border-slate-300 text-slate-700">
                    <tr>
                        <th class="py-2 px-2.5">ID Cust.</th>
                        <th class="py-2 px-2.5">Nama Part &amp; Part No</th>
                        <th class="py-2 px-2.5">Specification</th>
                        <th class="py-2 px-2.5 text-center">Standar Mikron</th>
                        <th class="py-2 px-2.5 text-right">Pilih</th>
                    </tr>
                </thead>
                <tbody id="thk-part-popup-tbody" class="divide-y divide-slate-200">
                    {{-- Diisi via JS --}}
                </tbody>
            </table>
        </div>
        <div class="px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500">
            <span id="thk-part-popup-status">Memuat daftar part...</span>
            <button type="button" onclick="closePartPopupSelector()" class="px-3 py-1 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold">Tutup</button>
        </div>
    </div>
</div>

<script>
(function () {
    const THK_QA_INSTRUMENTS = @json($thkInstruments);
    const THK_SCHEDULES_BY_DATE = @json($thicknessSchedulesPayload ?? []);
    const THK_LINES = @json(array_values($thkLinesList));
    const INITIAL_PARTS = @json($initialParts ?? []);
    const EDITING_SHEET = @json($editingSheet ?? null);
    const SEARCH_PARTS_URL = @json(route('qa-schedule.thickness-daily.search-parts'));
    const DEFAULT_PIC = @json($defaultPicName);
    const DEFAULT_DATE = @json($defaultDateIso);

    let thkRowSeq = 0;
    let currentPointCount = 2;
    let activePopupRowIdx = null;
    let searchTimer = null;

    function buildQaInstrumentSelectHtml(selectedId) {
        const primary = THK_QA_INSTRUMENTS.filter(function (i) { return i.is_primary; });
        const others = THK_QA_INSTRUMENTS.filter(function (i) { return !i.is_primary; });
        const defId = selectedId || (primary.length > 0 ? primary[0].id : (others.length > 0 ? others[0].id : ''));

        let html = '<option value="">-- Pilih Alat Ukur QA --</option>';
        if (primary.length > 0) {
            html += '<optgroup label="Alat Ukur Thickness &amp; X-Ray (QA)">';
            primary.forEach(function (i) {
                const sel = String(i.id) === String(defId) ? ' selected' : '';
                html += '<option value="' + i.id + '"' + sel + '>' + i.label + '</option>';
            });
            html += '</optgroup>';
        }
        if (others.length > 0) {
            html += '<optgroup label="Alat Ukur QA Lainnya">';
            others.forEach(function (i) {
                const sel = String(i.id) === String(defId) ? ' selected' : '';
                html += '<option value="' + i.id + '"' + sel + '>' + i.label + '</option>';
            });
            html += '</optgroup>';
        }
        return html;
    }

    function buildLineOptionsHtml(selectedLine) {
        let html = '<option value="">-</option>';
        THK_LINES.forEach(function (lc) {
            const sel = String(lc).toUpperCase() === String(selectedLine || '').toUpperCase() ? ' selected' : '';
            html += '<option value="' + lc + '"' + sel + '>' + lc + '</option>';
        });
        return html;
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    window.syncThicknessDailyDate = function (isoDate) {
        const hidden = document.getElementById('thk-report-date-hidden');
        if (hidden) hidden.value = isoDate;
        const picker = document.getElementById('thk-daily-date-picker');
        if (picker && picker.value !== isoDate) picker.value = isoDate;
        const kop = document.getElementById('thk-kop-tanggal');
        if (kop && isoDate) {
            const parts = isoDate.split('-');
            if (parts.length === 3) {
                const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
                kop.textContent = parseInt(parts[2], 10) + ' ' + (months[parseInt(parts[1], 10) - 1] || parts[1]) + ' ' + parts[0];
            }
        }
    };

    window.selectDateFromMatrix = function (isoDate) {
        window.loadThicknessSchedulesForDate(isoDate);
        const formEl = document.getElementById('thickness-daily-form');
        if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    window.changeThicknessPointCount = function (delta) {
        const next = Math.max(2, Math.min(10, currentPointCount + delta));
        if (next === currentPointCount) return;
        currentPointCount = next;

        const hiddenPt = document.getElementById('thk-point-count-hidden');
        if (hiddenPt) hiddenPt.value = String(currentPointCount);
        const badge = document.getElementById('thk-point-badge');
        if (badge) badge.textContent = currentPointCount + ' Titik Ukur (maks 10)';

        const hasilTh = document.getElementById('thk-hasil-cek-th');
        if (hasilTh) {
            hasilTh.setAttribute('colspan', String(currentPointCount));
            hasilTh.textContent = 'HASIL CEK (POIN 1–' + currentPointCount + ')';
        }

        // Update sub-header POIN 1..N
        const subRow = document.getElementById('thk-sub-header-row');
        if (subRow) {
            subRow.querySelectorAll('th.thk-pt-th').forEach(function (th) { th.remove(); });
            for (let p = 1; p <= currentPointCount; p++) {
                const th = document.createElement('th');
                th.className = 'thk-pt-th';
                th.setAttribute('data-pt', String(p));
                th.setAttribute('style', 'border:1px solid #0f172a; padding:2px; min-width:54px;');
                th.textContent = 'POIN ' + p;
                subRow.appendChild(th);
            }
        }

        // Update setiap baris yang ada tanpa menghilangkan nilai yang sudah diketik
        document.querySelectorAll('#thk-daily-rows-container tr[data-thk-row]').forEach(function (tr) {
            const idx = parseInt(tr.getAttribute('data-thk-row'), 10);
            const existingVals = {};
            tr.querySelectorAll('td.thk-pt-td').forEach(function (td) {
                const p = td.getAttribute('data-pt');
                const inp = td.querySelector('input');
                if (p && inp) existingVals[p] = inp.value;
                td.remove();
            });
            const kepTd = tr.querySelector('td.thk-kep-td');
            const numStyle = 'width:100%; padding:2px 4px; border:1px solid #cbd5e1; border-radius:2px; font-size:10.5px; background:#fff; font-family:monospace; text-align:center; font-weight:700;';
            for (let p = 1; p <= currentPointCount; p++) {
                const td = document.createElement('td');
                td.className = 'thk-pt-td';
                td.setAttribute('data-pt', String(p));
                td.setAttribute('style', 'border:1px solid #0f172a; padding:2px;');
                const val = existingVals[String(p)] !== undefined ? existingVals[String(p)] : '';
                td.innerHTML = '<input type="number" step="any" name="rows[' + idx + '][poin_' + p + ']" value="' + escapeHtml(val) + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="P' + p + '" style="' + numStyle + '">';
                tr.insertBefore(td, kepTd);
            }
            window.recalcThicknessRow(idx);
        });
    };

    window.loadThicknessSchedulesForDate = function (isoDate) {
        window.syncThicknessDailyDate(isoDate);
        const container = document.getElementById('thk-daily-rows-container');
        if (!container) return;
        const list = THK_SCHEDULES_BY_DATE[isoDate] || [];
        container.innerHTML = '';
        thkRowSeq = 0;

        if (list.length === 0) {
            window.addThicknessDailyRow();
            window.addThicknessDailyRow();
            return;
        }
        list.forEach(function (item) {
            window.addThicknessDailyRow(item);
        });
    };

    window.addThicknessDailyRow = function (preset) {
        const container = document.getElementById('thk-daily-rows-container');
        if (!container) return;
        const idx = thkRowSeq++;
        const p = preset || {};

        const inp = 'width:100%; padding:2px 4px; border:1px solid #cbd5e1; border-radius:2px; font-size:10.5px; background:#fff;';
        const num = inp + ' font-family:monospace; text-align:center;';

        let pointsHtml = '';
        for (let pt = 1; pt <= currentPointCount; pt++) {
            const pVal = p['poin_' + pt] !== undefined ? p['poin_' + pt] : '';
            pointsHtml += '<td class="thk-pt-td" data-pt="' + pt + '" style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][poin_' + pt + ']" value="' + escapeHtml(pVal) + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="P' + pt + '" style="' + num + ' font-weight:700;">' +
            '</td>';
        }

        const tr = document.createElement('tr');
        tr.setAttribute('data-thk-row', idx);
        tr.innerHTML =
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="hidden" name="rows[' + idx + '][qa_test_schedule_id]" value="' + escapeHtml(p.qa_test_schedule_id || '') + '">' +
                '<input type="hidden" name="rows[' + idx + '][part_id]" id="thk-part-id-' + idx + '" value="' + escapeHtml(p.part_id || '') + '">' +
                '<input type="text" name="rows[' + idx + '][schedule_ref]" value="' + escapeHtml(p.schedule_ref || '') + '" placeholder="QA-THK-..." style="' + num + ' font-size:9.5px;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<select name="rows[' + idx + '][line_code]" id="thk-line-' + idx + '" style="' + num + ' font-weight:700; color:#1d4ed8;">' + buildLineOptionsHtml(p.line_code) + '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<div style="display:flex; gap:2px; align-items:center;">' +
                    '<input type="text" readonly onclick="openPartPopupSelector(' + idx + ')" name="rows[' + idx + '][id_cust]" id="thk-cust-' + idx + '" value="' + escapeHtml(p.id_cust || '') + '" placeholder="Pilih Cust..." style="' + inp + ' cursor:pointer; background:#f8fafc; font-weight:700;">' +
                    '<button type="button" onclick="openPartPopupSelector(' + idx + ')" title="Pilih Customer &amp; Part dari Database" style="padding:2px 5px; background:#1e3a8a; color:#fff; border:none; border-radius:2px; font-size:10px; cursor:pointer; flex-shrink:0;">🔍</button>' +
                '</div>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" readonly onclick="openPartPopupSelector(' + idx + ')" name="rows[' + idx + '][nama_part]" id="thk-part-' + idx + '" value="' + escapeHtml(p.nama_part || '') + '" placeholder="Klik untuk pilih Part..." style="' + inp + ' cursor:pointer; background:#f8fafc; font-weight:700; color:#0f172a;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][specification]" id="thk-spec-' + idx + '" value="' + escapeHtml(p.specification || '') + '" placeholder="Auto dari Part" style="' + inp + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<select name="rows[' + idx + '][measuring_instrument_id]" style="' + inp + ' font-size:10px; color:#0f172a;">' + buildQaInstrumentSelectHtml(p.measuring_instrument_id) + '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][std_min]" id="thk-min-' + idx + '" value="' + escapeHtml(p.std_min !== undefined ? p.std_min : '') + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="Min" style="' + num + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][std_max]" id="thk-max-' + idx + '" value="' + escapeHtml(p.std_max !== undefined ? p.std_max : '') + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="Mak" style="' + num + '">' +
            '</td>' +
            pointsHtml +
            '<td class="thk-kep-td" style="border:1px solid #0f172a; padding:2px; text-align:center;">' +
                '<select name="rows[' + idx + '][keputusan]" id="thk-keputusan-' + idx + '" style="width:100%; padding:2px; border:1px solid #cbd5e1; border-radius:2px; font-weight:800; text-align:center; font-size:10.5px; background:#fff;">' +
                    '<option value="">-</option>' +
                    '<option value="OK">OK</option>' +
                    '<option value="NG">NG</option>' +
                '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px; text-align:center;">' +
                '<input type="hidden" name="rows[' + idx + '][existing_attachment_path]" value="' + escapeHtml(p.attachment_path || '') + '">' +
                '<input type="hidden" name="rows[' + idx + '][existing_attachment_name]" value="' + escapeHtml(p.attachment_name || '') + '">' +
                '<input type="file" name="rows[' + idx + '][attachment]" id="thk-att-' + idx + '" accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.doc,.docx" onchange="onThicknessAttachmentChange(' + idx + ', this)" style="display:none;">' +
                '<button type="button" onclick="document.getElementById(\'thk-att-' + idx + '\').click()" id="thk-att-btn-' + idx + '" style="width:100%; padding:2px 4px; border:1px solid ' + (p.attachment_name ? '#2563eb' : '#94a3b8') + '; border-radius:3px; background:' + (p.attachment_name ? '#dbeafe' : '#f8fafc') + '; color:' + (p.attachment_name ? '#1e40af' : '#1e293b') + '; font-size:9.5px; font-weight:700; cursor:pointer; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">' + (p.attachment_name ? ('📎 ' + escapeHtml(p.attachment_name)) : '📎 Lampirkan') + '</button>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][tindakan]" value="' + escapeHtml(p.tindakan || '') + '" placeholder="Jika NG..." style="' + inp + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][pic]" value="' + escapeHtml(p.pic || DEFAULT_PIC) + '" style="' + inp + ' font-size:10px;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; text-align:center;">' +
                '<button type="button" onclick="this.closest(\'tr\').remove()" title="Hapus baris" style="color:#dc2626; font-weight:900; font-size:13px; background:none; border:none; cursor:pointer;">×</button>' +
            '</td>';

        container.appendChild(tr);
    };

    window.onThicknessAttachmentChange = function (idx, inputEl) {
        const btn = document.getElementById('thk-att-btn-' + idx);
        if (!btn) return;
        if (inputEl.files && inputEl.files.length > 0) {
            const fname = inputEl.files[0].name;
            btn.textContent = '📎 ' + fname;
            btn.title = fname;
            btn.style.background = '#dbeafe';
            btn.style.borderColor = '#2563eb';
            btn.style.color = '#1e40af';
        } else {
            btn.textContent = '📎 Lampirkan';
            btn.title = '';
            btn.style.background = '#f8fafc';
            btn.style.borderColor = '#94a3b8';
            btn.style.color = '#1e293b';
        }
    };

    window.recalcThicknessRow = function (idx) {
        const minEl = document.getElementById('thk-min-' + idx);
        const maxEl = document.getElementById('thk-max-' + idx);
        const kepEl = document.getElementById('thk-keputusan-' + idx);
        if (!kepEl) return;

        const min = minEl && minEl.value !== '' ? parseFloat(minEl.value) : null;
        const max = maxEl && maxEl.value !== '' ? parseFloat(maxEl.value) : null;
        const vals = [];
        for (let p = 1; p <= 10; p++) {
            const el = document.querySelector('input[name="rows[' + idx + '][poin_' + p + ']"]');
            if (el && el.value !== '') vals.push(parseFloat(el.value));
        }

        if (vals.length === 0) {
            kepEl.value = '';
            kepEl.style.background = '#fff';
            kepEl.style.color = '#0f172a';
            return;
        }

        let isOk = true;
        vals.forEach(function (v) {
            if (min !== null && v < min) isOk = false;
            if (max !== null && v > max) isOk = false;
        });

        kepEl.value = isOk ? 'OK' : 'NG';
        kepEl.style.background = isOk ? '#ecfdf5' : '#fff1f2';
        kepEl.style.color = isOk ? '#047857' : '#be123c';
    };

    // --- POPUP SELECTOR CUSTOMER ID & NAMA PART ---
    window.openPartPopupSelector = function (rowIdx) {
        activePopupRowIdx = rowIdx;
        const modal = document.getElementById('thk-part-popup-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        const input = document.getElementById('thk-part-search-input');
        if (input) {
            input.value = '';
            setTimeout(function () { input.focus(); }, 60);
        }
        renderPartPopupRows(INITIAL_PARTS);
    };

    window.closePartPopupSelector = function () {
        const modal = document.getElementById('thk-part-popup-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        activePopupRowIdx = null;
    };

    window.debouncedSearchParts = function (q) {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            window.fetchPartsFromServer(q);
        }, 220);
    };

    window.fetchPartsFromServer = function (q) {
        const statusEl = document.getElementById('thk-part-popup-status');
        if (statusEl) statusEl.textContent = 'Mencari di database part...';
        const url = SEARCH_PARTS_URL + '?q=' + encodeURIComponent(q || '');
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                renderPartPopupRows(data.items || []);
            })
            .catch(function () {
                if (statusEl) statusEl.textContent = 'Gagal memuat data part.';
            });
    };

    function renderPartPopupRows(items) {
        const tbody = document.getElementById('thk-part-popup-tbody');
        const statusEl = document.getElementById('thk-part-popup-status');
        if (!tbody) return;
        tbody.innerHTML = '';

        if (!items || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada part yang cocok. Coba kata kunci lain.</td></tr>';
            if (statusEl) statusEl.textContent = '0 part ditemukan';
            return;
        }

        items.forEach(function (it) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-blue-50 cursor-pointer';
            const stdTxt = (it.std_min !== '' && it.std_min !== null)
                ? (it.std_max !== '' && it.std_max !== null ? (it.std_min + ' – ' + it.std_max + ' µm') : ('≥ ' + it.std_min + ' µm'))
                : (it.mikron_raw || '-');
            tr.innerHTML =
                '<td class="py-1.5 px-2.5 font-mono font-bold text-slate-800">' +
                    escapeHtml(it.id_cust || '-') +
                    (it.customer_name && it.customer_name !== it.id_cust ? '<div class="text-[9px] font-sans font-normal text-slate-500">' + escapeHtml(it.customer_name) + '</div>' : '') +
                '</td>' +
                '<td class="py-1.5 px-2.5">' +
                    '<div class="font-bold text-slate-900">' + escapeHtml(it.nama_part) + '</div>' +
                    (it.part_no ? '<div class="text-[9px] font-mono text-slate-500">' + escapeHtml(it.part_no) + '</div>' : '') +
                '</td>' +
                '<td class="py-1.5 px-2.5 text-slate-700">' + escapeHtml(it.specification || '-') + '</td>' +
                '<td class="py-1.5 px-2.5 text-center font-mono font-bold text-indigo-700">' + escapeHtml(stdTxt) + '</td>' +
                '<td class="py-1.5 px-2.5 text-right">' +
                    '<button type="button" class="px-2.5 py-1 rounded bg-slate-900 hover:bg-indigo-700 text-white text-[10px] font-bold">Pilih</button>' +
                '</td>';
            tr.addEventListener('click', function () {
                applySelectedPartToRow(it);
            });
            tbody.appendChild(tr);
        });

        if (statusEl) statusEl.textContent = 'Menampilkan ' + items.length + ' part dari database';
    }

    function applySelectedPartToRow(it) {
        if (activePopupRowIdx === null) return;
        const idx = activePopupRowIdx;
        const custEl = document.getElementById('thk-cust-' + idx);
        const partEl = document.getElementById('thk-part-' + idx);
        const partIdEl = document.getElementById('thk-part-id-' + idx);
        const specEl = document.getElementById('thk-spec-' + idx);
        const minEl = document.getElementById('thk-min-' + idx);
        const maxEl = document.getElementById('thk-max-' + idx);
        const lineEl = document.getElementById('thk-line-' + idx);

        if (custEl) custEl.value = it.id_cust || '';
        if (partEl) partEl.value = it.nama_part || '';
        if (partIdEl) partIdEl.value = it.part_id || '';
        if (specEl) specEl.value = it.specification || '';
        if (minEl) minEl.value = (it.std_min !== '' && it.std_min !== null && it.std_min !== undefined) ? it.std_min : '';
        if (maxEl) maxEl.value = (it.std_max !== '' && it.std_max !== null && it.std_max !== undefined) ? it.std_max : '';
        if (lineEl && !lineEl.value && it.line_code) lineEl.value = it.line_code;

        window.recalcThicknessRow(idx);
        window.closePartPopupSelector();
    }

    // Inisialisasi: jika sedang mode Edit dokumen draft, muat seluruh baris & titiknya; jika tidak, muat jadwal tanggal default
    if (EDITING_SHEET && Array.isArray(EDITING_SHEET.rows) && EDITING_SHEET.rows.length > 0) {
        const ptCnt = Math.max(2, Math.min(10, parseInt(EDITING_SHEET.point_count || 2, 10)));
        if (ptCnt > 2) {
            window.changeThicknessPointCount(ptCnt - 2);
        }
        window.syncThicknessDailyDate(EDITING_SHEET.report_date || DEFAULT_DATE);
        const container = document.getElementById('thk-daily-rows-container');
        if (container) container.innerHTML = '';
        thkRowSeq = 0;
        EDITING_SHEET.rows.forEach(function (r) {
            window.addThicknessDailyRow(r);
            window.recalcThicknessRow(thkRowSeq - 1);
        });
    } else {
        window.loadThicknessSchedulesForDate(DEFAULT_DATE);
    }
})();
</script>
@endsection
