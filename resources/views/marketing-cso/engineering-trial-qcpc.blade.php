@php
    $trial = $payload['trial'] ?? [];
    $qcpc = $payload['qcpc'] ?? [];
    $erpMeta = $payload['erp_meta'] ?? [];
    $approvals = $payload['approvals'] ?? [];
    $trialApproved = !empty($approvals['ka_eng_trial']['approved']);
    $qcpcApproved = !empty($approvals['ka_eng_qcpc']['approved']);
    $bothApproved = $trialApproved && $qcpcApproved;
    $spvQuality = $approvals['spv_quality'] ?? [];
    $qualitySigned = !empty($spvQuality['signed']);
    $qualityJudgement = $qualitySigned ? strtoupper((string) ($spvQuality['judgement'] ?? '')) : strtoupper((string) ($trial['quality']['final_judgement'] ?? ''));
    $quality = $trial['quality'] ?? [];
    $trialRevision = trim((string) ($trial['revision'] ?? '00')) ?: '00';
    $cleanFileSegment = fn ($v) => trim(preg_replace('/\s+/', ' ', preg_replace('/[\\\\\/:*?"<>|]/', ' ', strtoupper((string) $v))));
    $partSeg = $cleanFileSegment($newPart->part_name ?: $newPart->code);
    $custSeg = $cleanFileSegment($newPart->customer_name ?: '');
    $revSeg = $cleanFileSegment($trialRevision);
    $docTitlePrefix = match ($activeTab) {
        'qcpc' => 'QCPC PART ',
        'qcpc-cover' => 'SAMPUL QCPC PART ',
        default => 'TRIAL REPORT PART ',
    };
    $printFileTitle = $docTitlePrefix.trim("{$partSeg} {$custSeg}")." REVISI {$revSeg}";
    $isLandscapeDoc = in_array($activeTab, ['qcpc', 'qcpc-cover'], true);
    $qcpcCover = $qcpc['cover'] ?? [];
    $allApprovalsComplete = $trialApproved && $qcpcApproved && $qualitySigned;
    $isCurrentDocLocked = $allApprovalsComplete || $newPart->stage === 'promoted_regular';
@endphp

@extends('layouts.erp', [
    'title' => $printFileTitle,
    'breadcrumbs' => [
        ['label' => 'Operasional'],
        ['label' => 'Marketing & CSO', 'url' => route('marketing-cso.index', ['tab' => 'new-part'])],
        ['label' => "Trial & QCPC ({$newPart->code})"],
    ],
])

@section('title', $printFileTitle)

@section('content')

<style>
@page {
    size: {{ $isLandscapeDoc ? 'A4 landscape' : 'A4 portrait' }};
    margin: 7mm 8mm;
}
/* Trial Report (FES-AMK-1-004): huruf 125% + garis kolom penuh tanpa putus */
.trial-print-sheet {
    font-size: 13.75px;
    line-height: 1.3;
}
.trial-print-sheet input[type="text"],
.trial-print-sheet textarea,
.trial-print-sheet select {
    font-size: 13.5px !important;
}
table.trial-grid-table {
    width: 100%;
    border-collapse: collapse !important;
    table-layout: fixed;
    font-size: 13.5px;
}
table.trial-grid-table th,
table.trial-grid-table td {
    border: 1px solid #000 !important;
    vertical-align: middle;
    overflow-wrap: break-word;
    word-break: break-word;
}
table.trial-grid-table input[type="text"],
table.trial-grid-table textarea {
    font-size: 13.25px !important;
    line-height: 1.25;
}
@media print {
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .no-print, aside, header, #epindo-sidebar, #mobile-sidebar-backdrop, #epi-chat-fab, #epi-chat-widget, [id*="epi-chat"] { display: none !important; }
    main { padding: 0 !important; margin: 0 !important; max-width: 100% !important; width: 100% !important; }
    .print-sheet { box-shadow: none !important; border: none !important; margin: 0 !important; padding: 0 !important; max-width: 100% !important; width: 100% !important; font-size: 9.5px !important; }
    .print-sheet table { font-size: 9px !important; }
    .print-sheet td, .print-sheet th { padding-top: 1.5px !important; padding-bottom: 1.5px !important; }
    /* Override khusus Trial Report: perbesar 125% (11.5px–12px) tetap muat A4 Portrait & garis antar kolom 100% full */
    .trial-print-sheet { font-size: 11.8px !important; line-height: 1.22 !important; }
    .trial-print-sheet .overflow-x-auto { overflow: visible !important; }
    .trial-print-sheet table { font-size: 11.25px !important; border-collapse: collapse !important; }
    .trial-print-sheet input[type="text"],
    .trial-print-sheet textarea,
    .trial-print-sheet select { font-size: 11.25px !important; line-height: 1.2 !important; }
    table.trial-grid-table { width: 100% !important; border-collapse: collapse !important; table-layout: fixed !important; font-size: 11.25px !important; border: 1.5px solid #000 !important; }
    table.trial-grid-table th,
    table.trial-grid-table td { border: 1px solid #000 !important; padding: 2px 3.5px !important; overflow-wrap: break-word !important; word-break: break-word !important; white-space: normal !important; }
    table.trial-grid-table thead { display: table-header-group !important; }
    table.trial-grid-table tbody.trial-flow-group { break-inside: avoid !important; page-break-inside: avoid !important; }
    table.trial-grid-table tr { break-inside: avoid !important; page-break-inside: avoid !important; }
    .print-page-break { page-break-before: always; break-before: page; padding-top: 0 !important; }
    table.qcpc-print-table { border-collapse: collapse !important; width: 100% !important; table-layout: fixed !important; font-size: 11px !important; }
    table.qcpc-print-table th, table.qcpc-print-table td { padding: 2px 3px !important; overflow-wrap: break-word !important; word-break: break-word !important; white-space: normal !important; }
    table.qcpc-print-table input { font-size: 10.5px !important; width: 100% !important; }
    table.qcpc-print-table thead { display: table-header-group !important; }
    table.qcpc-print-table tfoot { display: table-footer-group !important; }
    table.qcpc-print-table tbody.qcpc-proc-group { break-inside: avoid !important; page-break-inside: avoid !important; }
    table.qcpc-print-table tr { break-inside: avoid !important; page-break-inside: avoid !important; }
    input, textarea, select { border: none !important; background: transparent !important; padding: 0 !important; box-shadow: none !important; }
}
</style>

<div class="space-y-4">
    {{-- Top Toolbar & ERP Sync --}}
    <div class="no-print bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Arsip New Part</a>
                    <a href="{{ route('marketing-cso.new-parts.pipeline', ['part' => $newPart->id]) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Pipeline</a>
                    @if($isCurrentDocLocked)
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-800 text-white text-[10.5px] font-extrabold">🔒 TERKUNCI (APPROVED)</span>
                    @endif
                    <span class="font-mono font-extrabold text-sm text-[#1B365D]">{{ $newPart->code }}</span>
                    <span class="font-extrabold text-sm text-slate-900">{{ $newPart->part_name }}</span>
                    <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-800 text-[11px] font-extrabold font-mono">{{ $payload['line'] }} · {{ $payload['line_label'] }}</span>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Customer: <b>{{ $newPart->customer_name }}</b> · Spek: <b>{{ $newPart->warna ?: '-' }} {{ $newPart->mikron }} µm · {{ $newPart->luas_dm2 }} dm²</b>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('marketing-cso.new-parts.engineering', $newPart) }}" class="flex flex-wrap items-center gap-1.5">
                    <input type="hidden" name="doc" value="{{ $activeTab }}">
                    <input type="hidden" name="sync_erp" value="1">
                    <label class="text-xs font-bold text-slate-600">Tgl Trial:</label>
                    <input type="date" name="trial_date" value="{{ $trial['date'] ?? now()->toDateString() }}" required class="px-2.5 py-1.5 text-xs border border-[#d1d3e2] rounded-lg font-mono">
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#4e73df] hover:bg-[#3b5fc9] text-white text-xs font-bold transition">
                        🔄 Tarik Data dari project_epindo
                    </button>
                </form>
                <div class="flex items-center gap-1.5 bg-slate-50 border border-[#d1d3e2] rounded-lg px-2 py-1">
                    <label for="toolbarRevisionInput" class="text-[11px] font-bold text-slate-600">Revisi:</label>
                    <input type="text" id="toolbarRevisionInput" value="{{ $trialRevision }}" maxlength="10" class="w-12 px-1.5 py-0.5 text-xs font-mono font-bold text-center border border-slate-300 bg-white rounded">
                </div>
                <button type="button" id="btnPrintEngineeringDoc" class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition" title="Cetak A4 {{ $isLandscapeDoc ? 'Landscape' : 'Portrait' }} dengan nama file: {{ $printFileTitle }}">
                    🖨️ Cetak PDF ({{ $isLandscapeDoc ? 'Landscape' : 'Portrait' }})
                </button>
            </div>
        </div>

        {{-- Info Sinkronisasi ERP project_epindo --}}
        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] px-3 py-2 rounded-lg {{ !empty($erpMeta['connected']) ? 'bg-blue-50 border border-blue-200 text-blue-900' : 'bg-amber-50 border border-amber-200 text-amber-900' }}">
            <div>
                @if(!empty($erpMeta['connected']))
                    <b>✓ Terhubung `project_epindo`</b> — Tanggal Trial: <span class="font-mono font-bold">{{ $erpMeta['requested_date'] ?? ($trial['date'] ?? '-') }}</span>
                    · Lab Analisa: <span class="font-mono font-bold">{{ $erpMeta['lab_date'] ?? 'Tidak ada data (7 hari terakhir)' }}</span>
                    · Checksheet (Temp/Amp/pH): <span class="font-mono font-bold">{{ $erpMeta['checksheet_date'] ?? 'Tidak ada data (7 hari terakhir)' }}</span>
                    · Terisi otomatis: <b>{{ (int) ($erpMeta['matched_count'] ?? 0) }} parameter</b>
                @else
                    <b>⚠ Koneksi `project_epindo` tidak tersedia saat ini.</b> Data aktual dapat diisi manual lalu disimpan.
                @endif
            </div>
            <div class="flex items-center gap-1.5">
                <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'trial']) }}"
                   class="px-3 py-1 rounded-lg font-bold transition {{ $activeTab === 'trial' ? 'bg-[#1B365D] text-white' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-100' }}">
                    1. Form Trial Report (FES-AMK-1-004)
                    @if($trialApproved) <span class="ml-1 text-emerald-300">✓</span> @endif
                </a>
                <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'qcpc']) }}"
                   class="px-3 py-1 rounded-lg font-bold transition {{ $activeTab === 'qcpc' ? 'bg-[#1B365D] text-white' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-100' }}">
                    2. Form QCPC (Landscape)
                    @if($qcpcApproved) <span class="ml-1 text-emerald-300">✓</span> @endif
                </a>
                <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'qcpc-cover']) }}"
                   class="px-3 py-1 rounded-lg font-bold transition {{ $activeTab === 'qcpc-cover' ? 'bg-[#1B365D] text-white' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-100' }}">
                    3. Sampul QCPC (Landscape)
                </a>
            </div>
        </div>

        {{-- Panel Approval Kepala Engineering (Ka.Eng) --}}
        <div class="rounded-xl border {{ $bothApproved ? 'border-emerald-300 bg-emerald-50/80' : 'border-amber-300 bg-amber-50/80' }} p-3 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="space-y-1">
                <div class="font-extrabold {{ $bothApproved ? 'text-emerald-900' : 'text-amber-950' }}">
                    Approval Kepala Engineering (Ka.Eng) — Syarat Wajib Tahap d. Trial Eng
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <span class="px-2 py-0.5 rounded-full font-bold {{ $trialApproved ? 'bg-emerald-200 text-emerald-900' : 'bg-amber-200 text-amber-900' }}">
                        Trial Report: {{ $trialApproved ? '✓ Approved ('.$approvals['ka_eng_trial']['name'].' · '.$approvals['ka_eng_trial']['approved_at'].')' : '⏳ Menunggu Approval Ka.Eng' }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full font-bold {{ $qcpcApproved ? 'bg-emerald-200 text-emerald-900' : 'bg-amber-200 text-amber-900' }}">
                        QCPC: {{ $qcpcApproved ? '✓ Approved ('.$approvals['ka_eng_qcpc']['name'].' · '.$approvals['ka_eng_qcpc']['approved_at'].')' : '⏳ Menunggu Approval Ka.Eng' }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full font-bold {{ $qualitySigned ? ($qualityJudgement === 'OK' ? 'bg-emerald-200 text-emerald-900' : 'bg-red-200 text-red-900') : 'bg-amber-200 text-amber-900' }}">
                        Quality Check (SPV Quality): {{ $qualitySigned ? '✓ '.$qualityJudgement.' ('.$spvQuality['name'].' · '.$spvQuality['signed_at'].')' : '⏳ Belum TTD Digital SPV Quality' }}
                    </span>
                </div>
            </div>

            @if($canApproveKaEng)
                <div class="flex flex-wrap items-center gap-2">
                    @if($isCurrentDocLocked)
                        <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.unlock', $newPart) }}" onsubmit="return confirm('Buka kunci form ini untuk revisi? Revisi akan naik otomatis dan perlu approval ulang.');">
                            @csrf
                            <input type="hidden" name="doc" value="{{ $activeTab }}">
                            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs transition shadow-xs">
                                🔓 Buka Kunci (Revisi)
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.approve', $newPart) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="scope" value="both">
                            <input type="text" name="approval_notes" placeholder="Catatan approval Ka.Eng (opsional)" class="px-2.5 py-1.5 text-xs border border-slate-300 bg-white rounded-lg w-56">
                            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold text-xs transition shadow-xs">
                                ✅ {{ $bothApproved ? 'Perbarui Approval Ka.Eng' : 'Approve Trial & QCPC (Ka.Eng)' }}
                            </button>
                        </form>
                    @endif
                </div>
            @else
                <span class="px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-amber-900 font-bold text-[11px]">
                    🔒 Menunggu login Kepala Engineering untuk Approval
                </span>
            @endif
        </div>
    </div>

    {{-- TAB 1: FORM TRIAL REPORT (FES-AMK-1-004 — Persis Format Excel Hal 1/2 & Hal 2/2) --}}
    @if($activeTab === 'trial')
        @php
            $flowRows = $trial['flow_rows'] ?? [];
            $groupedFlow = [];
            foreach ($flowRows as $idx => $r) {
                $key = ($r['no'] ?? $idx).'|'.($r['proses'] ?? '');
                if (!isset($groupedFlow[$key])) {
                    $groupedFlow[$key] = [
                        'no' => $r['no'] ?? '',
                        'proses' => $r['proses'] ?? '',
                        'items' => [],
                    ];
                }
                $groupedFlow[$key]['items'][] = ['idx' => $idx, 'row' => $r];
            }
            $cleanLineName = trim(preg_replace('/^LINE\s+/i', '', (string) ($payload['line_label'] ?? $payload['line'])));
        @endphp

        <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.save', $newPart) }}" enctype="multipart/form-data" class="print-sheet trial-print-sheet bg-white max-w-5xl mx-auto rounded-xl border border-slate-300 shadow-sm p-4 sm:p-6 text-slate-900 space-y-6">
            @csrf
            <input type="hidden" name="doc" value="trial">
            <input type="hidden" name="trial_date" value="{{ $trial['date'] ?? now()->toDateString() }}">
            <input type="hidden" name="trial_revision" id="formTrialRevisionInput" value="{{ $trialRevision }}">

            {{-- ================= HAL 1 / 2 ================= --}}
            <div>
                {{-- Kop + Identification/Trial/Drawing + Flow Part Process dalam satu bingkai ISO utuh --}}
                <div style="border: 2px solid #000;">
                    {{-- Baris 1-5: Kop ISO 9001 + Judul + 4 Kolom Approval (Proporsi Excel A-U: 2 | 11 | 2 | 2 | 2 | 2) --}}
                    <table style="width:100%; table-layout:fixed; border-collapse:collapse; border-bottom:2px solid #000;">
                        <colgroup>
                            <col style="width:10%;">
                            <col style="width:52%;">
                            <col style="width:9.5%;">
                            <col style="width:9.5%;">
                            <col style="width:9.5%;">
                            <col style="width:9.5%;">
                        </colgroup>
                        <tbody>
                            <tr>
                                <td rowspan="3" style="border-right:1px solid #000; padding:6px; text-align:center; vertical-align:middle;">
                                    <div class="font-extrabold text-base text-[#1B365D] tracking-tight leading-none">EPINDO</div>
                                    <div class="text-[10px] font-bold text-slate-700 mt-1">ISO 9001</div>
                                </td>
                                <td rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:8px; text-align:center; vertical-align:middle;">
                                    <div class="font-extrabold text-sm sm:text-base tracking-wide uppercase">TRIAL REPORT</div>
                                    <div class="font-extrabold text-xs sm:text-sm uppercase mt-0.5">{{ $payload['line_label'] }}</div>
                                </td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Diketahui</td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Disetujui</td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Diperiksa</td>
                                <td style="border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Dibuat</td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:9px; color:#64748b;">
                                    {{ $approvals['ka_marketing']['name'] ?? '' }}
                                </td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:9px; color:#64748b;">
                                    {{ $approvals['ka_qa']['name'] ?? '' }}
                                </td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:8.5px; {{ $trialApproved ? 'background:#ecfdf5;' : '' }}">
                                    @if($trialApproved)
                                        <div style="color:#047857; font-weight:800;">✓ APPROVED</div>
                                        <div style="font-weight:700; color:#0f172a; line-height:1.15;">{{ $approvals['ka_eng_trial']['name'] }}</div>
                                        <div style="font-size:7.5px; font-family:monospace; color:#047857;">{{ $approvals['ka_eng_trial']['approved_at'] }}</div>
                                    @else
                                        <span style="color:#d97706; font-style:italic; font-size:8px;">Belum Approved</span>
                                    @endif
                                </td>
                                <td style="border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:8.5px;">
                                    <div style="font-weight:700; color:#0f172a; line-height:1.15;">{{ $approvals['dibuat']['name'] ?? '' }}</div>
                                    <div style="font-size:7.5px; font-family:monospace; color:#64748b;">{{ $approvals['dibuat']['approved_at'] ?? '' }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; padding:4px 8px; text-align:center; font-size:11px; font-weight:700;">
                                    <span>Reason Trial :</span>
                                    <input type="text" name="trial_reason" value="{{ $trial['reason'] ?? 'New Part' }}" style="width:150px; text-align:center; font-weight:700; font-size:11px; border:none; outline:none; background:transparent;">
                                </td>
                                <td style="border-right:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Ka.Marketing</td>
                                <td style="border-right:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Ka.QA</td>
                                <td style="border-right:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Ka.Eng</td>
                                <td style="padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Enginering</td>
                            </tr>
                        </tbody>
                    </table>

                    {{-- Baris 6-12: Identification Part (A-H: 38%) | Trial Part (I-O: 33.5%) | Drawing Part (P-U: 28.5% tepat di bawah Disetujui-Dibuat) --}}
                    <table style="width:100%; table-layout:fixed; border-collapse:collapse; border-bottom:2px solid #000; font-size:13.5px;">
                        <colgroup>
                            <col style="width:38%;">
                            <col style="width:33.5%;">
                            <col style="width:28.5%;">
                        </colgroup>
                        <thead>
                            <tr style="background:#f1f5f9; border-bottom:1px solid #000;">
                                <th style="border-right:1px solid #000; padding:4px 8px; text-align:left; font-weight:700;">Identification Part</th>
                                <th style="border-right:1px solid #000; padding:4px 8px; text-align:left; font-weight:700;">Trial Part</th>
                                <th style="padding:4px 8px; text-align:center; font-weight:700;">Drawing Part</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="border-right:1px solid #000; padding:6px 8px; vertical-align:top;">
                                    <table style="width:100%; border-collapse:collapse; font-size:13.5px;">
                                        <tr><td style="width:38%; padding:2px 0;">Customer</td><td style="padding:2px 0; font-weight:600;">: {{ $newPart->customer_name }}</td></tr>
                                        <tr><td style="padding:2px 0;">Nama</td><td style="padding:2px 0; font-weight:600;">: {{ $newPart->part_name }}</td></tr>
                                        <tr><td style="padding:2px 0;">Nomor</td><td style="padding:2px 0; font-family:monospace;">: {{ $newPart->part_no ?: $newPart->code }}</td></tr>
                                        <tr><td style="padding:2px 0;">Model</td><td style="padding:2px 0;">: <input type="text" name="trial_model" value="{{ $trial['model'] ?? '-' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                        <tr><td style="padding:2px 0;">Weight</td><td style="padding:2px 0;">: <input type="text" name="trial_weight" value="{{ $trial['weight'] ?? '-' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                        <tr><td style="padding:2px 0;">Surface Area</td><td style="padding:2px 0; font-family:monospace;">: {{ number_format((float) $newPart->luas_dm2, 4, ',', '.') }} dm²</td></tr>
                                    </table>
                                </td>
                                <td style="border-right:1px solid #000; padding:6px 8px; vertical-align:top;">
                                    <table style="width:100%; border-collapse:collapse; font-size:13.5px;">
                                        <tr><td style="width:40%; padding:2px 0;">Line Process</td><td style="padding:2px 0; font-weight:600;">: {{ $cleanLineName }}</td></tr>
                                        <tr><td style="padding:2px 0;">Spesifikasi</td><td style="padding:2px 0;">: <input type="text" name="trial_spec" value="{{ $trial['spec'] ?? '' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                        <tr><td style="padding:2px 0;">Date</td><td style="padding:2px 0; font-weight:600;">: {{ \Carbon\Carbon::parse($trial['date'] ?? now())->translatedFormat('d F Y') }}</td></tr>
                                        <tr><td style="padding:2px 0;">Quantity</td><td style="padding:2px 0;">: <input type="text" name="trial_quantity" value="{{ $trial['quantity'] ?? '40 pcs' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                        <tr><td style="padding:2px 0;">Remarks</td><td style="padding:2px 0;">: <input type="text" name="trial_remarks" value="{{ $trial['remarks'] ?? '-' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                        <tr><td style="padding:2px 0;">Req. Cust.</td><td style="padding:2px 0;">: <input type="text" name="trial_req_cust" value="{{ $trial['req_cust'] ?? '-' }}" style="width:85%; border:none; outline:none; background:transparent; font-size:13.5px;"></td></tr>
                                    </table>
                                </td>
                                <td style="padding:6px 8px; text-align:center; vertical-align:middle;">
                                    @php $drawingUrl = !empty($trial['drawing_image']) ? asset($trial['drawing_image']) : null; @endphp
                                    <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px; min-height:110px;">
                                        <img id="trialDrawingPreview" src="{{ $drawingUrl ?? '' }}" alt="Drawing Part"
                                             class="{{ $drawingUrl ? '' : 'hidden' }}" style="max-height:110px; max-width:100%; object-fit:contain; border:1px solid #e2e8f0; border-radius:4px;">
                                        <div id="trialDrawingPlaceholder" class="{{ $drawingUrl ? 'hidden' : '' }}">
                                            <div class="font-mono font-bold text-slate-800">{{ $newPart->drawing_ref ?: $newPart->part_no ?: $newPart->code }}</div>
                                            <div class="text-[10px] text-slate-500 mt-0.5">{{ $newPart->warna ?: '-' }} · {{ $newPart->mikron }} µm</div>
                                        </div>
                                        <div class="no-print" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:6px;">
                                            <label class="cursor-pointer px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 text-[10px] font-bold transition">
                                                📷 Upload Gambar
                                                <input type="file" name="drawing_image" id="trialDrawingInput" accept="image/*" class="hidden">
                                            </label>
                                            @if($drawingUrl)
                                                <label class="cursor-pointer inline-flex items-center gap-1 px-2 py-1 rounded bg-red-50 text-red-700 border border-red-200 text-[10px] font-bold">
                                                    <input type="checkbox" name="remove_drawing_image" value="1" class="rounded"> Hapus
                                                </label>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    {{-- Baris 13-63: FLOW PART PROCESS (dengan rowspan No & Proses persis Excel + opsi tambah/hapus proses) --}}
                    <div class="overflow-x-auto">
                        <div class="px-2.5 py-1 border-b border-black bg-slate-100 flex flex-wrap items-center justify-between gap-2 font-extrabold text-[11px]">
                            <div class="flex items-center gap-2">
                                <span>FLOW PART PROCESS</span>
                                @if(!$isCurrentDocLocked)
                                    <button type="button" id="btnAddTrialProcess" class="no-print px-2 py-0.5 rounded bg-[#1B365D] hover:bg-[#142947] text-white text-[10px] font-bold transition">
                                        + Tambah Proses
                                    </button>
                                @endif
                            </div>
                            <span>Hal : 1 / 2</span>
                        </div>
                        <table id="trialFlowTable" class="trial-grid-table w-full text-left border-collapse">
                            <colgroup>
                                <col style="width:5%;">
                                <col style="width:17%;">
                                <col style="width:18%;">
                                <col style="width:21%;">
                                <col style="width:19%;">
                                <col style="width:20%;">
                                @if(!$isCurrentDocLocked)
                                    <col class="no-print" style="width:5%;">
                                @endif
                            </colgroup>
                            <thead>
                                <tr class="bg-slate-50 font-bold text-center">
                                    <th class="py-1 px-1.5">No</th>
                                    <th class="py-1 px-1.5">Proses</th>
                                    <th class="py-1 px-1.5">Item Check</th>
                                    <th class="py-1 px-1.5">Standar</th>
                                    <th class="py-1 px-1.5">Aktual</th>
                                    <th class="py-1 px-1.5">Keterangan</th>
                                    @if(!$isCurrentDocLocked)
                                        <th class="no-print py-1 px-1">Aksi</th>
                                    @endif
                                </tr>
                            </thead>
                            @foreach($groupedFlow as $grp)
                                @php $span = count($grp['items']); @endphp
                                <tbody class="trial-flow-group">
                                    @foreach($grp['items'] as $subIdx => $entry)
                                        @php
                                            $row = $entry['row'];
                                            $isLastInGroup = ($subIdx === $span - 1);
                                            $rowBorder = $isLastInGroup ? 'border-b border-black' : 'border-b border-slate-300';
                                        @endphp
                                        <tr class="trial-flow-row {{ !empty($row['erp_source']) ? 'bg-blue-50/35' : '' }}">
                                            @if($subIdx === 0)
                                                <td rowspan="{{ $span }}" class="trial-flow-no py-1 px-2 border-r border-b border-black text-center font-bold align-middle">{{ $grp['no'] }}</td>
                                                <td rowspan="{{ $span }}" class="trial-flow-proc-cell py-1 px-2 border-r border-b border-black font-bold text-slate-900 align-middle">
                                                    <input type="text" value="{{ $grp['proses'] }}" class="trial-group-proses-input w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-bold text-[11px] text-slate-900 bg-transparent outline-none">
                                                    @if(!$isCurrentDocLocked)
                                                        <div class="no-print flex flex-wrap items-center gap-1 mt-1">
                                                            <button type="button" class="btn-add-flow-item px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe;" title="Tambah item check pada proses ini">+ Item</button>
                                                            <button type="button" class="btn-insert-flow-before px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;" title="Sisipkan proses baru di atas proses ini">+ Sisip ↑</button>
                                                            <button type="button" class="btn-insert-flow-after px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#eef2ff; color:#3730a3; border:1px solid #c7d2fe;" title="Sisipkan proses baru di bawah proses ini">+ Sisip ↓</button>
                                                            <button type="button" class="btn-del-flow-group px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca;" title="Hapus seluruh proses ini">🗑 Hapus</button>
                                                        </div>
                                                    @endif
                                                </td>
                                            @endif
                                            <td class="py-0.5 px-1.5 border-r border-black {{ $rowBorder }}">
                                                <input type="hidden" name="flow_proses[]" class="trial-row-proses-hidden" value="{{ $grp['proses'] }}">
                                                <input type="hidden" name="flow_erp_source[]" value="{{ $row['erp_source'] ?? '' }}">
                                                <input type="text" name="flow_item[]" value="{{ $row['item_check'] }}"
                                                       class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                                            </td>
                                            <td class="py-0.5 px-1.5 border-r border-black {{ $rowBorder }}">
                                                <input type="text" name="flow_standar[]" value="{{ $row['standar'] ?? '' }}"
                                                       class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center outline-none {{ str_contains(strtoupper((string) ($row['proses'] ?? '')), 'LOADING') ? 'bg-amber-50/70 font-bold text-slate-900' : 'bg-transparent text-slate-800' }}"
                                                       title="{{ str_contains(strtoupper((string) ($row['proses'] ?? '')), 'LOADING') ? 'Standar otomatis dari perhitungan CBD (dapat diedit)' : 'Standar proses (dapat diedit)' }}">
                                            </td>
                                            <td class="py-0.5 px-1.5 border-r border-black {{ $rowBorder }}">
                                                <input type="text" name="flow_aktual[]" value="{{ $row['aktual'] ?? '' }}"
                                                       placeholder="-"
                                                       class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center outline-none {{ !empty($row['erp_source']) ? 'bg-blue-50/70 font-bold text-blue-900' : 'bg-transparent' }}">
                                            </td>
                                            <td class="py-0.5 px-1.5 {{ $rowBorder }}">
                                                <input type="text" name="flow_ket[]" value="{{ $row['keterangan'] ?? '' }}"
                                                       placeholder="{{ !empty($row['erp_source']) ? 'ERP '.$row['erp_source'] : '' }}"
                                                       class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                                            </td>
                                            @if(!$isCurrentDocLocked)
                                                <td class="no-print py-0.5 px-1 border-l border-black {{ $rowBorder }} text-center">
                                                    <button type="button" class="btn-del-flow-row px-1.5 py-0.5 rounded text-red-600 hover:bg-red-50 font-extrabold text-xs" title="Hapus baris item ini">×</button>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </div>

                {{-- Footer Hal 1/2 (Baris 65 Excel) --}}
                <div class="flex items-center justify-between text-[11px] font-bold text-slate-800 mt-1">
                    <span>FES-AMK-1-004</span>
                    <span>PT. Elektroplating Superindo</span>
                </div>
            </div>

            {{-- ================= HAL 2 / 2: QUALITY CHECK ================= --}}
            <div class="pt-2 print-page-break">
                <div class="flex items-center justify-end text-[11px] font-bold text-slate-800 mb-1">
                    <span>Hal : 2 / 2</span>
                </div>
                <div class="border-2 border-black overflow-x-auto">
                    @php
                        $qcStaffName = trim((string) ($quality['appearance_pic'] ?? ($quality['thickness_pic'] ?? ($quality['sst_pic'] ?? ''))));
                    @endphp
                    {{-- Kop ISO 9001 Quality Check: Disetujui (Ka. Div. QA/QC) | Diperiksa (SPV QC) | Dibuat (Staff QC) --}}
                    <table style="width:100%; table-layout:fixed; border-collapse:collapse; border-bottom:2px solid #000;">
                        <colgroup>
                            <col style="width:10%;">
                            <col style="width:54%;">
                            <col style="width:12%;">
                            <col style="width:12%;">
                            <col style="width:12%;">
                        </colgroup>
                        <tbody>
                            <tr>
                                <td rowspan="3" style="border-right:1px solid #000; padding:6px; text-align:center; vertical-align:middle;">
                                    <div class="font-extrabold text-base text-[#1B365D] tracking-tight leading-none">EPINDO</div>
                                    <div class="text-[10px] font-bold text-slate-700 mt-1">ISO 9001</div>
                                </td>
                                <td rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:8px; text-align:center; vertical-align:middle;">
                                    <div class="font-extrabold text-sm sm:text-base tracking-wide uppercase">TRIAL REPORT</div>
                                    <div class="font-extrabold text-xs sm:text-sm uppercase mt-0.5">{{ $payload['line_label'] }}</div>
                                </td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Disetujui</td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Diperiksa</td>
                                <td style="border-bottom:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Dibuat</td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:8.5px; color:#64748b;">
                                    {{ $approvals['ka_qa']['name'] ?? '' }}
                                </td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:8.5px; {{ $qualitySigned ? 'background:#ecfdf5;' : '' }}">
                                    @if($qualitySigned)
                                        <div style="color:#047857; font-weight:800;">✓ {{ $qualityJudgement ?: 'APPROVED' }}</div>
                                        <div style="font-weight:700; color:#0f172a; line-height:1.15;">{{ $spvQuality['name'] ?? '' }}</div>
                                        <div style="font-size:7.5px; font-family:monospace; color:#047857;">{{ $spvQuality['signed_at'] ?? '' }}</div>
                                    @endif
                                </td>
                                <td style="border-bottom:1px solid #000; height:52px; padding:3px; text-align:center; vertical-align:middle; font-size:8.5px;">
                                    <div style="font-weight:700; color:#0f172a; line-height:1.15;">{{ $qcStaffName }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; padding:4px 8px; text-align:center; font-size:11px; font-weight:700;">
                                    <span>Reason Trial :</span>
                                    <span id="qcMirrorReason" style="margin-left:6px;">{{ $trial['reason'] ?? 'New Part' }}</span>
                                </td>
                                <td style="border-right:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Ka. Div. QA/QC</td>
                                <td style="border-right:1px solid #000; padding:3px; text-align:center; font-size:9.5px; font-weight:700;">SPV QC</td>
                                <td style="padding:3px; text-align:center; font-size:9.5px; font-weight:700;">Staff QC</td>
                            </tr>
                        </tbody>
                    </table>

                    {{-- Identification Part | Trial Part | Drawing Part (cermin otomatis dari Hal 1/2) --}}
                    <table style="width:100%; table-layout:fixed; border-collapse:collapse; border-bottom:2px solid #000; font-size:13.5px;">
                        <colgroup>
                            <col style="width:38%;">
                            <col style="width:33.5%;">
                            <col style="width:28.5%;">
                        </colgroup>
                        <thead>
                            <tr style="background:#f1f5f9; border-bottom:1px solid #000;">
                                <th style="border-right:1px solid #000; padding:4px 8px; text-align:left; font-weight:700;">Identification Part</th>
                                <th style="border-right:1px solid #000; padding:4px 8px; text-align:left; font-weight:700;">Trial Part</th>
                                <th style="padding:4px 8px; text-align:center; font-weight:700;">Drawing Part</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="border-right:1px solid #000; padding:6px 8px; vertical-align:top;">
                                    <table style="width:100%; border-collapse:collapse; font-size:13.5px;">
                                        <tr><td style="width:38%; padding:2px 0;">Customer</td><td style="padding:2px 0; font-weight:600;">: {{ $newPart->customer_name }}</td></tr>
                                        <tr><td style="padding:2px 0;">Nama</td><td style="padding:2px 0; font-weight:600;">: {{ $newPart->part_name }}</td></tr>
                                        <tr><td style="padding:2px 0;">Nomor</td><td style="padding:2px 0; font-family:monospace;">: {{ $newPart->part_no ?: $newPart->code }}</td></tr>
                                        <tr><td style="padding:2px 0;">Model</td><td style="padding:2px 0;">: <span id="qcMirrorModel">{{ $trial['model'] ?? '-' }}</span></td></tr>
                                        <tr><td style="padding:2px 0;">Weight</td><td style="padding:2px 0;">: <span id="qcMirrorWeight">{{ $trial['weight'] ?? '-' }}</span></td></tr>
                                        <tr><td style="padding:2px 0;">Surface Area</td><td style="padding:2px 0; font-family:monospace;">: {{ number_format((float) $newPart->luas_dm2, 4, ',', '.') }} dm²</td></tr>
                                    </table>
                                </td>
                                <td style="border-right:1px solid #000; padding:6px 8px; vertical-align:top;">
                                    <table style="width:100%; border-collapse:collapse; font-size:13.5px;">
                                        <tr><td style="width:40%; padding:2px 0;">Line Process</td><td style="padding:2px 0; font-weight:600;">: {{ $cleanLineName }}</td></tr>
                                        <tr><td style="padding:2px 0;">Spesifikasi</td><td style="padding:2px 0;">: <span id="qcMirrorSpec">{{ $trial['spec'] ?? '' }}</span></td></tr>
                                        <tr><td style="padding:2px 0;">Date</td><td style="padding:2px 0; font-weight:600;">: {{ \Carbon\Carbon::parse($trial['date'] ?? now())->translatedFormat('d F Y') }}</td></tr>
                                        <tr><td style="padding:2px 0;">Quantity</td><td style="padding:2px 0;">: <span id="qcMirrorQuantity">{{ $trial['quantity'] ?? '40 pcs' }}</span></td></tr>
                                        <tr><td style="padding:2px 0;">Remarks</td><td style="padding:2px 0;">: <span id="qcMirrorRemarks">{{ $trial['remarks'] ?? '-' }}</span></td></tr>
                                        <tr><td style="padding:2px 0;">Req. Cust.</td><td style="padding:2px 0;">: <span id="qcMirrorReqCust">{{ $trial['req_cust'] ?? '-' }}</span></td></tr>
                                    </table>
                                </td>
                                <td style="padding:6px 8px; text-align:center; vertical-align:middle;">
                                    <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px; min-height:110px;">
                                        <img id="qcDrawingPreview" src="{{ $drawingUrl ?? '' }}" alt="Drawing Part"
                                             class="{{ $drawingUrl ? '' : 'hidden' }}" style="max-height:110px; max-width:100%; object-fit:contain; border:1px solid #e2e8f0; border-radius:4px;">
                                        <div id="qcDrawingPlaceholder" class="{{ $drawingUrl ? 'hidden' : '' }}">
                                            <div class="font-mono font-bold text-slate-800">{{ $newPart->drawing_ref ?: $newPart->part_no ?: $newPart->code }}</div>
                                            <div class="text-[10px] text-slate-500 mt-0.5">{{ $newPart->warna ?: '-' }} · {{ $newPart->mikron }} µm</div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="bg-slate-100 text-slate-900 px-3 py-1.5 font-extrabold text-center tracking-wide border-b-2 border-black text-xs">
                        QUALITY CHECK
                    </div>
                    <table class="trial-grid-table w-full text-left border-collapse">
                        <colgroup>
                            <col style="width:5%;">
                            <col style="width:14%;">
                            <col style="width:14%;">
                            <col style="width:17%;">
                            <col style="width:20%;">
                            <col style="width:17%;">
                            <col style="width:13%;">
                        </colgroup>
                        <thead>
                            <tr class="bg-slate-50 font-bold text-center">
                                <th class="py-1.5 px-1.5">No</th>
                                <th class="py-1.5 px-1.5">Item Check</th>
                                <th class="py-1.5 px-1.5">Metode Check</th>
                                <th class="py-1.5 px-1.5">Standard</th>
                                <th class="py-1.5 px-1.5">Actual</th>
                                <th class="py-1.5 px-1.5">Remarks</th>
                                <th class="py-1.5 px-1.5">PIC</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black">
                            {{-- 1. Appearance --}}
                            <tr>
                                <td class="py-1.5 px-2 border-r border-black text-center font-bold align-middle">1</td>
                                <td class="py-1.5 px-2 border-r border-black font-bold align-middle">Appearance</td>
                                <td class="py-1.5 px-2 border-r border-black text-center align-middle">Visual</td>
                                <td class="py-1.5 px-2 border-r border-black text-center align-middle">As Inspection Std.</td>
                                <td class="p-0 border-r border-black align-middle">
                                    <div class="flex items-center gap-1 px-2 py-1 border-b border-slate-300">
                                        <span class="font-bold text-emerald-700" style="white-space:nowrap; flex-shrink:0; min-width:36px;">OK :</span>
                                        <input type="text" name="quality_appearance_ok" value="{{ $quality['appearance_ok'] ?? '' }}" class="flex-1 px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none" style="min-width:0; width:100%;">
                                    </div>
                                    <div class="flex items-center gap-1 px-2 py-1">
                                        <span class="font-bold text-red-700" style="white-space:nowrap; flex-shrink:0; min-width:36px;">NG :</span>
                                        <input type="text" name="quality_appearance_ng" value="{{ $quality['appearance_ng'] ?? '' }}" class="flex-1 px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none" style="min-width:0; width:100%;">
                                    </div>
                                </td>
                                <td class="py-1.5 px-2 border-r border-black align-middle"><input type="text" name="quality_appearance_remarks" value="{{ $quality['appearance_remarks'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none"></td>
                                <td class="py-1.5 px-2 align-middle"><input type="text" name="quality_appearance_pic" value="{{ $quality['appearance_pic'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-center outline-none"></td>
                            </tr>

                            {{-- 2. Thickness --}}
                            <tr>
                                <td class="py-1.5 px-2 border-r border-black text-center font-bold align-middle">2</td>
                                <td class="py-1.5 px-2 border-r border-black font-bold align-middle">Thickness</td>
                                <td class="py-1.5 px-2 border-r border-black text-center align-middle">Thickness tester</td>
                                <td class="py-1.5 px-2 border-r border-black align-middle">
                                    <input type="text" name="quality_thickness_std" value="{{ $quality['thickness_std'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-center outline-none">
                                </td>
                                <td class="p-0 border-r border-black align-middle">
                                    <div class="px-2 py-1 border-b border-slate-300">
                                        <input type="text" name="quality_thickness_actual" value="{{ $quality['thickness_actual'] ?? '' }}" placeholder="Titik 1 (mis. 9,4 µm)" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none">
                                    </div>
                                    <div class="px-2 py-1">
                                        <input type="text" name="quality_thickness_actual_2" value="{{ $quality['thickness_actual_2'] ?? '' }}" placeholder="Titik 2 (mis. 10,8 µm)" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none">
                                    </div>
                                </td>
                                <td class="py-1.5 px-2 border-r border-black align-middle"><input type="text" name="quality_thickness_remarks" value="{{ $quality['thickness_remarks'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none"></td>
                                <td class="py-1.5 px-2 align-middle"><input type="text" name="quality_thickness_pic" value="{{ $quality['thickness_pic'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-center outline-none"></td>
                            </tr>

                            {{-- 3. Rust resistance (SST + CASS TEST) --}}
                            <tr>
                                <td rowspan="2" class="py-1.5 px-2 border-r border-black text-center font-bold align-middle">3</td>
                                <td rowspan="2" class="py-1.5 px-2 border-r border-black font-bold align-middle">Rust resistance</td>
                                <td class="py-1.5 px-2 border-r border-black text-center font-semibold align-middle">SST</td>
                                <td class="p-0 border-r border-black align-middle">
                                    <div class="px-2 py-1 border-b border-slate-300"><input type="text" name="quality_sst_wr_std" value="{{ $quality['sst_wr_std'] ?? 'WR : 72 hours' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                    <div class="px-2 py-1"><input type="text" name="quality_sst_rr_std" value="{{ $quality['sst_rr_std'] ?? 'RR : 240 hours' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                </td>
                                <td class="p-0 border-r border-black align-middle">
                                    <div class="px-2 py-1 border-b border-slate-300"><input type="text" name="quality_sst_wr_actual" value="{{ $quality['sst_wr_actual'] ?? '' }}" placeholder="Aktual WR..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                    <div class="px-2 py-1"><input type="text" name="quality_sst_rr_actual" value="{{ $quality['sst_rr_actual'] ?? '' }}" placeholder="Aktual RR..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                </td>
                                <td class="py-1.5 px-2 border-r border-black align-middle"><input type="text" name="quality_sst_remarks" value="{{ $quality['sst_remarks'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none"></td>
                                <td class="py-1.5 px-2 align-middle"><input type="text" name="quality_sst_pic" value="{{ $quality['sst_pic'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-center outline-none"></td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2 border-r border-black text-center font-semibold align-middle">CASS TEST</td>
                                <td class="py-1.5 px-2 border-r border-black align-middle">
                                    <input type="text" name="quality_cass_std" value="{{ $quality['cass_std'] ?? 'RR : -' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-center outline-none">
                                </td>
                                <td class="p-0 border-r border-black align-middle">
                                    <div class="px-2 py-1 border-b border-slate-300"><input type="text" name="quality_cass_actual" value="{{ $quality['cass_actual'] ?? '' }}" placeholder="Aktual CASS 1..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                    <div class="px-2 py-1"><input type="text" name="quality_cass_actual_2" value="{{ $quality['cass_actual_2'] ?? '' }}" placeholder="Aktual CASS 2..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] outline-none"></div>
                                </td>
                                <td class="py-1.5 px-2 border-r border-black align-middle"><input type="text" name="quality_cass_remarks" value="{{ $quality['cass_remarks'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded outline-none"></td>
                                <td class="py-1.5 px-2 align-middle"><input type="text" name="quality_cass_pic" value="{{ $quality['cass_pic'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-center outline-none"></td>
                            </tr>

                            {{-- Baris tambahan 4 & 5 + Final Judgement (OK/NG) + TTD Digital SPV Quality --}}
                            <tr>
                                <td class="py-1.5 px-2 border-r border-black text-center"><input type="text" name="quality_extra1_no" value="{{ $quality['extra1_no'] ?? '' }}" placeholder="4" class="w-full text-center px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra1_item" value="{{ $quality['extra1_item'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra1_method" value="{{ $quality['extra1_method'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra1_std" value="{{ $quality['extra1_std'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra1_actual" value="{{ $quality['extra1_actual'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td rowspan="2" class="p-0 border-r border-black align-top">
                                    <div class="bg-slate-100 border-b border-black py-1 px-2 text-center font-extrabold text-slate-900">
                                        Final Judgement
                                    </div>
                                    <div class="grid grid-cols-2 divide-x divide-black min-h-20">
                                        <div class="flex flex-col items-center justify-center p-2 {{ $qualitySigned && $qualityJudgement === 'OK' ? 'bg-emerald-100 text-emerald-900' : 'text-slate-400' }}">
                                            <span class="text-base font-extrabold {{ $qualitySigned && $qualityJudgement === 'OK' ? 'px-2.5 py-0.5 rounded-full border-2 border-emerald-700 text-emerald-800' : '' }}">OK</span>
                                            @if($qualitySigned && $qualityJudgement === 'OK')
                                                <span class="text-[9px] font-bold text-emerald-700 mt-0.5">✓ VERIFIED</span>
                                            @endif
                                        </div>
                                        <div class="flex flex-col items-center justify-center p-2 {{ $qualitySigned && $qualityJudgement === 'NG' ? 'bg-red-100 text-red-900' : 'text-slate-400' }}">
                                            <span class="text-base font-extrabold {{ $qualitySigned && $qualityJudgement === 'NG' ? 'px-2.5 py-0.5 rounded-full border-2 border-red-700 text-red-800' : '' }}">NG</span>
                                            @if($qualitySigned && $qualityJudgement === 'NG')
                                                <span class="text-[9px] font-bold text-red-700 mt-0.5">✗ REJECTED</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td rowspan="2" class="p-2 align-middle text-center {{ $qualitySigned ? 'bg-emerald-50/70' : 'bg-amber-50/60' }}">
                                    <div class="text-[9.5px] font-extrabold text-slate-700 uppercase mb-1">SPV Quality</div>
                                    @if($qualitySigned && !empty($spvQuality['signature_image']))
                                        <img src="{{ $spvQuality['signature_image'] }}" alt="TTD SPV Quality" class="max-h-12 max-w-full mx-auto object-contain">
                                        <div class="text-[10px] font-extrabold text-slate-900 leading-tight mt-1">{{ $spvQuality['name'] }}</div>
                                        <div class="text-[8.5px] font-mono text-emerald-700">{{ $spvQuality['signed_at'] }}</div>
                                        <div class="text-[8px] font-mono text-slate-500">Hash: {{ $spvQuality['signature_hash'] ?? '-' }}</div>
                                        @if($canSignQualitySpv)
                                            <button type="button" id="btnOpenSpvQualitySign" class="no-print mt-1.5 px-2 py-0.5 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 text-[9.5px] font-bold">
                                                Ubah TTD / Status
                                            </button>
                                        @endif
                                    @else
                                        <div class="text-[9.5px] text-amber-800 italic mb-1.5">Belum ditandatangani</div>
                                        @if($canSignQualitySpv)
                                            <button type="button" id="btnOpenSpvQualitySign" class="no-print px-2.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[10px] font-extrabold shadow-xs transition">
                                                ✍️ TTD Digital SPV Quality
                                            </button>
                                        @else
                                            <span class="text-[9px] text-slate-500">🔒 Khusus SPV Quality</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1.5 px-2 border-r border-black text-center"><input type="text" name="quality_extra2_no" value="{{ $quality['extra2_no'] ?? '' }}" placeholder="5" class="w-full text-center px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra2_item" value="{{ $quality['extra2_item'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra2_method" value="{{ $quality['extra2_method'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra2_std" value="{{ $quality['extra2_std'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                                <td class="py-1.5 px-2 border-r border-black"><input type="text" name="quality_extra2_actual" value="{{ $quality['extra2_actual'] ?? '' }}" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 rounded outline-none"></td>
                            </tr>
                        </tbody>
                    </table>

                    {{-- Comment + Sign & Approval by Customer (Baris 81-88 Excel) --}}
                    <table style="width:100%; table-layout:fixed; border-collapse:collapse; border-top:2px solid #000;">
                        <colgroup>
                            <col style="width:57%;">
                            <col style="width:14.33%;">
                            <col style="width:14.33%;">
                            <col style="width:14.34%;">
                        </colgroup>
                        <tbody>
                            <tr>
                                <td rowspan="4" style="border-right:2px solid #000; padding:8px; vertical-align:top;">
                                    <div style="font-weight:700; margin-bottom:4px;">Comment :</div>
                                    <textarea name="quality_comment" rows="5" style="width:100%; border:none; outline:none; background:transparent; font-size:11px; resize:vertical;" placeholder="Catatan hasil pemeriksaan Quality Check...">{{ $quality['comment'] ?? '' }}</textarea>
                                </td>
                                <td colspan="3" style="background:#f1f5f9; border-bottom:1px solid #000; padding:3px 6px; text-align:center; font-weight:700; font-size:10.5px;">Sign &amp; Approval by</td>
                            </tr>
                            <tr>
                                <td colspan="3" style="border-bottom:1px solid #000; padding:3px 6px; text-align:center; font-weight:800; font-size:11px;">{{ $newPart->customer_name }}</td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px; text-align:center; font-size:10px; font-weight:600; color:#475569;">Disetujui</td>
                                <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px; text-align:center; font-size:10px; font-weight:600; color:#475569;">Diperiksa</td>
                                <td style="border-bottom:1px solid #000; padding:2px; text-align:center; font-size:10px; font-weight:600; color:#475569;">Diterima</td>
                            </tr>
                            <tr>
                                <td style="border-right:1px solid #000; height:64px; padding:4px; text-align:center; vertical-align:bottom; font-size:9.5px; color:#64748b;">( ................. )</td>
                                <td style="border-right:1px solid #000; height:64px; padding:4px; text-align:center; vertical-align:bottom; font-size:9.5px; color:#64748b;">( ................. )</td>
                                <td style="height:64px; padding:4px; text-align:center; vertical-align:bottom; font-size:9.5px; color:#64748b;">( ................. )</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- Footer Hal 2/2 (Baris 90 Excel) --}}
                <div class="flex items-center justify-between text-[11px] font-bold text-slate-800 mt-1">
                    <span>FES-AMK-1-004</span>
                    <span>PT. Elektroplating Superindo</span>
                </div>
            </div>

            <div class="no-print flex items-center justify-end pt-2 border-t border-slate-200">
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1B365D] hover:bg-[#142947] text-white font-extrabold text-xs transition">
                    💾 Simpan Form Trial Report
                </button>
            </div>
        </form>

        <script>
        (function () {
            const inp = document.getElementById('trialDrawingInput');
            const img = document.getElementById('trialDrawingPreview');
            const ph = document.getElementById('trialDrawingPlaceholder');
            const qcImg = document.getElementById('qcDrawingPreview');
            const qcPh = document.getElementById('qcDrawingPlaceholder');
            if (inp && img) {
                inp.addEventListener('change', function () {
                    const file = this.files && this.files[0];
                    if (!file) return;
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        img.src = e.target.result;
                        img.classList.remove('hidden');
                        if (ph) ph.classList.add('hidden');
                        if (qcImg) {
                            qcImg.src = e.target.result;
                            qcImg.classList.remove('hidden');
                        }
                        if (qcPh) qcPh.classList.add('hidden');
                    };
                    reader.readAsDataURL(file);
                });
            }

            // Sinkronisasi langsung field header Hal 1/2 ke header Quality Check (Hal 2/2)
            [
                ['trial_reason', 'qcMirrorReason'],
                ['trial_model', 'qcMirrorModel'],
                ['trial_weight', 'qcMirrorWeight'],
                ['trial_spec', 'qcMirrorSpec'],
                ['trial_quantity', 'qcMirrorQuantity'],
                ['trial_remarks', 'qcMirrorRemarks'],
                ['trial_req_cust', 'qcMirrorReqCust'],
            ].forEach(([name, targetId]) => {
                const src = document.querySelector(`[name="${name}"]`);
                const dst = document.getElementById(targetId);
                if (src && dst) {
                    src.addEventListener('input', () => {
                        dst.textContent = src.value || '-';
                    });
                }
            });

            // Tambah & Hapus Proses / Item pada FLOW PART PROCESS
            const flowTable = document.getElementById('trialFlowTable');
            const addProcBtn = document.getElementById('btnAddTrialProcess');
            if (!flowTable) return;

            function syncFlowGroups() {
                const groups = flowTable.querySelectorAll('tbody.trial-flow-group');
                groups.forEach((tb, gIdx) => {
                    const rows = tb.querySelectorAll('tr.trial-flow-row');
                    if (!rows.length) {
                        tb.remove();
                        return;
                    }
                    const noCell = tb.querySelector('.trial-flow-no');
                    const procCell = tb.querySelector('.trial-flow-proc-cell');
                    const procInp = tb.querySelector('.trial-group-proses-input');
                    const procName = procInp ? procInp.value : '';
                    if (noCell) {
                        noCell.textContent = String(gIdx + 1);
                        noCell.rowSpan = rows.length;
                    }
                    if (procCell) {
                        procCell.rowSpan = rows.length;
                    }
                    rows.forEach((tr, rIdx) => {
                        const hiddenProc = tr.querySelector('.trial-row-proses-hidden');
                        if (hiddenProc) hiddenProc.value = procName;
                        const isLast = rIdx === rows.length - 1;
                        tr.querySelectorAll('td:not(.trial-flow-no):not(.trial-flow-proc-cell)').forEach(td => {
                            td.classList.toggle('border-black', isLast);
                            td.classList.toggle('border-slate-300', !isLast);
                        });
                    });
                });
            }

            function createSubRowHtml(procName) {
                return `
                    <tr class="trial-flow-row">
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="hidden" name="flow_proses[]" class="trial-row-proses-hidden" value="${procName.replace(/"/g, '&quot;')}">
                            <input type="hidden" name="flow_erp_source[]" value="">
                            <input type="text" name="flow_item[]" value="- " placeholder="- Item Check..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="text" name="flow_standar[]" value="" placeholder="Standar..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="text" name="flow_aktual[]" value="" placeholder="-" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-b border-black">
                            <input type="text" name="flow_ket[]" value="" placeholder="" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                        </td>
                        <td class="no-print py-0.5 px-1 border-l border-black border-b border-black text-center">
                            <button type="button" class="btn-del-flow-row px-1.5 py-0.5 rounded text-red-600 hover:bg-red-50 font-extrabold text-xs" title="Hapus baris item ini">×</button>
                        </td>
                    </tr>
                `;
            }

            function createFlowGroupElement() {
                const nextNo = flowTable.querySelectorAll('tbody.trial-flow-group').length + 1;
                const tb = document.createElement('tbody');
                tb.className = 'trial-flow-group';
                tb.innerHTML = `
                    <tr class="trial-flow-row">
                        <td rowspan="1" class="trial-flow-no py-1 px-2 border-r border-b border-black text-center font-bold align-middle">${nextNo}</td>
                        <td rowspan="1" class="trial-flow-proc-cell py-1 px-2 border-r border-b border-black font-bold text-slate-900 align-middle">
                            <input type="text" value="PROSES BARU" placeholder="Nama Proses..." class="trial-group-proses-input w-full px-1 py-0.5 border border-blue-300 focus:border-blue-500 rounded font-bold text-[11px] text-slate-900 bg-blue-50/40 outline-none">
                            <div class="no-print flex flex-wrap items-center gap-1 mt-1">
                                <button type="button" class="btn-add-flow-item px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe;" title="Tambah item check pada proses ini">+ Item</button>
                                <button type="button" class="btn-insert-flow-before px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;" title="Sisipkan proses baru di atas proses ini">+ Sisip ↑</button>
                                <button type="button" class="btn-insert-flow-after px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#eef2ff; color:#3730a3; border:1px solid #c7d2fe;" title="Sisipkan proses baru di bawah proses ini">+ Sisip ↓</button>
                                <button type="button" class="btn-del-flow-group px-1.5 py-0.5 rounded text-[9.5px] font-bold" style="background:#fef2f2; color:#b91c1c; border:1px solid #fecaca;" title="Hapus seluruh proses ini">🗑 Hapus</button>
                            </div>
                        </td>
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="hidden" name="flow_proses[]" class="trial-row-proses-hidden" value="PROSES BARU">
                            <input type="hidden" name="flow_erp_source[]" value="">
                            <input type="text" name="flow_item[]" value="- Time" placeholder="- Item Check..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="text" name="flow_standar[]" value="" placeholder="Standar..." class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-r border-black border-b border-black">
                            <input type="text" name="flow_aktual[]" value="" placeholder="-" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded font-mono text-[11px] text-center bg-transparent outline-none">
                        </td>
                        <td class="py-0.5 px-1.5 border-b border-black">
                            <input type="text" name="flow_ket[]" value="" placeholder="" class="w-full px-1 py-0.5 border border-transparent hover:border-slate-300 focus:border-blue-500 rounded text-[11px] bg-transparent outline-none">
                        </td>
                        <td class="no-print py-0.5 px-1 border-l border-black border-b border-black text-center">
                            <button type="button" class="btn-del-flow-row px-1.5 py-0.5 rounded text-red-600 hover:bg-red-50 font-extrabold text-xs" title="Hapus baris item ini">×</button>
                        </td>
                    </tr>
                `;
                return tb;
            }

            function insertFlowGroup(refGroup, position) {
                const tb = createFlowGroupElement();
                if (position === 'before' && refGroup) {
                    refGroup.before(tb);
                } else if (position === 'after' && refGroup) {
                    refGroup.after(tb);
                } else {
                    flowTable.appendChild(tb);
                }
                syncFlowGroups();
                const pInp = tb.querySelector('.trial-group-proses-input');
                if (pInp) { pInp.focus(); pInp.select(); }
            }

            if (addProcBtn) {
                addProcBtn.addEventListener('click', () => {
                    insertFlowGroup(null, 'append');
                });
            }

            flowTable.addEventListener('input', e => {
                if (e.target.classList.contains('trial-group-proses-input')) {
                    syncFlowGroups();
                }
            });

            flowTable.addEventListener('click', e => {
                const insertBeforeBtn = e.target.closest('.btn-insert-flow-before');
                if (insertBeforeBtn) {
                    const tb = insertBeforeBtn.closest('tbody.trial-flow-group');
                    if (tb) insertFlowGroup(tb, 'before');
                    return;
                }

                const insertAfterBtn = e.target.closest('.btn-insert-flow-after');
                if (insertAfterBtn) {
                    const tb = insertAfterBtn.closest('tbody.trial-flow-group');
                    if (tb) insertFlowGroup(tb, 'after');
                    return;
                }

                const addItemBtn = e.target.closest('.btn-add-flow-item');
                if (addItemBtn) {
                    const tb = addItemBtn.closest('tbody.trial-flow-group');
                    if (!tb) return;
                    const procInp = tb.querySelector('.trial-group-proses-input');
                    tb.insertAdjacentHTML('beforeend', createSubRowHtml(procInp ? procInp.value : 'PROSES'));
                    syncFlowGroups();
                    return;
                }

                const delGroupBtn = e.target.closest('.btn-del-flow-group');
                if (delGroupBtn) {
                    const tb = delGroupBtn.closest('tbody.trial-flow-group');
                    if (tb) {
                        tb.remove();
                        syncFlowGroups();
                    }
                    return;
                }

                const delRowBtn = e.target.closest('.btn-del-flow-row');
                if (delRowBtn) {
                    const tr = delRowBtn.closest('tr.trial-flow-row');
                    const tb = tr && tr.closest('tbody.trial-flow-group');
                    if (!tr || !tb) return;
                    const rows = tb.querySelectorAll('tr.trial-flow-row');
                    if (rows.length <= 1) {
                        tb.remove();
                    } else if (tr === rows[0]) {
                        // Pindahkan sel No & Proses ke baris kedua sebelum menghapus baris pertama
                        const noCell = tr.querySelector('.trial-flow-no');
                        const procCell = tr.querySelector('.trial-flow-proc-cell');
                        const nextRow = rows[1];
                        if (procCell) nextRow.insertBefore(procCell, nextRow.firstChild);
                        if (noCell) nextRow.insertBefore(noCell, nextRow.firstChild);
                        tr.remove();
                    } else {
                        tr.remove();
                    }
                    syncFlowGroups();
                }
            });
        })();
        </script>

        {{-- Modal Tanda Tangan Digital Supervisor Quality --}}
        @if($canSignQualitySpv)
            <div id="spvQualitySignModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 no-print">
                <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-5 border border-slate-200 space-y-3.5">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">✍️ Tanda Tangan Digital — Supervisor Quality</h3>
                            <p class="text-[11px] text-slate-500">Final Judgement dari form ini akan langsung mengisi status tahap d. Trial Eng.</p>
                        </div>
                        <button type="button" id="btnCloseQcSignModal" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600">✕</button>
                    </div>

                    <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.sign-quality', $newPart) }}" id="formSpvQualitySign" class="space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="signature_image" id="qcSigImageInput">

                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Final Judgement (Mengisi Status Trial Eng) *</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="cursor-pointer">
                                    <input type="radio" name="final_judgement" value="OK" class="peer sr-only" @checked(($qualityJudgement ?: 'OK') === 'OK')>
                                    <div class="py-2.5 px-3 rounded-xl border-2 text-center font-extrabold text-sm border-slate-200 text-slate-600 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-checked:text-emerald-800 transition">
                                        ✓ OK (Lulus Quality)
                                    </div>
                                </label>
                                <label class="cursor-pointer">
                                    <input type="radio" name="final_judgement" value="NG" class="peer sr-only" @checked($qualityJudgement === 'NG')>
                                    <div class="py-2.5 px-3 rounded-xl border-2 text-center font-extrabold text-sm border-slate-200 text-slate-600 peer-checked:border-red-600 peer-checked:bg-red-50 peer-checked:text-red-800 transition">
                                        ✗ NG (Tidak Lulus)
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="font-bold text-slate-700">Goreskan Tanda Tangan Digital *</label>
                                <button type="button" id="btnClearQcSig" class="text-[11px] font-bold text-red-600 hover:underline">Bersihkan</button>
                            </div>
                            <div class="border-2 border-dashed border-slate-300 rounded-xl bg-slate-50 overflow-hidden">
                                <canvas id="qcSigCanvas" width="380" height="130" class="w-full h-32 cursor-crosshair block touch-none"></canvas>
                            </div>
                            <p id="qcSigErr" class="text-[11px] text-red-600 font-semibold mt-1 hidden">Silakan goreskan tanda tangan digital terlebih dahulu.</p>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Catatan Quality (opsional)</label>
                            <input type="text" name="quality_notes" value="{{ $quality['comment'] ?? '' }}" placeholder="Contoh: Visual OK, thickness memenuhi standar..." class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
                        </div>

                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" id="btnCancelQcSign" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold text-xs">
                                ✍️ Sahkan TTD Digital &amp; Status
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
            (function () {
                const modal = document.getElementById('spvQualitySignModal');
                const openBtn = document.getElementById('btnOpenSpvQualitySign');
                const closeBtn = document.getElementById('btnCloseQcSignModal');
                const cancelBtn = document.getElementById('btnCancelQcSign');
                const clearBtn = document.getElementById('btnClearQcSig');
                const canvas = document.getElementById('qcSigCanvas');
                const form = document.getElementById('formSpvQualitySign');
                const imgInput = document.getElementById('qcSigImageInput');
                const errEl = document.getElementById('qcSigErr');
                if (!modal || !canvas || !form) return;

                const ctx = canvas.getContext('2d');
                let drawing = false;
                let hasInk = false;
                const defaultSig = @json($defaultSignatureImage ?? ($spvQuality['signature_image'] ?? null));

                function clearPad() {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    hasInk = false;
                    if (errEl) errEl.classList.add('hidden');
                }

                function loadDefaultSig() {
                    if (!defaultSig || typeof defaultSig !== 'string') return;
                    const img = new Image();
                    img.onload = () => {
                        clearPad();
                        const scale = Math.min(canvas.width / img.width, canvas.height / img.height) * 0.9;
                        const w = img.width * scale, h = img.height * scale;
                        ctx.drawImage(img, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
                        hasInk = true;
                    };
                    img.src = defaultSig;
                }

                function getPt(e) {
                    const r = canvas.getBoundingClientRect();
                    return {
                        x: (e.clientX - r.left) * (canvas.width / r.width),
                        y: (e.clientY - r.top) * (canvas.height / r.height)
                    };
                }

                canvas.addEventListener('pointerdown', e => {
                    drawing = true;
                    hasInk = true;
                    if (errEl) errEl.classList.add('hidden');
                    const pt = getPt(e);
                    ctx.beginPath();
                    ctx.moveTo(pt.x, pt.y);
                    ctx.lineWidth = 2.4;
                    ctx.lineCap = 'round';
                    ctx.lineJoin = 'round';
                    ctx.strokeStyle = '#0F172A';
                });
                canvas.addEventListener('pointermove', e => {
                    if (!drawing) return;
                    const pt = getPt(e);
                    ctx.lineTo(pt.x, pt.y);
                    ctx.stroke();
                });
                window.addEventListener('pointerup', () => { drawing = false; });

                if (openBtn) {
                    openBtn.addEventListener('click', () => {
                        clearPad();
                        loadDefaultSig();
                        modal.classList.remove('hidden');
                    });
                }
                [closeBtn, cancelBtn].forEach(b => b && b.addEventListener('click', () => modal.classList.add('hidden')));
                if (clearBtn) clearBtn.addEventListener('click', clearPad);

                form.addEventListener('submit', e => {
                    if (!hasInk) {
                        e.preventDefault();
                        if (errEl) errEl.classList.remove('hidden');
                        return;
                    }
                    imgInput.value = canvas.toDataURL('image/png');
                });
            })();
            </script>
        @endif
    @elseif($activeTab === 'qcpc')
        {{-- TAB 2: FORM QCPC (Form 4.2-1D-4 — Format Excel Landscape, TANPA aktual ERP & TANPA kotak approval Ka.Eng) --}}
        @php
            $qcpcRows = $qcpc['rows'] ?? [];
            $groupedQcpc = [];
            foreach ($qcpcRows as $idx => $qr) {
                $gKey = ($qr['no'] ?? $idx).'|'.($qr['process_name'] ?? '');
                if (!isset($groupedQcpc[$gKey])) {
                    $groupedQcpc[$gKey] = [
                        'no' => $qr['no'] ?? '',
                        'process_name' => $qr['process_name'] ?? '',
                        'equipment' => $qr['equipment'] ?? '',
                        'items' => [],
                    ];
                }
                $groupedQcpc[$gKey]['items'][] = ['idx' => $idx, 'row' => $qr];
            }
        @endphp

        <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.save', $newPart) }}" class="print-sheet bg-white max-w-6xl mx-auto rounded-xl border border-slate-300 shadow-sm p-4 sm:p-5 text-slate-900 text-xs space-y-2">
            @csrf
            <input type="hidden" name="doc" value="qcpc">
            <input type="hidden" name="trial_date" value="{{ $trial['date'] ?? now()->toDateString() }}">
            <input type="hidden" name="trial_revision" id="formTrialRevisionInput" value="{{ $trialRevision }}">

            <div class="flex items-center justify-between font-bold text-slate-800" style="font-size:16px;">
                <span>
                    QCPC — {{ $payload['line_label'] }} · Part: <b>{{ $newPart->part_name }}</b> ({{ $newPart->part_no ?: $newPart->code }}) · Customer: <b>{{ $newPart->customer_name }}</b> · Chromate: <b>{{ $newPart->warna ?: ($qcpc['variant'] ?? '-') }}</b>
                </span>
                <span>Page 2 of 5</span>
            </div>

            <div class="overflow-x-auto">
                <table class="qcpc-print-table" style="width:100%; table-layout:fixed; border-collapse:collapse; font-size:13px;">
                    <colgroup>
                        <col style="width:3%;">
                        <col style="width:3.8%;">
                        <col style="width:11.2%;">
                        <col style="width:7.5%;">
                        <col style="width:7%;">
                        <col style="width:8.5%;">
                        <col style="width:11.5%;">
                        <col style="width:6.5%;">
                        <col style="width:6.5%;">
                        <col style="width:7.5%;">
                        <col style="width:7%;">
                        <col style="width:6.5%;">
                        <col style="width:7%;">
                        <col style="width:6.5%;">
                    </colgroup>
                    <thead>
                        <tr style="background:#CCFFFF; text-align:center; font-weight:800; font-size:12.5px;">
                            <th rowspan="3" style="border-top:2px solid #000; border-left:2px solid #000; border-right:1px solid #000; border-bottom:2px solid #000; padding:4px 2px;">NO.</th>
                            <th colspan="3" style="border-top:2px solid #000; border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 2px;">PROCESS</th>
                            <th colspan="3" style="border-top:2px solid #000; border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 2px;">CONTROL POINT</th>
                            <th colspan="3" style="border-top:2px solid #000; border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 2px;">CONFIRMATION</th>
                            <th rowspan="3" style="border-top:2px solid #000; border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px; overflow-wrap:break-word;">MEASURING<br>INSTRUMENT</th>
                            <th colspan="2" style="border-top:2px solid #000; border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 2px;">ACTION FOR TROUBLE</th>
                            <th rowspan="3" style="border-top:2px solid #000; border-right:2px solid #000; border-bottom:2px solid #000; padding:3px 2px;">REMARKS</th>
                        </tr>
                        <tr style="background:#CCFFFF; text-align:center; font-weight:700; font-size:11px;">
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">SYM</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">PROCESS NAME</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">EQUIPMENT</th>
                            <th colspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px;">QUALITY CONTROL POINT</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">STANDARD</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">SAMPLING<br>FREQ.</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">INSPECTOR</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">RECORD<br>SHEET</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">METHODE</th>
                            <th rowspan="2" style="border-right:1px solid #000; border-bottom:2px solid #000; padding:3px 2px;">RESPONSIBILITY</th>
                        </tr>
                        <tr style="background:#CCFFFF; text-align:center; font-weight:700; font-size:10.5px;">
                            <th style="border-right:1px solid #000; border-bottom:2px solid #000; padding:2px;">PRODUCT<br>CONTROL</th>
                            <th style="border-right:1px solid #000; border-bottom:2px solid #000; padding:2px;">PROCESS<br>CONTROL</th>
                        </tr>
                    </thead>

                    @foreach($groupedQcpc as $gIdx => $grp)
                        @php
                            $span = count($grp['items']);
                            $pUp = strtoupper($grp['process_name']);
                            $isInspect = str_contains($pUp, 'INSPECTION');
                            $isTerm = ($gIdx === 0 || str_contains($pUp, 'FINAL INSPECTION'));
                        @endphp
                        <tbody class="qcpc-proc-group" style="break-inside:avoid; page-break-inside:avoid;">
                            @foreach($grp['items'] as $subIdx => $entry)
                                @php
                                    $idx = $entry['idx'];
                                    $qrow = $entry['row'];
                                    $isLast = ($subIdx === $span - 1);
                                    $bBottom = $isLast ? '1px solid #000' : '1px solid #cbd5e1';
                                @endphp
                                <tr>
                                    @if($subIdx === 0)
                                        <td rowspan="{{ $span }}" style="border-left:2px solid #000; border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; font-weight:700; vertical-align:middle; padding:3px 2px;">{{ $grp['no'] }}</td>
                                        <td rowspan="{{ $span }}" style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; vertical-align:middle; padding:3px 2px;">
                                            @if($isTerm)
                                                <svg width="24" height="14" viewBox="0 0 24 14" style="margin:auto;"><rect x="1" y="1" width="22" height="12" rx="6" fill="none" stroke="#000" stroke-width="1.3"/></svg>
                                            @elseif($isInspect)
                                                <svg width="22" height="18" viewBox="0 0 22 18" style="margin:auto;"><polygon points="11,1 21,9 11,17 1,9" fill="none" stroke="#000" stroke-width="1.3"/></svg>
                                            @else
                                                <svg width="22" height="14" viewBox="0 0 22 14" style="margin:auto;"><rect x="1" y="1" width="20" height="12" fill="none" stroke="#000" stroke-width="1.3"/></svg>
                                            @endif
                                        </td>
                                        <td rowspan="{{ $span }}" style="border-right:1px solid #000; border-bottom:1px solid #000; font-weight:700; vertical-align:middle; padding:3px 4px; line-height:1.2; overflow-wrap:break-word;">{{ $grp['process_name'] }}</td>
                                        <td rowspan="{{ $span }}" style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; vertical-align:middle; padding:3px 3px; font-size:11.5px; color:#334155; overflow-wrap:break-word;">{{ $grp['equipment'] }}</td>
                                    @endif
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 4px; overflow-wrap:break-word;">{{ $qrow['product_control'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 4px; font-weight:600; overflow-wrap:break-word;">{{ $qrow['process_control'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 4px; overflow-wrap:break-word;">
                                        <input type="text" name="qcpc_std[{{ $idx }}]" value="{{ $qrow['standard'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-family:monospace; font-size:12px;">
                                    </td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['frequency'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['inspector'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['record_sheet'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['instrument'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['action_method'] }}</td>
                                    <td style="border-right:1px solid #000; border-bottom:{{ $bBottom }}; padding:3px 3px; text-align:center; overflow-wrap:break-word;">{{ $qrow['responsibility'] }}</td>
                                    <td style="border-right:2px solid #000; border-bottom:{{ $bBottom }}; padding:3px 4px; overflow-wrap:break-word;">
                                        <input type="text" name="qcpc_rem[{{ $idx }}]" value="{{ $qrow['remarks'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:12px;">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach

                    <tfoot>
                        <tr>
                            <td colspan="7" style="border-top:2px solid #000; padding:5px 2px 0 2px; font-weight:700; font-size:13px; text-align:left;">Form 4.2-1D-4</td>
                            <td colspan="7" style="border-top:2px solid #000; padding:5px 2px 0 2px; font-weight:700; font-size:13px; text-align:right;">PT. Elektroplating Superindo</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="no-print flex items-center justify-end pt-2 border-t border-slate-200 gap-2">
                <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'qcpc-cover']) }}" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs transition">
                    Buka Sampul QCPC (Landscape) →
                </a>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1B365D] hover:bg-[#142947] text-white font-extrabold text-xs transition">
                    💾 Simpan Form QCPC
                </button>
            </div>
        </form>
    @else
        {{-- TAB 3: SAMPUL QCPC (Cover — Form 4.2-1D-4, Format Excel Landscape / Horisontal) --}}
        <form method="POST" action="{{ route('marketing-cso.new-parts.engineering.save', $newPart) }}" class="print-sheet bg-white max-w-6xl mx-auto rounded-xl border border-slate-300 shadow-sm p-4 sm:p-6 text-slate-900 text-xs space-y-3">
            @csrf
            <input type="hidden" name="doc" value="qcpc-cover">
            <input type="hidden" name="trial_date" value="{{ $trial['date'] ?? now()->toDateString() }}">
            <input type="hidden" name="trial_revision" id="formTrialRevisionInput" value="{{ $trialRevision }}">

            {{-- Header A1:AD4 --}}
            <table style="width:100%; table-layout:fixed; border-collapse:collapse; border:2px solid #000;">
                <colgroup>
                    <col style="width:12%;">
                    <col style="width:54%;">
                    <col style="width:13%;">
                    <col style="width:21%;">
                </colgroup>
                <tbody>
                    <tr>
                        <td rowspan="4" style="border-right:1px solid #000; padding:8px; text-align:center; vertical-align:middle;">
                            <div class="font-extrabold text-lg text-[#1B365D] leading-none">EPINDO</div>
                            <div style="font-size:9.5px; font-weight:700; margin-top:4px;">ISO 9001 &amp; 14001</div>
                        </td>
                        <td rowspan="4" style="border-right:1px solid #000; padding:8px; text-align:center; vertical-align:middle;">
                            <input type="text" name="cover_title" value="{{ $qcpcCover['title'] ?? 'DRAFT QUALITY CONTROL PROCESS CHART' }}"
                                   style="width:100%; text-align:center; font-weight:800; font-size:16px; letter-spacing:0.03em; border:none; outline:none; background:transparent;">
                        </td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-size:10px; font-weight:700;">Validation Date</td>
                        <td style="border-bottom:1px solid #000; padding:3px 6px; font-size:10px;">
                            <input type="text" name="cover_validation_date" value="{{ $qcpcCover['validation_date'] ?? \Carbon\Carbon::parse($trial['date'] ?? now())->format('l, F j, Y') }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px; font-weight:600;">
                        </td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-size:10px; font-weight:700;">Document Number</td>
                        <td style="border-bottom:1px solid #000; padding:3px 6px; font-size:10px;">
                            <input type="text" name="cover_document_number" value="{{ $qcpcCover['document_number'] ?? 'ESOS-'.$payload['line'].'-7.5-28-2-001' }}" style="width:100%; border:none; outline:none; background:transparent; font-family:monospace; font-size:10px; font-weight:700;">
                        </td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-size:10px; font-weight:700;">Revision</td>
                        <td style="border-bottom:1px solid #000; padding:3px 6px; font-size:10px; font-family:monospace; font-weight:700;" id="coverRevisionDisplay">{{ $trialRevision }}</td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; padding:3px 6px; font-size:10px; font-weight:700;">Page</td>
                        <td style="padding:3px 6px; font-size:10px;">
                            <input type="text" name="cover_page_label" value="{{ $qcpcCover['page_label'] ?? '1 of 5' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px; font-weight:600;">
                        </td>
                    </tr>
                </tbody>
            </table>

            {{-- APPROVAL COLUMN (A6:AD15) --}}
            <div style="font-weight:800; font-size:11px; padding-top:4px;">APPROVAL COLUMN</div>
            <table style="width:100%; table-layout:fixed; border-collapse:collapse; border:2px solid #000; font-size:10.5px;">
                <colgroup>
                    <col style="width:18%;">
                    <col style="width:11%;">
                    <col style="width:23%;">
                    <col style="width:11%;">
                    <col style="width:13%;">
                    <col style="width:8%;">
                    <col style="width:8%;">
                    <col style="width:8%;">
                </colgroup>
                <tbody>
                    <tr>
                        <td rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; background:#f1f5f9; text-align:center; font-weight:800; padding:4px;">CUSTOMER</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:700;">Part Name</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:700;">: {{ $newPart->part_name }}</td>
                        <td colspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; background:#f1f5f9; text-align:center; font-weight:800; padding:3px;">CONTACT PERSON</td>
                        <td colspan="3" rowspan="2" style="border-bottom:1px solid #000; background:#f1f5f9; text-align:center; font-weight:800; padding:4px;">PT. ELEKTROPLATING SUPERINDO</td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:700;">Part Number</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-family:monospace;">: {{ $newPart->part_no ?: $newPart->code }}</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; background:#f8fafc; text-align:center; font-weight:700; padding:3px;">Name</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; background:#f8fafc; text-align:center; font-weight:700; padding:3px;">Department</td>
                    </tr>
                    @php
                        $contactDepts = ['Marketing', 'Quality Assurance', 'Cust. Service Officer', 'Production', 'Engineering'];
                        $savedContacts = $qcpcCover['contacts'] ?? [];
                    @endphp
                    <tr>
                        <td rowspan="5" style="border-right:1px solid #000; text-align:center; vertical-align:middle; padding:8px;">
                            <div style="font-weight:800; font-size:13px; color:#0f172a;">{{ $newPart->customer_name }}</div>
                            <div style="font-size:9.5px; color:#64748b; margin-top:24px;">( Customer Approval )</div>
                        </td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:700;">Model</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px;">: {{ $trial['model'] ?? ($newPart->customer_code ?: '-') }}</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px 4px;"><input type="text" name="cover_contacts[Marketing]" value="{{ $savedContacts['Marketing'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:600;">Marketing</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; font-weight:700; font-size:9.5px; padding:3px;">Approved</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; font-weight:700; font-size:9.5px; padding:3px;">Checked</td>
                        <td style="border-bottom:1px solid #000; text-align:center; font-weight:700; font-size:9.5px; padding:3px;">Prepared</td>
                    </tr>
                    <tr>
                        <td rowspan="3" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:700; vertical-align:middle;">Specification</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #cbd5e1; padding:3px 6px;">: {{ $trial['spec'] ?: ($newPart->spesifikasi ?: '-') }}</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px 4px;"><input type="text" name="cover_contacts[Quality Assurance]" value="{{ $savedContacts['Quality Assurance'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:600;">Quality Assurance</td>
                        <td rowspan="3" style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; vertical-align:middle; padding:3px; font-size:9px; color:#64748b;">
                            {{ $approvals['ka_qa']['name'] ?? '' }}
                        </td>
                        <td rowspan="3" style="border-right:1px solid #000; border-bottom:1px solid #000; text-align:center; vertical-align:middle; padding:3px; font-size:8.5px; {{ $qcpcApproved ? 'background:#ecfdf5;' : '' }}">
                            @if($qcpcApproved)
                                <div style="color:#047857; font-weight:800;">✓ APPROVED</div>
                                <div style="font-weight:700; color:#0f172a;">{{ $approvals['ka_eng_qcpc']['name'] }}</div>
                                <div style="font-size:7.5px; font-family:monospace; color:#047857;">{{ $approvals['ka_eng_qcpc']['approved_at'] }}</div>
                            @else
                                <span style="color:#d97706; font-style:italic; font-size:8px;">Ka.Eng</span>
                            @endif
                        </td>
                        <td rowspan="3" style="border-bottom:1px solid #000; text-align:center; vertical-align:middle; padding:3px; font-size:8.5px;">
                            <div style="font-weight:700; color:#0f172a;">{{ $approvals['dibuat']['name'] ?? '' }}</div>
                            <div style="font-size:7.5px; font-family:monospace; color:#64748b;">{{ $approvals['dibuat']['approved_at'] ?? '' }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #cbd5e1; padding:3px 6px;">: Chromate {{ $newPart->warna ?: '-' }} · {{ $newPart->mikron }} µm</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px 4px;"><input type="text" name="cover_contacts[Cust. Service Officer]" value="{{ $savedContacts['Cust. Service Officer'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:600;">Cust. Service Officer</td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-family:monospace;">: Area {{ number_format((float) $newPart->luas_dm2, 4, ',', '.') }} dm²</td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:2px 4px;"><input type="text" name="cover_contacts[Production]" value="{{ $savedContacts['Production'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                        <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 6px; font-weight:600;">Production</td>
                    </tr>
                    <tr>
                        <td style="border-right:1px solid #000; padding:3px 6px; font-weight:700;">Process Line</td>
                        <td style="border-right:1px solid #000; padding:3px 6px; font-weight:700;">: {{ $payload['line_label'] }}</td>
                        <td style="border-right:1px solid #000; padding:2px 4px;"><input type="text" name="cover_contacts[Engineering]" value="{{ $savedContacts['Engineering'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                        <td style="border-right:1px solid #000; padding:3px 6px; font-weight:600;">Engineering</td>
                        <td style="border-right:1px solid #000; padding:2px; text-align:center; font-size:9px; font-weight:700;">Ka.QA / Mgr</td>
                        <td style="border-right:1px solid #000; padding:2px; text-align:center; font-size:9px; font-weight:700;">Ka.Eng</td>
                        <td style="padding:2px; text-align:center; font-size:9px; font-weight:700;">Engineering</td>
                    </tr>
                </tbody>
            </table>

            {{-- REVISION RECORD + FLOW CHART SYMBOLS (A17:AD36) --}}
            <div style="font-weight:800; font-size:11px; padding-top:4px;">REVISION RECORD</div>
            <table style="width:100%; table-layout:fixed; border-collapse:collapse; border:2px solid #000; font-size:10px;">
                <colgroup>
                    <col style="width:8%;">
                    <col style="width:31%;">
                    <col style="width:10%;">
                    <col style="width:9%;">
                    <col style="width:5%;">
                    <col style="width:11%;">
                    <col style="width:26%;">
                </colgroup>
                <thead>
                    <tr style="background:#f1f5f9; text-align:center; font-weight:800;">
                        <th rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:4px;">Rev. No.</th>
                        <th rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:4px;">Content of Revision</th>
                        <th rowspan="2" style="border-right:1px solid #000; border-bottom:1px solid #000; padding:4px;">Date</th>
                        <th rowspan="2" style="border-right:2px solid #000; border-bottom:1px solid #000; padding:4px;">Approval</th>
                        <th colspan="3" style="border-bottom:1px solid #000; padding:4px;">Flow Chart Symbols</th>
                    </tr>
                    <tr style="background:#f8fafc; text-align:center; font-weight:700; font-size:9.5px;">
                        <th style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px;">No</th>
                        <th style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px;">Symbol</th>
                        <th style="border-bottom:1px solid #000; padding:3px;">Nomenclature</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $coverRevs = $qcpcCover['revisions'] ?? [];
                        while (count($coverRevs) < 5) {
                            $coverRevs[] = ['rev' => '', 'content' => '', 'date' => '', 'approval' => ''];
                        }
                        $symbols = [
                            ['no' => 1, 'name' => 'Terminator ( Start / Finish )', 'svg' => '<svg width="36" height="16" viewBox="0 0 36 16" style="margin:auto;"><rect x="1" y="1" width="34" height="14" rx="7" fill="none" stroke="#000" stroke-width="1.4"/></svg>'],
                            ['no' => 2, 'name' => 'Process', 'svg' => '<svg width="36" height="16" viewBox="0 0 36 16" style="margin:auto;"><rect x="1" y="1" width="34" height="14" fill="none" stroke="#000" stroke-width="1.4"/></svg>'],
                            ['no' => 3, 'name' => 'Decision', 'svg' => '<svg width="30" height="20" viewBox="0 0 30 20" style="margin:auto;"><polygon points="15,1 29,10 15,19 1,10" fill="none" stroke="#000" stroke-width="1.4"/></svg>'],
                            ['no' => 4, 'name' => 'Off Page Connector', 'svg' => '<svg width="24" height="18" viewBox="0 0 24 18" style="margin:auto;"><polygon points="2,1 22,1 22,11 12,17 2,11" fill="none" stroke="#000" stroke-width="1.4"/></svg>'],
                            ['no' => 5, 'name' => 'Special Character Process', 'svg' => '<svg width="28" height="18" viewBox="0 0 28 18" style="margin:auto;"><polygon points="7,1 21,1 27,9 21,17 7,17 1,9" fill="none" stroke="#000" stroke-width="1.4"/></svg>'],
                        ];
                    @endphp
                    @for($i = 0; $i < 5; $i++)
                        @php $rv = $coverRevs[$i]; $sym = $symbols[$i]; @endphp
                        <tr>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center;"><input type="text" name="cover_rev_no[{{ $i }}]" value="{{ $rv['rev'] ?? '' }}" style="width:100%; text-align:center; border:none; outline:none; background:transparent; font-family:monospace; font-size:10px;"></td>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px 5px;"><input type="text" name="cover_rev_content[{{ $i }}]" value="{{ $rv['content'] ?? '' }}" style="width:100%; border:none; outline:none; background:transparent; font-size:10px;"></td>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center;"><input type="text" name="cover_rev_date[{{ $i }}]" value="{{ $rv['date'] ?? '' }}" style="width:100%; text-align:center; border:none; outline:none; background:transparent; font-family:monospace; font-size:10px;"></td>
                            <td style="border-right:2px solid #000; border-bottom:1px solid #000; padding:3px; text-align:center;"><input type="text" name="cover_rev_approval[{{ $i }}]" value="{{ $rv['approval'] ?? '' }}" style="width:100%; text-align:center; border:none; outline:none; background:transparent; font-size:10px;"></td>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:4px; text-align:center; font-weight:700;">{{ $sym['no'] }}</td>
                            <td style="border-right:1px solid #000; border-bottom:1px solid #000; padding:4px; text-align:center;">{!! $sym['svg'] !!}</td>
                            <td style="border-bottom:1px solid #000; padding:4px 6px; font-weight:600;">{{ $sym['name'] }}</td>
                        </tr>
                    @endfor
                </tbody>
            </table>

            {{-- Footer Baris 38 Excel --}}
            <div class="flex items-center justify-between pt-1 text-[11px] font-bold text-slate-800">
                <span>Form 4.2-1D-4</span>
                <span>PT. Elektroplating Superindo</span>
            </div>

            <div class="no-print flex items-center justify-end pt-2 border-t border-slate-200 gap-2">
                <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'qcpc']) }}" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs transition">
                    ← Kembali ke Form QCPC (Landscape)
                </a>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1B365D] hover:bg-[#142947] text-white font-extrabold text-xs transition">
                    💾 Simpan Sampul QCPC
                </button>
            </div>
        </form>
    @endif
</div>

<script>
(function () {
    const revToolbar = document.getElementById('toolbarRevisionInput');
    const revHidden = document.getElementById('formTrialRevisionInput');
    const coverRevDisp = document.getElementById('coverRevisionDisplay');
    const printBtn = document.getElementById('btnPrintEngineeringDoc');
    const docPrefix = @json($docTitlePrefix);
    const partCustBase = @json(trim("{$partSeg} {$custSeg}"));
    const orientLabel = @json($isLandscapeDoc ? 'Landscape' : 'Portrait');

    function sanitizeSeg(v) {
        return String(v || '00').toUpperCase().replace(/[\\/:*?"<>|]/g, ' ').replace(/\s+/g, ' ').trim() || '00';
    }

    function syncPrintTitle() {
        const rev = sanitizeSeg(revToolbar ? revToolbar.value : '00');
        if (revHidden) revHidden.value = rev;
        if (coverRevDisp) coverRevDisp.textContent = rev;
        const fullTitle = `${docPrefix}${partCustBase} REVISI ${rev}`;
        document.title = fullTitle;
        if (printBtn) printBtn.title = `Cetak A4 ${orientLabel} dengan nama file: ${fullTitle}`;
        return fullTitle;
    }

    if (revToolbar) {
        revToolbar.addEventListener('input', syncPrintTitle);
    }
    if (printBtn) {
        printBtn.addEventListener('click', () => {
            syncPrintTitle();
            window.print();
        });
    }
    syncPrintTitle();

    @if($isCurrentDocLocked)
        document.querySelectorAll('.print-sheet input, .print-sheet textarea, .print-sheet select').forEach(el => {
            if (el.type === 'hidden') return;
            el.disabled = true;
            el.classList.add('cursor-not-allowed');
        });
        document.querySelectorAll('.print-sheet button[type="submit"], #btnOpenSpvQualitySign, #trialDrawingInput').forEach(el => {
            el.classList.add('hidden');
            el.disabled = true;
        });
    @endif
})();
</script>
@endsection
