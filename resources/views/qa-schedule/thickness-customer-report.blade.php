@extends('layouts.erp')

@section('title', 'Thickness Test Report — Request Customer (FES-PQA-0-009)')

@section('content')
@php
    $ed = $editingReport ?? null;
    $todayIso = now()->format('Y-m-d');
    $samplesData = is_array($ed['samples'] ?? null) && count($ed['samples']) > 0
        ? $ed['samples']
        : [
            ['sample_no' => '1', 'p1' => '', 'p2' => '', 'p3' => '', 'p4' => '', 'p5' => '', 'avg' => '', 'comment' => ''],
            ['sample_no' => '2', 'p1' => '', 'p2' => '', 'p3' => '', 'p4' => '', 'p5' => '', 'avg' => '', 'comment' => ''],
            ['sample_no' => '3', 'p1' => '', 'p2' => '', 'p3' => '', 'p4' => '', 'p5' => '', 'avg' => '', 'comment' => ''],
            ['sample_no' => '4', 'p1' => '', 'p2' => '', 'p3' => '', 'p4' => '', 'p5' => '', 'avg' => '', 'comment' => ''],
            ['sample_no' => '5', 'p1' => '', 'p2' => '', 'p3' => '', 'p4' => '', 'p5' => '', 'avg' => '', 'comment' => ''],
        ];
    $currentResult = strtoupper((string) ($ed['result'] ?? 'OK'));
    $defaultMethod = $ed['testing_method'] ?? 'Magnetic Induction / X-Ray Fluorescence (JIS H 8501)';
@endphp

<div class="space-y-4">
    {{-- HEADER HALAMAN --}}
    <div class="bg-white border-2 border-slate-900 rounded-lg p-3.5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 bg-slate-900 text-white font-mono text-[10px] font-bold tracking-wider">FES-PQA-0-009</span>
                <span class="text-[10px] font-bold uppercase tracking-widest text-slate-500">REQUEST CUSTOMER · DI LUAR SCHEDULE HARIAN</span>
            </div>
            <h1 class="text-base font-extrabold text-slate-900 mt-1">Thickness Test Report (Request Customer)</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Penomoran &amp; tanggal otomatis sistem · Pilih Part dari database <strong>project-epindo</strong> (Spesifikasi &amp; Standar otomatis) · Upload gambar sketsa drawing · Terkunci otomatis setelah approval.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('qa-schedule.index', ['tab' => 'thickness', 'sub' => 'schedule']) }}"
               style="background:#0f172a; color:#ffffff; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:800; text-decoration:none;">
                ← Kembali ke Tab Thickness
            </a>
            <a href="{{ route('qa-schedule.index', ['tab' => 'sst', 'sub' => 'schedule']) }}"
               style="background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:700; text-decoration:none;">
                ← Kembali ke SST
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
    @if(session('customer_thickness_id'))
        <div class="px-4 py-2.5 rounded-lg border-2 border-emerald-600 bg-emerald-50 text-emerald-950 text-xs font-semibold flex flex-wrap items-center justify-between gap-2">
            <span>Thickness Test Report (<strong>FES-PQA-0-009</strong>) tersimpan dan siap dicetak.</span>
            <a href="{{ route('qa-schedule.thickness-customer.print', session('customer_thickness_id')) }}" target="_blank"
               style="background:#047857; color:#ffffff; padding:5px 12px; border-radius:4px; font-size:11px; font-weight:800; text-decoration:none;">
                🖨️ Cetak Thickness Test Report (FES-PQA-0-009)
            </a>
        </div>
    @endif

    {{-- FORM PENGISIAN FES-PQA-0-009 (IDENTIK EXCEL) --}}
    <div class="bg-white border border-slate-400 rounded-lg p-4 space-y-3">
        @if($ed)
            <div class="px-3.5 py-2 rounded border-2 border-blue-600 bg-blue-50 text-blue-950 text-xs font-bold flex flex-wrap items-center justify-between gap-2">
                <span>✏️ Sedang mengedit dokumen <span class="font-mono">{{ $ed['report_no'] }}</span> (belum di-approve — dapat diperbarui sebelum dikunci).</span>
                <a href="{{ route('qa-schedule.thickness-customer.index') }}"
                   style="background:#fff; color:#1e3a8a; border:1px solid #93c5fd; padding:3px 10px; border-radius:4px; font-size:11px; font-weight:700; text-decoration:none;">
                    Batal Edit / Buat Baru
                </a>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] text-slate-600">
                Klik cell <strong>Customer</strong> untuk memilih Customer dari database <strong>project-epindo</strong>, lalu klik cell <strong>Part Name</strong> untuk memilih Part milik Customer tersebut (<strong>Part No</strong>, <strong>Specification</strong>, &amp; <strong>STD</strong> terisi otomatis).
            </span>
            <span class="font-mono text-xs font-extrabold text-slate-700">No. Otomatis: <span class="text-indigo-700">{{ $nextReportNo }}</span></span>
        </div>

        <form method="POST" action="{{ route('qa-schedule.thickness-customer.store') }}" enctype="multipart/form-data" id="ttr-customer-form" class="space-y-3 text-xs">
            @csrf
            <input type="hidden" name="report_id" value="{{ $ed['id'] ?? '' }}">
            <input type="hidden" name="inherited_sketch_report_id" id="ttr-inherited-sketch-id" value="">
            <input type="hidden" id="ttr-cus-id" value="">
            <input type="hidden" id="ttr-cus-code" value="">
            <input type="hidden" name="part_id" id="ttr-part-id" value="{{ $ed['part_id'] ?? '' }}">
            <input type="hidden" name="std_min" id="ttr-std-min" value="{{ $ed['std_min'] ?? '' }}">
            <input type="hidden" name="std_max" id="ttr-std-max" value="{{ $ed['std_max'] ?? '' }}">
            <input type="hidden" name="result" id="ttr-result-input" value="{{ $currentResult }}">

            <div class="overflow-x-auto">
                <div style="max-width:960px; margin:0 auto; border:2px solid #0f172a; background:#fff;">
                    {{-- KOP PERUSAHAAN (BARIS 1-4) --}}
                    <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
                        <colgroup>
                            <col style="width:16%;">
                            <col style="width:84%;">
                        </colgroup>
                        <tr>
                            <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:8px 6px; vertical-align:middle;">
                                <div style="font-size:18px; font-weight:900; letter-spacing:1.2px; color:#0f172a;">EPINDO</div>
                                <div style="font-size:10px; font-weight:800; color:#334155; border-top:1px solid #0f172a; margin-top:5px; padding-top:3px;">ISO 9001</div>
                            </td>
                            <td style="border-bottom:1px solid #0f172a; padding:6px 12px; vertical-align:middle;">
                                <div style="font-size:15px; font-weight:900; letter-spacing:0.5px; color:#0f172a;">PT. ELEKTROPLATING SUPERINDO</div>
                                <div style="font-size:10.5px; color:#1e293b; line-height:1.35;">
                                    Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang<br>
                                    Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040 · E-mail : pt-epindo@telkom.net
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" style="border-bottom:2px solid #0f172a; text-align:center; padding:6px; font-size:15px; font-weight:900; letter-spacing:1.5px; background:#f8fafc; color:#0f172a;">
                                THICKNESS TEST REPORT
                            </td>
                        </tr>
                    </table>

                    {{-- 1. DESCRIPTION (BARIS 6-12) --}}
                    <div style="background:#e2e8f0; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:900; font-size:11px; color:#0f172a;">
                        1. DESCRIPTION
                    </div>
                    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:11px;">
                        <colgroup>
                            <col style="width:14%;">
                            <col style="width:2%;">
                            <col style="width:36%;">
                            <col style="width:16%;">
                            <col style="width:2%;">
                            <col style="width:15%;">
                            <col style="width:15%;">
                        </colgroup>
                        <tr>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">Customer</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td style="border-bottom:1px solid #cbd5e1; border-right:1px solid #0f172a; padding:3px 5px;">
                                <div style="display:flex; gap:4px; align-items:center;">
                                    <input type="text" name="customer" id="ttr-customer" value="{{ $ed['customer'] ?? '' }}" readonly required onclick="openCustomerOnlyPopup()" placeholder="Klik untuk pilih Customer (project-epindo)..."
                                           style="width:100%; padding:3px 6px; border:1px solid #94a3b8; border-radius:2px; font-weight:700; font-size:11px; cursor:pointer; background:#f8fafc;">
                                    <button type="button" onclick="openCustomerOnlyPopup()" title="Pilih Customer dari database project-epindo"
                                            style="background:#1e3a8a; color:#ffffff; border:none; padding:4px 8px; border-radius:3px; font-size:10.5px; font-weight:800; cursor:pointer; flex-shrink:0;">🔍</button>
                                </div>
                            </td>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">No. Test Report</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td colspan="2" style="border-bottom:1px solid #cbd5e1; padding:3px 6px; font-family:monospace; font-weight:900; color:#1e3a8a; background:#f8fafc;">
                                {{ $nextReportNo }} <span style="font-size:9px; font-weight:600; color:#64748b;">(Auto Sistem)</span>
                            </td>
                        </tr>
                        <tr>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">Part Name</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td style="border-bottom:1px solid #cbd5e1; border-right:1px solid #0f172a; padding:3px 5px;">
                                <div style="display:flex; gap:4px; align-items:center;">
                                    <input type="text" name="part_name" id="ttr-part-name" value="{{ $ed['part_name'] ?? '' }}" readonly required onclick="openCustPartPopup()" placeholder="Klik untuk pilih Part milik Customer..."
                                           style="width:100%; padding:3px 6px; border:1px solid #94a3b8; border-radius:2px; font-weight:700; font-size:11px; cursor:pointer; background:#f8fafc;">
                                    <button type="button" onclick="openCustPartPopup()" title="Pilih Part milik Customer terpilih"
                                            style="background:#047857; color:#ffffff; border:none; padding:4px 8px; border-radius:3px; font-size:10.5px; font-weight:800; cursor:pointer; flex-shrink:0;">🔍</button>
                                </div>
                            </td>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">Received Date</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td colspan="2" style="border-bottom:1px solid #cbd5e1; padding:3px 5px;">
                                <input type="date" name="received_date" value="{{ $ed['received_date'] ?? $todayIso }}" required
                                       style="width:100%; padding:2px 5px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-weight:700; font-size:11px;">
                            </td>
                        </tr>
                        <tr>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">Part No</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td style="border-bottom:1px solid #cbd5e1; border-right:1px solid #0f172a; padding:3px 5px;">
                                <input type="text" name="part_no" id="ttr-part-no" value="{{ $ed['part_no'] ?? '' }}" placeholder="No. Part..."
                                       style="width:100%; padding:3px 5px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-size:11px;">
                            </td>
                            <td style="border-bottom:1px solid #0f172a; padding:4px 6px; font-weight:700;">Testing Date</td>
                            <td style="border-bottom:1px solid #0f172a; text-align:center; font-weight:700;">:</td>
                            <td colspan="2" style="border-bottom:1px solid #0f172a; padding:3px 5px;">
                                <input type="date" name="testing_date" value="{{ $ed['testing_date'] ?? $todayIso }}" required
                                       style="width:100%; padding:2px 5px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-weight:700; font-size:11px;">
                            </td>
                        </tr>
                        <tr>
                            <td style="border-bottom:1px solid #cbd5e1; padding:4px 6px; font-weight:700;">Prod.No.</td>
                            <td style="border-bottom:1px solid #cbd5e1; text-align:center; font-weight:700;">:</td>
                            <td style="border-bottom:1px solid #cbd5e1; border-right:1px solid #0f172a; padding:3px 5px;">
                                <input type="text" name="prod_no" value="{{ $ed['prod_no'] ?? '' }}" placeholder="Lot / Prod. No..."
                                       style="width:100%; padding:3px 5px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-size:11px;">
                            </td>
                            <td colspan="2" style="border-bottom:1px solid #0f172a; border-right:1px solid #0f172a; text-align:center; font-weight:800; background:#f8fafc; padding:3px;">
                                Approved by
                            </td>
                            <td colspan="2" style="border-bottom:1px solid #0f172a; text-align:center; font-weight:800; background:#f8fafc; padding:3px;">
                                Tested by
                            </td>
                        </tr>
                        <tr>
                            <td style="border-bottom:1px solid #0f172a; padding:4px 6px; font-weight:700;">Specification</td>
                            <td style="border-bottom:1px solid #0f172a; text-align:center; font-weight:700;">:</td>
                            <td style="border-bottom:1px solid #0f172a; border-right:1px solid #0f172a; padding:3px 5px;">
                                <input type="text" name="specification" id="ttr-spec" value="{{ $ed['specification'] ?? '' }}" placeholder="Otomatis dari Spesifikasi Baru project-epindo..."
                                       style="width:100%; padding:3px 5px; border:1px solid #cbd5e1; border-radius:2px; font-weight:700; font-size:11px; color:#0f172a;">
                            </td>
                            <td colspan="2" style="border-bottom:1px solid #0f172a; border-right:1px solid #0f172a; text-align:center; height:42px; vertical-align:middle; font-size:10px; color:#64748b;">
                                {{ !empty($ed['approved_by']) ? $ed['approved_by'].' ('.$ed['approved_at'].')' : '(Menunggu Approval)' }}
                            </td>
                            <td colspan="2" style="border-bottom:1px solid #0f172a; text-align:center; height:42px; vertical-align:middle; font-size:10.5px; font-weight:700; color:#0f172a;">
                                {{ $ed['tested_by'] ?? auth()->user()?->name }}
                            </td>
                        </tr>
                    </table>

                    {{-- 2. SAMPLE TEST (BARIS 13-20) --}}
                    <div style="background:#e2e8f0; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:900; font-size:11px; color:#0f172a; display:flex; justify-content:space-between; align-items:center;">
                        <span>2. SAMPLE TEST</span>
                        <button type="button" onclick="addTtrSampleRow()"
                                style="background:#0f172a; color:#ffffff; border:none; padding:2px 8px; border-radius:3px; font-size:10px; font-weight:700; cursor:pointer;">
                            + Tambah Sample
                        </button>
                    </div>
                    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:11px;">
                        <colgroup>
                            <col style="width:10%;">
                            <col style="width:9%;">
                            <col style="width:9%;">
                            <col style="width:9%;">
                            <col style="width:9%;">
                            <col style="width:9%;">
                            <col style="width:11%;">
                            <col style="width:34%;">
                        </colgroup>
                        <thead>
                            <tr style="background:#f1f5f9; text-align:center; font-weight:800;">
                                <th rowspan="2" style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:4px;">Sample No.</th>
                                <th colspan="5" style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:3px;">Test Result (µm)</th>
                                <th rowspan="2" style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:4px;">Average (µm)</th>
                                <th rowspan="2" style="border-bottom:1px solid #0f172a; padding:4px;">COMMENTS</th>
                            </tr>
                            <tr style="background:#f8fafc; text-align:center; font-weight:800; font-size:10px;">
                                <th style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">1</th>
                                <th style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">2</th>
                                <th style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">3</th>
                                <th style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">4</th>
                                <th style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">5</th>
                            </tr>
                        </thead>
                        <tbody id="ttr-samples-tbody">
                            @foreach($samplesData as $sIdx => $sr)
                                <tr data-ttr-sample="{{ $sIdx }}">
                                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">
                                        <input type="text" name="samples[{{ $sIdx }}][sample_no]" value="{{ $sr['sample_no'] ?? ($sIdx + 1) }}"
                                               style="width:100%; text-align:center; font-family:monospace; font-weight:700; border:1px solid #e2e8f0; padding:2px;">
                                    </td>
                                    @for($k = 1; $k <= 5; $k++)
                                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">
                                            <input type="number" step="any" name="samples[{{ $sIdx }}][p{{ $k }}]" value="{{ $sr['p'.$k] ?? '' }}" oninput="recalcTtrSamples()"
                                                   style="width:100%; text-align:center; font-family:monospace; border:1px solid #cbd5e1; border-radius:2px; padding:2px;">
                                        </td>
                                    @endfor
                                    <td id="ttr-avg-{{ $sIdx }}" style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; font-family:monospace; font-weight:800; background:#f8fafc;">
                                        {{ $sr['avg'] ?? '-' }}
                                    </td>
                                    <td style="border-bottom:1px solid #0f172a; padding:2px;">
                                        <input type="text" name="samples[{{ $sIdx }}][comment]" value="{{ $sr['comment'] ?? '' }}" placeholder="Komentar..."
                                               style="width:100%; border:1px solid #cbd5e1; border-radius:2px; padding:2px 4px; font-size:10.5px;">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    {{-- BAGIAN 3 (KIRI: SKETCH) & BAGIAN 4-6 (KANAN: STD, RESULT, CUSTOMER COMMENT) --}}
                    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:11px;">
                        <colgroup>
                            <col style="width:52%;">
                            <col style="width:48%;">
                        </colgroup>
                        <tr>
                            {{-- KIRI: 3. THICKNESS MEASURING POINTS --}}
                            <td style="border-right:1px solid #0f172a; vertical-align:top; padding:0;">
                                <div style="background:#e2e8f0; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:900;">
                                    3. THICKNESS MEASURING POINTS
                                </div>
                                <div style="background:#f8fafc; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:700; text-align:center; font-size:10.5px;">
                                    Sketch And Testing Methode
                                </div>
                                <div style="padding:10px; text-align:center;">
                                    <div id="ttr-sketch-preview-box" style="min-height:190px; border:1px dashed #94a3b8; border-radius:4px; background:#f8fafc; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:8px; margin-bottom:8px;">
                                        @if(!empty($ed['sketch_path']))
                                            <img id="ttr-sketch-img" src="{{ route('qa-schedule.thickness-customer.sketch', $ed['id']) }}" alt="Sketsa Drawing" style="max-height:185px; max-width:100%; object-fit:contain;">
                                            <span id="ttr-sketch-placeholder" style="display:none;"></span>
                                        @else
                                            <img id="ttr-sketch-img" src="" alt="Sketsa Drawing" style="display:none; max-height:185px; max-width:100%; object-fit:contain;">
                                            <span id="ttr-sketch-placeholder" style="color:#64748b; font-size:11px;">Belum ada gambar sketsa drawing diunggah</span>
                                        @endif
                                    </div>
                                    <input type="file" name="sketch_image" id="ttr-sketch-input" accept=".jpg,.jpeg,.png,.webp" onchange="previewTtrSketch(this)" style="display:none;">
                                    <button type="button" onclick="document.getElementById('ttr-sketch-input').click()"
                                            style="background:#1d4ed8; color:#ffffff; border:1px solid #1e40af; padding:5px 12px; border-radius:4px; font-size:11px; font-weight:800; cursor:pointer;">
                                        📷 Upload Gambar Sketsa Drawing
                                    </button>
                                    <div id="ttr-sketch-filename" style="font-size:10px; color:#475569; margin-top:4px; font-family:monospace;">
                                        {{ !empty($ed['sketch_name']) ? 'File: '.$ed['sketch_name'] : 'Format: JPG / PNG / WEBP (maks 8 MB)' }}
                                    </div>
                                    <div style="margin-top:8px; text-align:left;">
                                        <label style="display:block; font-size:10px; font-weight:700; color:#334155; margin-bottom:2px;">Testing Methode / Alat Ukur:</label>
                                        <input type="text" name="testing_method" list="ttr-qa-instruments-datalist" value="{{ $defaultMethod }}"
                                               style="width:100%; padding:3px 6px; border:1px solid #cbd5e1; border-radius:2px; font-size:10.5px;">
                                        <datalist id="ttr-qa-instruments-datalist">
                                            <option value="Magnetic Induction / X-Ray Fluorescence (JIS H 8501)"></option>
                                            @foreach($thicknessInstruments as $ti)
                                                <option value="{{ $ti->code }} · {{ $ti->name }}{{ $ti->brand ? ' ('.$ti->brand.')' : '' }}"></option>
                                            @endforeach
                                        </datalist>
                                    </div>
                                </div>
                            </td>

                            {{-- KANAN: 4. STD, 5. RESULT, 6. CUSTOMER COMMENT --}}
                            <td style="vertical-align:top; padding:0;">
                                {{-- 4. STD --}}
                                <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
                                    <colgroup>
                                        <col style="width:34%;">
                                        <col style="width:66%;">
                                    </colgroup>
                                    <tr>
                                        <td style="background:#e2e8f0; border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:8px; font-weight:900; text-align:center;">
                                            4. STD
                                        </td>
                                        <td style="border-bottom:1px solid #0f172a; padding:6px;">
                                            <input type="text" name="std_text" id="ttr-std-text" value="{{ $ed['std_text'] ?? '' }}" placeholder="mis. Min 8 µm atau 10 - 25 µm"
                                                   style="width:100%; padding:4px 6px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-weight:800; font-size:12px; text-align:center;">
                                        </td>
                                    </tr>
                                </table>

                                {{-- 5. RESULT --}}
                                <div style="background:#e2e8f0; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:900;">
                                    5. RESULT
                                </div>
                                <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
                                    <tr>
                                        <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:8px; text-align:center;">
                                            <button type="button" id="ttr-btn-ok" onclick="setTtrResult('OK')"
                                                    style="width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; {{ $currentResult === 'OK' ? 'background:#047857; color:#ffffff; border:2px solid #065f46;' : 'background:#f8fafc; color:#475569; border:1px solid #cbd5e1;' }}">
                                                OK
                                            </button>
                                        </td>
                                        <td style="border-bottom:1px solid #0f172a; padding:8px; text-align:center;">
                                            <button type="button" id="ttr-btn-ng" onclick="setTtrResult('NG')"
                                                    style="width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; {{ $currentResult === 'NG' ? 'background:#be123c; color:#ffffff; border:2px solid #9f1239;' : 'background:#f8fafc; color:#475569; border:1px solid #cbd5e1;' }}">
                                                NG
                                            </button>
                                        </td>
                                    </tr>
                                </table>

                                {{-- 6. CUSTOMER COMMENT --}}
                                <div style="background:#e2e8f0; border-bottom:1px solid #0f172a; padding:3px 8px; font-weight:900;">
                                    6. CUSTOMER COMMENT
                                </div>
                                <div style="padding:8px;">
                                    <textarea name="customer_comment" rows="7" placeholder="Catatan / komentar customer..."
                                              style="width:100%; padding:6px; border:1px solid #cbd5e1; border-radius:3px; font-size:11px; resize:vertical;">{{ $ed['customer_comment'] ?? '' }}</textarea>
                                </div>
                            </td>
                        </tr>
                    </table>

                    {{-- FOOTER FES-PQA-0-009 --}}
                    <div style="display:flex; justify-content:space-between; align-items:center; padding:5px 10px; background:#f8fafc; border-top:1px solid #0f172a; font-size:10.5px; font-weight:800; color:#334155;">
                        <span style="font-family:monospace;">FES-PQA-0-009</span>
                        <span>PT. Elektroplating Superindo</span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 max-w-[960px] mx-auto">
                <button type="submit"
                        style="background:#047857; color:#ffffff; border:1px solid #065f46; padding:7px 18px; border-radius:5px; font-size:12px; font-weight:800; cursor:pointer;">
                    {{ $ed ? 'Simpan Perubahan Report (FES-PQA-0-009)' : 'Simpan Thickness Test Report (FES-PQA-0-009)' }}
                </button>
            </div>
        </form>
    </div>

    {{-- LIST ARSIP THICKNESS TEST REPORT REQUEST CUSTOMER + FILTER --}}
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="px-3.5 py-2.5 bg-slate-900 text-white text-xs font-extrabold flex flex-wrap items-center justify-between gap-2">
            <span>Daftar Thickness Test Report Request Customer (FES-PQA-0-009) — {{ count($reports) }} dokumen</span>
            <span class="text-[10px] font-mono text-slate-300">Filter: Customer · Tanggal · Nama Part</span>
        </div>

        {{-- FILTER BAR --}}
        <form method="GET" action="{{ route('qa-schedule.thickness-customer.index') }}" class="p-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-end gap-2 text-xs">
            <div class="flex-1 min-w-[180px]">
                <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Filter Customer</label>
                <input type="text" name="customer" value="{{ $filters['customer'] ?? '' }}" placeholder="Kode / Nama Customer..."
                       class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white text-xs">
            </div>
            <div class="min-w-[150px]">
                <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Filter Tanggal</label>
                <input type="date" name="date" value="{{ $filters['date'] ?? '' }}"
                       class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white font-mono text-xs">
            </div>
            <div class="flex-1 min-w-[180px]">
                <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Filter Nama Part</label>
                <input type="text" name="part_name" value="{{ $filters['part_name'] ?? '' }}" placeholder="Nama Part / Part No..."
                       class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white text-xs">
            </div>
            <div class="flex items-center gap-1.5">
                <button type="submit" style="background:#1d4ed8; color:#ffffff; border:1px solid #1e40af; padding:6px 14px; border-radius:4px; font-size:11px; font-weight:800; cursor:pointer;">
                    🔍 Filter
                </button>
                <a href="{{ route('qa-schedule.thickness-customer.index') }}"
                   style="background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; padding:6px 12px; border-radius:4px; font-size:11px; font-weight:700; text-decoration:none;">
                    Reset
                </a>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-slate-100 border-b border-slate-300 text-slate-700">
                        <th class="py-2 px-2.5">No. Test Report</th>
                        <th class="py-2 px-2.5">Tanggal Uji</th>
                        <th class="py-2 px-2.5">Customer</th>
                        <th class="py-2 px-2.5">Nama Part &amp; Part No</th>
                        <th class="py-2 px-2.5">Specification &amp; STD</th>
                        <th class="py-2 px-2.5 text-center">Result</th>
                        <th class="py-2 px-2.5 text-center">Status &amp; Kunci</th>
                        <th class="py-2 px-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($reports as $rep)
                        @php $locked = !empty($rep['is_locked']); @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="py-1.5 px-2.5 font-mono font-bold text-slate-900">{{ $rep['report_no'] ?? $rep['id'] }}</td>
                            <td class="py-1.5 px-2.5 font-mono whitespace-nowrap">{{ $rep['testing_date'] ?? '-' }}</td>
                            <td class="py-1.5 px-2.5 font-bold text-slate-800">{{ $rep['customer'] ?? '-' }}</td>
                            <td class="py-1.5 px-2.5">
                                <div class="font-bold text-slate-900">{{ $rep['part_name'] ?? '-' }}</div>
                                @if(!empty($rep['part_no']))
                                    <div class="text-[9.5px] font-mono text-slate-500">{{ $rep['part_no'] }}</div>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5">
                                <div>{{ $rep['specification'] ?: '-' }}</div>
                                @if(!empty($rep['std_text']))
                                    <div class="text-[9.5px] font-mono font-bold text-indigo-700">STD: {{ $rep['std_text'] }}</div>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-center font-mono">
                                <span style="padding:2px 8px; border-radius:4px; font-weight:800; font-size:10px; {{ ($rep['result'] ?? 'OK') === 'NG' ? 'background:#ffe4e6; color:#be123c;' : 'background:#dcfce7; color:#047857;' }}">
                                    {{ $rep['result'] ?? 'OK' }}
                                </span>
                            </td>
                            <td class="py-1.5 px-2.5 text-center text-[10px]">
                                @if($locked)
                                    <span style="padding:2px 7px; border-radius:4px; font-weight:800; background:#0f172a; color:#ffffff;">🔒 TERKUNCI</span>
                                    <div class="text-[9px] text-slate-500 mt-0.5">{{ $rep['approved_by'] ?? '' }}</div>
                                @else
                                    <span style="padding:2px 7px; border-radius:4px; font-weight:700; background:#fef3c7; color:#92400e;">DRAFT</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                @if(! $locked)
                                    <a href="{{ route('qa-schedule.thickness-customer.index', ['edit' => $rep['id']]) }}"
                                       style="display:inline-block; padding:3px 8px; border-radius:4px; background:#eff6ff; color:#1d4ed8; border:1px solid #93c5fd; font-size:10px; font-weight:700; text-decoration:none; margin-right:3px;">
                                        ✏️ Edit
                                    </a>
                                @endif
                                <a href="{{ route('qa-schedule.thickness-customer.print', $rep['id']) }}" target="_blank"
                                   style="display:inline-block; padding:3px 8px; border-radius:4px; background:#047857; color:#ffffff; font-size:10px; font-weight:700; text-decoration:none;">
                                    🖨️ Cetak
                                </a>
                                @if(! $locked && !empty($canApproveQa))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-customer.approve', $rep['id']) }}" class="inline ml-1">
                                        @csrf
                                        <button type="submit" style="padding:3px 8px; border-radius:4px; background:#0f172a; color:#ffffff; border:none; font-size:10px; font-weight:700; cursor:pointer;">✓ Approve</button>
                                    </form>
                                @elseif($locked && !empty($isSuperAdmin))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-customer.unlock', $rep['id']) }}" class="inline ml-1">
                                        @csrf
                                        <button type="submit" onclick="return confirm('Buka kunci dokumen {{ $rep['report_no'] }} untuk revisi?')"
                                                style="padding:3px 8px; border-radius:4px; background:#dc2626; color:#ffffff; border:none; font-size:10px; font-weight:700; cursor:pointer;">🔓 Unlock</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-slate-400">Belum ada Thickness Test Report request customer sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL 1: POPUP SELECTOR CUSTOMER (DATABASE PROJECT-EPINDO) --}}
<div id="ttr-customer-popup-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-3xl w-full shadow-2xl border-2 border-slate-800 overflow-hidden flex flex-col max-h-[82vh]">
        <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold">1. Pilih Customer (Database project-epindo)</h3>
                <p class="text-[11px] text-slate-300">Pilih customer terlebih dahulu, lalu pilih Part Name milik customer tersebut.</p>
            </div>
            <button type="button" onclick="closeCustomerOnlyPopup()" class="w-7 h-7 rounded bg-slate-700 hover:bg-slate-600 text-white font-bold">×</button>
        </div>
        <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
            <input type="text" id="ttr-customer-search-input" placeholder="Ketik Kode Customer (mis. AIS, SPI) atau Nama Customer..."
                   oninput="debouncedTtrCustomerSearch(this.value)"
                   class="flex-1 min-w-[240px] px-3 py-2 border border-slate-300 rounded text-xs font-semibold bg-white">
            <button type="button" onclick="fetchTtrCustomers(document.getElementById('ttr-customer-search-input').value)"
                    style="background:#1d4ed8; color:#ffffff; border:none; padding:7px 14px; border-radius:4px; font-size:12px; font-weight:700; cursor:pointer;">
                🔍 Cari
            </button>
        </div>
        <div class="overflow-y-auto flex-1">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-slate-100 border-b border-slate-300 text-slate-700">
                    <tr>
                        <th class="py-2 px-3 w-28">Kode Cust.</th>
                        <th class="py-2 px-3">Nama Customer</th>
                        <th class="py-2 px-3 text-right w-24">Pilih</th>
                    </tr>
                </thead>
                <tbody id="ttr-customer-popup-tbody" class="divide-y divide-slate-200"></tbody>
            </table>
        </div>
        <div class="px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500">
            <span id="ttr-customer-popup-status">Memuat daftar customer...</span>
            <button type="button" onclick="closeCustomerOnlyPopup()" class="px-3 py-1 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold">Tutup</button>
        </div>
    </div>
</div>

{{-- MODAL 2: POPUP SELECTOR PART NAME (TERFILTER CUSTOMER TERPILIH) --}}
<div id="ttr-part-popup-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-4xl w-full shadow-2xl border-2 border-slate-800 overflow-hidden flex flex-col max-h-[85vh]">
        <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold">2. Pilih Part Name — <span id="ttr-part-modal-cust-label" class="text-amber-300">Semua Customer</span></h3>
                <p class="text-[11px] text-slate-300">Memilih part otomatis mengisi <strong>Part Name</strong>, <strong>Part No</strong>, <strong>Specification</strong> (<code>spec_baru</code>), &amp; <strong>4. STD</strong>.</p>
            </div>
            <button type="button" onclick="closeCustPartPopup()" class="w-7 h-7 rounded bg-slate-700 hover:bg-slate-600 text-white font-bold">×</button>
        </div>
        <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2">
            <input type="text" id="ttr-part-search-input" placeholder="Cari Nama Part, Part No, atau Spesifikasi milik customer ini..."
                   oninput="debouncedTtrSearch(this.value)"
                   class="flex-1 min-w-[240px] px-3 py-2 border border-slate-300 rounded text-xs font-semibold bg-white">
            <button type="button" onclick="fetchTtrParts(document.getElementById('ttr-part-search-input').value)"
                    style="background:#047857; color:#ffffff; border:none; padding:7px 14px; border-radius:4px; font-size:12px; font-weight:700; cursor:pointer;">
                🔍 Cari Part
            </button>
        </div>
        <div class="overflow-y-auto flex-1">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-slate-100 border-b border-slate-300 text-slate-700">
                    <tr>
                        <th class="py-2 px-2.5">Customer</th>
                        <th class="py-2 px-2.5">Part Name &amp; Part No</th>
                        <th class="py-2 px-2.5">Spesifikasi Baru</th>
                        <th class="py-2 px-2.5 text-center">STD Mikron</th>
                        <th class="py-2 px-2.5 text-right">Pilih</th>
                    </tr>
                </thead>
                <tbody id="ttr-part-popup-tbody" class="divide-y divide-slate-200"></tbody>
            </table>
        </div>
        <div class="px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500">
            <span id="ttr-part-popup-status">Memuat daftar part...</span>
            <button type="button" onclick="closeCustPartPopup()" class="px-3 py-1 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold">Tutup</button>
        </div>
    </div>
</div>

<script>
(function () {
    const INITIAL_CUSTOMERS = @json($initialCustomers ?? []);
    const INITIAL_PARTS = @json($initialParts ?? []);
    const SEARCH_CUSTOMERS_URL = @json(route('qa-schedule.thickness-daily.search-customers'));
    const SEARCH_URL = @json(route('qa-schedule.thickness-daily.search-parts'));
    const LATEST_SKETCH_URL = @json(route('qa-schedule.thickness-customer.latest-sketch'));
    let sampleSeq = {{ count($samplesData) }};
    let searchTimer = null;
    let custSearchTimer = null;

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    window.setTtrResult = function (val) {
        const inp = document.getElementById('ttr-result-input');
        const btnOk = document.getElementById('ttr-btn-ok');
        const btnNg = document.getElementById('ttr-btn-ng');
        if (inp) inp.value = val;
        if (btnOk) {
            btnOk.setAttribute('style', val === 'OK'
                ? 'width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; background:#047857; color:#ffffff; border:2px solid #065f46;'
                : 'width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; background:#f8fafc; color:#475569; border:1px solid #cbd5e1;');
        }
        if (btnNg) {
            btnNg.setAttribute('style', val === 'NG'
                ? 'width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; background:#be123c; color:#ffffff; border:2px solid #9f1239;'
                : 'width:100%; padding:8px; border-radius:4px; font-size:14px; font-weight:900; cursor:pointer; background:#f8fafc; color:#475569; border:1px solid #cbd5e1;');
        }
    };

    window.recalcTtrSamples = function () {
        const minVal = document.getElementById('ttr-std-min')?.value;
        const maxVal = document.getElementById('ttr-std-max')?.value;
        const min = minVal !== '' && minVal !== undefined ? parseFloat(minVal) : null;
        const max = maxVal !== '' && maxVal !== undefined ? parseFloat(maxVal) : null;

        let anyFilled = false;
        let anyNg = false;

        document.querySelectorAll('#ttr-samples-tbody tr[data-ttr-sample]').forEach(function (tr) {
            const idx = tr.getAttribute('data-ttr-sample');
            const vals = [];
            for (let k = 1; k <= 5; k++) {
                const el = tr.querySelector('input[name="samples[' + idx + '][p' + k + ']"]');
                if (el && el.value !== '') {
                    const num = parseFloat(el.value);
                    vals.push(num);
                    anyFilled = true;
                    if (min !== null && num < min) anyNg = true;
                    if (max !== null && num > max) anyNg = true;
                }
            }
            const avgCell = document.getElementById('ttr-avg-' + idx);
            if (avgCell) {
                if (vals.length > 0) {
                    const avg = vals.reduce(function (a, b) { return a + b; }, 0) / vals.length;
                    avgCell.textContent = (Math.round(avg * 100) / 100).toFixed(2);
                } else {
                    avgCell.textContent = '-';
                }
            }
        });

        if (anyFilled) {
            window.setTtrResult(anyNg ? 'NG' : 'OK');
        }
    };

    window.addTtrSampleRow = function () {
        const tbody = document.getElementById('ttr-samples-tbody');
        if (!tbody) return;
        const idx = sampleSeq++;
        const tr = document.createElement('tr');
        tr.setAttribute('data-ttr-sample', String(idx));
        let pts = '';
        for (let k = 1; k <= 5; k++) {
            pts += '<td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="samples[' + idx + '][p' + k + ']" oninput="recalcTtrSamples()" style="width:100%; text-align:center; font-family:monospace; border:1px solid #cbd5e1; border-radius:2px; padding:2px;"></td>';
        }
        tr.innerHTML =
            '<td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="samples[' + idx + '][sample_no]" value="' + (idx + 1) + '" style="width:100%; text-align:center; font-family:monospace; font-weight:700; border:1px solid #e2e8f0; padding:2px;">' +
            '</td>' + pts +
            '<td id="ttr-avg-' + idx + '" style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; font-family:monospace; font-weight:800; background:#f8fafc;">-</td>' +
            '<td style="border-bottom:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="samples[' + idx + '][comment]" placeholder="Komentar..." style="width:100%; border:1px solid #cbd5e1; border-radius:2px; padding:2px 4px; font-size:10.5px;">' +
            '</td>';
        tbody.appendChild(tr);
    };

    window.previewTtrSketch = function (input) {
        const img = document.getElementById('ttr-sketch-img');
        const ph = document.getElementById('ttr-sketch-placeholder');
        const fn = document.getElementById('ttr-sketch-filename');
        const inh = document.getElementById('ttr-inherited-sketch-id');
        if (input.files && input.files[0]) {
            const file = input.files[0];
            if (inh) inh.value = '';
            if (fn) {
                fn.textContent = 'File baru dipilih: ' + file.name;
                fn.style.color = '#1d4ed8';
            }
            const reader = new FileReader();
            reader.onload = function (e) {
                if (img) {
                    img.src = e.target.result;
                    img.style.display = 'block';
                }
                if (ph) ph.style.display = 'none';
            };
            reader.readAsDataURL(file);
        }
    };

    function loadDefaultSketchForSelectedPart(partId, partNo, partName) {
        const fileInp = document.getElementById('ttr-sketch-input');
        // Jangan timpa jika user sudah mengunggah gambar baru di sesi ini
        if (fileInp && fileInp.files && fileInp.files.length > 0) return;

        const params = new URLSearchParams();
        if (partId) params.set('part_id', partId);
        if (partNo) params.set('part_no', partNo);
        if (partName) params.set('part_name', partName);

        fetch(LATEST_SKETCH_URL + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                const img = document.getElementById('ttr-sketch-img');
                const ph = document.getElementById('ttr-sketch-placeholder');
                const fn = document.getElementById('ttr-sketch-filename');
                const inh = document.getElementById('ttr-inherited-sketch-id');
                if (d && d.found && d.sketch_url) {
                    if (inh) inh.value = d.report_id || '';
                    if (img) {
                        img.src = d.sketch_url + '?t=' + Date.now();
                        img.style.display = 'block';
                    }
                    if (ph) ph.style.display = 'none';
                    if (fn) {
                        fn.textContent = '✓ Default gambar dari ' + (d.report_no || 'report sebelumnya') + ' (' + (d.sketch_name || 'Sketsa') + ') · Klik Upload untuk mengganti';
                        fn.style.color = '#047857';
                    }
                } else {
                    if (inh) inh.value = '';
                    if (img) {
                        img.src = '';
                        img.style.display = 'none';
                    }
                    if (ph) ph.style.display = 'inline';
                    if (fn) {
                        fn.textContent = 'Format: JPG / PNG / WEBP (maks 8 MB)';
                        fn.style.color = '#475569';
                    }
                }
            })
            .catch(function () {});
    }

    // --- POPUP 1: SELECTOR CUSTOMER ---
    window.openCustomerOnlyPopup = function () {
        const modal = document.getElementById('ttr-customer-popup-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        const inp = document.getElementById('ttr-customer-search-input');
        if (inp) {
            inp.value = '';
            setTimeout(function () { inp.focus(); }, 60);
        }
        renderTtrCustomers(INITIAL_CUSTOMERS);
    };

    window.closeCustomerOnlyPopup = function () {
        const modal = document.getElementById('ttr-customer-popup-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    window.debouncedTtrCustomerSearch = function (q) {
        clearTimeout(custSearchTimer);
        custSearchTimer = setTimeout(function () {
            window.fetchTtrCustomers(q);
        }, 200);
    };

    window.fetchTtrCustomers = function (q) {
        const st = document.getElementById('ttr-customer-popup-status');
        if (st) st.textContent = 'Mencari customer di project-epindo...';
        fetch(SEARCH_CUSTOMERS_URL + '?q=' + encodeURIComponent(q || ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { renderTtrCustomers(d.items || []); })
            .catch(function () { if (st) st.textContent = 'Gagal memuat data customer.'; });
    };

    function renderTtrCustomers(items) {
        const tbody = document.getElementById('ttr-customer-popup-tbody');
        const st = document.getElementById('ttr-customer-popup-status');
        if (!tbody) return;
        tbody.innerHTML = '';
        if (!items || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="3" class="py-6 text-center text-slate-400">Tidak ada customer yang cocok.</td></tr>';
            if (st) st.textContent = '0 customer ditemukan';
            return;
        }
        items.forEach(function (c) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-blue-50 cursor-pointer';
            tr.innerHTML =
                '<td class="py-1.5 px-3 font-mono font-bold text-indigo-800">' + esc(c.cus_code || '-') + '</td>' +
                '<td class="py-1.5 px-3 font-bold text-slate-900">' + esc(c.cus_name || c.display) + '</td>' +
                '<td class="py-1.5 px-3 text-right"><button type="button" style="background:#1e3a8a; color:#fff; border:none; padding:3px 10px; border-radius:4px; font-size:10px; font-weight:700; cursor:pointer;">Pilih</button></td>';
            tr.addEventListener('click', function () {
                document.getElementById('ttr-cus-id').value = c.cus_id || '';
                document.getElementById('ttr-cus-code').value = c.cus_code || '';
                document.getElementById('ttr-customer').value = c.display || c.cus_name || c.cus_code || '';
                // Reset part saat customer berganti
                document.getElementById('ttr-part-id').value = '';
                document.getElementById('ttr-part-name').value = '';
                document.getElementById('ttr-part-no').value = '';
                document.getElementById('ttr-spec').value = '';
                document.getElementById('ttr-std-min').value = '';
                document.getElementById('ttr-std-max').value = '';
                document.getElementById('ttr-std-text').value = '';
                window.closeCustomerOnlyPopup();
                // Langsung buka popup Part Name yang sudah terfilter untuk customer ini
                window.openCustPartPopup();
            });
            tbody.appendChild(tr);
        });
        if (st) st.textContent = 'Menampilkan ' + items.length + ' customer dari database project-epindo';
    }

    // --- POPUP 2: SELECTOR PART NAME (FILTERED BY SELECTED CUSTOMER) ---
    window.openCustPartPopup = function () {
        const cusVal = (document.getElementById('ttr-customer')?.value || '').trim();
        if (!cusVal) {
            window.openCustomerOnlyPopup();
            return;
        }
        const modal = document.getElementById('ttr-part-popup-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        const lbl = document.getElementById('ttr-part-modal-cust-label');
        if (lbl) lbl.textContent = cusVal;
        const inp = document.getElementById('ttr-part-search-input');
        if (inp) {
            inp.value = '';
            setTimeout(function () { inp.focus(); }, 60);
        }
        window.fetchTtrParts('');
    };

    window.closeCustPartPopup = function () {
        const modal = document.getElementById('ttr-part-popup-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    window.debouncedTtrSearch = function (q) {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            window.fetchTtrParts(q);
        }, 220);
    };

    window.fetchTtrParts = function (q) {
        const st = document.getElementById('ttr-part-popup-status');
        if (st) st.textContent = 'Mencari part milik customer di project-epindo...';
        const cusId = (document.getElementById('ttr-cus-id')?.value || '').trim();
        const cusCode = (document.getElementById('ttr-cus-code')?.value || '').trim();
        const params = new URLSearchParams();
        if (q) params.set('q', q);
        if (cusId) params.set('cus_id', cusId);
        else if (cusCode) params.set('cus_code', cusCode);
        fetch(SEARCH_URL + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { renderTtrParts(d.items || []); })
            .catch(function () { if (st) st.textContent = 'Gagal memuat data part.'; });
    };

    function renderTtrParts(items) {
        const tbody = document.getElementById('ttr-part-popup-tbody');
        const st = document.getElementById('ttr-part-popup-status');
        if (!tbody) return;
        tbody.innerHTML = '';
        if (!items || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada part yang cocok.</td></tr>';
            if (st) st.textContent = '0 part ditemukan';
            return;
        }
        items.forEach(function (it) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-blue-50 cursor-pointer';
            const stdTxt = (it.std_min !== '' && it.std_min !== null)
                ? (it.std_max !== '' && it.std_max !== null ? (it.std_min + ' - ' + it.std_max + ' µm') : ('Min ' + it.std_min + ' µm'))
                : (it.mikron_raw || '-');
            tr.innerHTML =
                '<td class="py-1.5 px-2.5 font-mono font-bold text-slate-800">' + esc(it.id_cust || '-') + '</td>' +
                '<td class="py-1.5 px-2.5"><div class="font-bold text-slate-900">' + esc(it.nama_part) + '</div>' +
                    (it.part_no ? '<div class="text-[9px] font-mono text-slate-500">' + esc(it.part_no) + '</div>' : '') + '</td>' +
                '<td class="py-1.5 px-2.5 text-slate-700">' + esc(it.specification || '-') + '</td>' +
                '<td class="py-1.5 px-2.5 text-center font-mono font-bold text-indigo-700">' + esc(stdTxt) + '</td>' +
                '<td class="py-1.5 px-2.5 text-right"><button type="button" style="background:#0f172a; color:#fff; border:none; padding:3px 10px; border-radius:4px; font-size:10px; font-weight:700; cursor:pointer;">Pilih</button></td>';
            tr.addEventListener('click', function () {
                document.getElementById('ttr-part-id').value = it.part_id || '';
                document.getElementById('ttr-customer').value = it.id_cust || '';
                document.getElementById('ttr-part-name').value = it.nama_part || '';
                document.getElementById('ttr-part-no').value = it.part_no || '';
                document.getElementById('ttr-spec').value = it.specification || '';
                document.getElementById('ttr-std-min').value = (it.std_min !== '' && it.std_min !== null) ? it.std_min : '';
                document.getElementById('ttr-std-max').value = (it.std_max !== '' && it.std_max !== null) ? it.std_max : '';
                document.getElementById('ttr-std-text').value = stdTxt !== '-' ? stdTxt : '';
                window.recalcTtrSamples();
                loadDefaultSketchForSelectedPart(it.part_id || '', it.part_no || '', it.nama_part || '');
                window.closeCustPartPopup();
            });
            tbody.appendChild(tr);
        });
        if (st) st.textContent = 'Menampilkan ' + items.length + ' part dari database project-epindo';
    }
})();
</script>
@endsection
