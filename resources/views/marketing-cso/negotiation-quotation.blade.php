@php
    $sigs = $neg['signatures'] ?? [];
    $staffSig = $sigs['staff_marketing'] ?? [];
    $mktSig = $sigs['ka_div_marketing'] ?? [];
    $prodSig = $sigs['ka_div_produksi'] ?? [];
    $mktSigned = !empty($mktSig['signed']);
    $prodSigned = !empty($prodSig['signed']);
    $bothSigned = $mktSigned && $prodSigned;
    $isLocked = $bothSigned;

    $hargaAwal = (float) ($neg['harga_awal'] ?? $newPart->harga_hitung ?? 0);
    $hargaReq = isset($neg['harga_request_customer']) && $neg['harga_request_customer'] !== null ? (float) $neg['harga_request_customer'] : null;
    $hargaDeal = (float) ($neg['harga_deal_terakhir'] ?? $newPart->harga_approved ?? $hargaAwal);
    $selisihRp = $hargaDeal - $hargaAwal;
    $selisihPct = $hargaAwal > 0 ? ($selisihRp / $hargaAwal) * 100 : 0;

    $cleanSeg = fn ($v) => trim(preg_replace('/\s+/', ' ', preg_replace('/[\\\\\/:*?"<>|]/', ' ', strtoupper((string) $v))));
    $printTitle = 'PENAWARAN NEGOSIASI PART '.trim($cleanSeg($newPart->part_name ?: $newPart->code).' '.$cleanSeg($newPart->customer_name ?: ''));
@endphp

@extends('layouts.erp', [
    'title' => $printTitle,
    'breadcrumbs' => [
        ['label' => 'Operasional'],
        ['label' => 'Marketing & CSO', 'url' => route('marketing-cso.index', ['tab' => 'new-part'])],
        ['label' => "Penawaran Negosiasi ({$newPart->code})"],
    ],
])

@section('title', $printTitle)

@section('content')
<style>
@page {
    size: A4 portrait;
    margin: 10mm;
}
@media print {
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .no-print, aside, header, #epindo-sidebar, #mobile-sidebar-backdrop, #epi-chat-fab, #epi-chat-widget, [id*="epi-chat"] { display: none !important; }
    main { padding: 0 !important; margin: 0 !important; max-width: 100% !important; width: 100% !important; }
    .print-sheet { box-shadow: none !important; border: none !important; margin: 0 !important; padding: 0 !important; max-width: 100% !important; width: 100% !important; }
    input, textarea, select { border: none !important; background: transparent !important; padding: 0 !important; box-shadow: none !important; }
}
</style>

<div class="space-y-4">
    {{-- Top Toolbar --}}
    <div class="no-print bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Arsip New Part</a>
                    <a href="{{ route('marketing-cso.new-parts.pipeline', ['part' => $newPart->id]) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Pipeline</a>
                    <span class="font-mono font-extrabold text-sm text-[#1B365D]">{{ $newPart->code }}</span>
                    <span class="font-extrabold text-sm text-slate-900">{{ $newPart->part_name }}</span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">Rev. {{ $neg['revision'] ?? '00' }}</span>
                    @if($isLocked)
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-800 text-white text-[10.5px] font-extrabold">🔒 TERKUNCI (APPROVED)</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Form Penawaran Hasil Negosiasi dibuat oleh <b>Staff Marketing</b> dan disahkan dengan tanda tangan digital <b>Kepala Divisi Marketing</b> &amp; <b>Kepala Divisi Produksi</b>.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($isLocked && !empty($canUnlockNegotiation) && $newPart->stage !== 'promoted_regular')
                    <form method="POST" action="{{ route('marketing-cso.new-parts.negotiation.unlock', $newPart) }}" onsubmit="return confirm('Buka kunci Form Negosiasi untuk revisi? Tanda tangan kedua Ka.Div perlu dilakukan ulang setelah revisi.');">
                        @csrf
                        <button type="submit" style="background:#b45309; color:#ffffff; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:800; border:none; cursor:pointer;">
                            🔓 Buka Kunci (Revisi)
                        </button>
                    </form>
                @endif
                <button type="button" onclick="window.print()" class="px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition">
                    🖨️ Cetak PDF (Portrait)
                </button>
            </div>
        </div>

        {{-- Status Tanda Tangan Dual Kepala Divisi --}}
        <div class="rounded-xl border {{ $bothSigned ? 'border-emerald-300 bg-emerald-50/80' : 'border-amber-300 bg-amber-50/80' }} p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-extrabold text-slate-800">Status Pengesahan:</span>
                <span class="px-2.5 py-0.5 rounded-full font-bold text-[11px] {{ !empty($staffSig['name']) ? 'bg-blue-100 text-blue-900' : 'bg-slate-100 text-slate-600' }}">
                    Staff Marketing: {{ !empty($staffSig['name']) ? '✓ '.$staffSig['name'] : 'Draft' }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full font-bold text-[11px] {{ $mktSigned ? 'bg-emerald-200 text-emerald-900' : 'bg-amber-200 text-amber-900' }}">
                    Ka.Div Marketing: {{ $mktSigned ? '✓ '.$mktSig['name'].' ('.$mktSig['signed_at'].')' : '⏳ Belum TTD' }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full font-bold text-[11px] {{ $prodSigned ? 'bg-emerald-200 text-emerald-900' : 'bg-amber-200 text-amber-900' }}">
                    Ka.Div Produksi: {{ $prodSigned ? '✓ '.$prodSig['name'].' ('.$prodSig['signed_at'].')' : '⏳ Belum TTD' }}
                </span>
            </div>
        </div>
    </div>

    {{-- FORM PENAWARAN HASIL NEGOSIASI (Official A4 Portrait Print Sheet) --}}
    <form method="POST" action="{{ route('marketing-cso.new-parts.negotiation.save', $newPart) }}" class="print-sheet bg-white max-w-4xl mx-auto rounded-xl border border-slate-300 shadow-sm p-6 sm:p-8 text-slate-900 text-xs space-y-5">
        @csrf

        {{-- Kop Surat --}}
        <table style="width:100%; border-collapse:collapse; border-bottom:2px solid #1B365D; padding-bottom:8px;">
            <tr>
                <td style="vertical-align:bottom; padding-bottom:8px;">
                    <div style="font-size:18px; font-weight:800; color:#1B365D;">PT. ELEKTROPLATING SUPERINDO</div>
                    <div style="font-size:10.5px; color:#475569;">ISO 9001 &amp; ISO 14001 Certified — Industrial Electroplating Specialist</div>
                </td>
                <td style="text-align:right; vertical-align:bottom; padding-bottom:8px; font-size:11px;">
                    <div style="font-weight:800; color:#1B365D;">FORM PENAWARAN HASIL NEGOSIASI</div>
                    <div style="font-family:monospace; font-size:10.5px;">No. Dok: FES-AMK-0-008-NEG</div>
                </td>
            </tr>
        </table>

        {{-- Metadata Surat & Tujuan Customer --}}
        <table style="width:100%; table-layout:fixed; border-collapse:collapse; font-size:11.5px;">
            <colgroup>
                <col style="width:52%;">
                <col style="width:48%;">
            </colgroup>
            <tr>
                <td style="vertical-align:top; padding-right:12px;">
                    <table style="width:100%; border-collapse:collapse;">
                        <tr>
                            <td style="width:95px; font-weight:700; padding:2px 0;">No. Surat</td>
                            <td style="padding:2px 0;">: <input type="text" name="no_surat" value="{{ $neg['no_surat'] ?? '' }}" required @disabled($isLocked || !$canEditStaffMkt) style="width:80%; border:1px solid #cbd5e1; border-radius:4px; padding:2px 6px; font-family:monospace; font-weight:700; font-size:11px;"></td>
                        </tr>
                        <tr>
                            <td style="font-weight:700; padding:2px 0;">Tanggal</td>
                            <td style="padding:2px 0;">: <input type="date" name="tgl_negosiasi" value="{{ $neg['tgl_negosiasi'] ?? now()->toDateString() }}" required @disabled($isLocked || !$canEditStaffMkt) style="border:1px solid #cbd5e1; border-radius:4px; padding:2px 6px; font-family:monospace; font-size:11px;"></td>
                        </tr>
                        <tr>
                            <td style="font-weight:700; padding:2px 0;">Perihal</td>
                            <td style="padding:2px 0; font-weight:700;">: Penawaran Harga Jasa Electroplating (Hasil Negosiasi)</td>
                        </tr>
                    </table>
                </td>
                <td style="vertical-align:top; padding-left:12px; border-left:1px solid #e2e8f0;">
                    <div style="font-weight:700;">Kepada Yth,</div>
                    <div style="font-size:14px; font-weight:800; color:#0f172a; margin-top:2px;">{{ $newPart->customer_name }}</div>
                    <div style="margin-top:4px; display:flex; align-items:center; gap:4px;">
                        <span style="font-weight:700;">Up.</span>
                        <input type="text" name="pic_customer" value="{{ $neg['pic_customer'] ?? '-' }}" placeholder="Nama PIC Customer" @disabled($isLocked || !$canEditStaffMkt) style="flex:1; border:1px solid #cbd5e1; border-radius:4px; padding:2px 6px; font-size:11px;">
                    </div>
                </td>
            </tr>
        </table>

        <p style="font-size:11.5px; line-height:1.5;">
            Dengan hormat,<br>
            Menindaklanjuti hasil negosiasi harga jasa proses electroplating antara pihak <b>{{ $newPart->customer_name }}</b> dengan <b>PT. Elektroplating Superindo</b>, bersama ini kami sampaikan <b>Harga Deal Terakhir</b> dengan rincian sebagai berikut:
        </p>

        {{-- Tabel Rincian Harga Hasil Negosiasi --}}
        <table style="width:100%; border-collapse:collapse; border:2px solid #000; font-size:11px;">
            <thead>
                <tr style="background:#1B365D; color:#fff; text-align:center; font-weight:700;">
                    <th style="border:1px solid #000; padding:6px 4px; width:32px;">No</th>
                    <th style="border:1px solid #000; padding:6px; text-align:left;">Nama Part / No. Part</th>
                    <th style="border:1px solid #000; padding:6px; text-align:left;">Spesifikasi &amp; Line</th>
                    <th style="border:1px solid #000; padding:6px; width:105px;">Est. Order/Bln</th>
                    <th style="border:1px solid #000; padding:6px; width:115px;">Harga Penawaran Awal</th>
                    <th style="border:1px solid #000; padding:6px; width:115px;">Permintaan Customer</th>
                    <th style="border:1px solid #000; padding:6px; width:130px; background:#047857;">Harga Deal Terakhir (Rp/pcs)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="border:1px solid #000; padding:8px 4px; text-align:center; font-weight:700;">1</td>
                    <td style="border:1px solid #000; padding:8px 6px;">
                        <div style="font-weight:800; font-size:12px;">{{ $newPart->part_name }}</div>
                        <div style="font-family:monospace; font-size:10px; color:#475569;">{{ $newPart->part_no ?: $newPart->code }} ({{ $newPart->code }})</div>
                    </td>
                    <td style="border:1px solid #000; padding:8px 6px;">
                        <div style="font-weight:700;">Line {{ $newPart->standar_line }} · {{ $newPart->warna ?: '-' }} {{ $newPart->mikron }} µm</div>
                        <div style="font-size:10px; color:#475569;">{{ $newPart->spesifikasi ?: '-' }} · {{ $newPart->luas_dm2 }} dm²</div>
                    </td>
                    <td style="border:1px solid #000; padding:6px; text-align:right;">
                        <input type="number" min="0" step="1" name="est_order_bln" value="{{ (int) ($neg['est_order_bln'] ?? 0) }}" @disabled($isLocked || !$canEditStaffMkt)
                               style="width:100%; text-align:right; font-family:monospace; border:1px solid #cbd5e1; border-radius:4px; padding:3px 5px; font-size:11px;">
                        <div style="font-size:9.5px; color:#64748b; margin-top:2px;">pcs/bln</div>
                    </td>
                    <td style="border:1px solid #000; padding:6px; text-align:right;">
                        <input type="number" min="0" step="1" name="harga_awal" id="negHargaAwal" value="{{ round($hargaAwal) }}" required @disabled($isLocked || !$canEditStaffMkt)
                               style="width:100%; text-align:right; font-family:monospace; border:1px solid #cbd5e1; border-radius:4px; padding:3px 5px; font-size:11px;">
                    </td>
                    <td style="border:1px solid #000; padding:6px; text-align:right;">
                        <input type="number" min="0" step="1" name="harga_request_customer" value="{{ $hargaReq !== null ? round($hargaReq) : '' }}" placeholder="Opsional" @disabled($isLocked || !$canEditStaffMkt)
                               style="width:100%; text-align:right; font-family:monospace; border:1px solid #cbd5e1; border-radius:4px; padding:3px 5px; font-size:11px;">
                    </td>
                    <td style="border:1px solid #000; padding:6px; text-align:right; background:#ecfdf5;">
                        <input type="number" min="1" step="1" name="harga_deal_terakhir" id="negHargaDeal" value="{{ round($hargaDeal) }}" required @disabled($isLocked || !$canEditStaffMkt)
                               style="width:100%; text-align:right; font-family:monospace; font-weight:800; font-size:13px; color:#065f46; border:1.5px solid #059669; border-radius:4px; padding:4px 6px; background:#fff;">
                        <div id="negSelisihLabel" style="font-size:9.5px; font-family:monospace; font-weight:700; margin-top:3px; color:{{ $selisihRp < 0 ? '#b45309' : '#047857' }};">
                            Selisih: {{ $selisihRp >= 0 ? '+' : '' }}Rp {{ number_format($selisihRp, 0, ',', '.') }} ({{ number_format($selisihPct, 1, ',', '.') }}%)
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- Catatan Hasil Negosiasi --}}
        <div>
            <div style="font-weight:800; margin-bottom:4px; font-size:11px;">Catatan / Kronologi Hasil Negosiasi :</div>
            <textarea name="catatan_negosiasi" rows="2" @disabled($isLocked || !$canEditStaffMkt) placeholder="Contoh: Customer meminta penyesuaian harga karena volume order naik menjadi 20.000 pcs/bulan..."
                      style="width:100%; border:1px solid #cbd5e1; border-radius:6px; padding:6px 8px; font-size:11px;">{{ $neg['catatan_negosiasi'] ?? '' }}</textarea>
        </div>

        {{-- Syarat & Ketentuan (Editable oleh Staff Marketing) --}}
        <div>
            <div style="font-weight:800; margin-bottom:4px; font-size:11px;">Syarat &amp; Ketentuan Penawaran Hasil Negosiasi :</div>
            <textarea name="syarat_ketentuan" rows="5" @disabled($isLocked || !$canEditStaffMkt)
                      style="width:100%; border:1px solid #cbd5e1; border-radius:6px; padding:6px 8px; font-size:11px; line-height:1.45;">{{ $neg['syarat_ketentuan'] ?? '' }}</textarea>
        </div>

        @if(!$isLocked && $canEditStaffMkt)
            <div class="no-print flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1B365D] hover:bg-[#142947] text-white font-extrabold text-xs transition">
                    💾 Simpan Form Penawaran Negosiasi (Staff Marketing)
                </button>
            </div>
        @endif

        {{-- 3 Kolom Tanda Tangan: Dibuat (Staff Marketing) | Disetujui (Ka.Div Marketing) | Disetujui (Ka.Div Produksi) --}}
        <table style="width:100%; table-layout:fixed; border-collapse:collapse; border:2px solid #000; margin-top:12px; text-align:center; font-size:11px;">
            <colgroup>
                <col style="width:33.33%;">
                <col style="width:33.33%;">
                <col style="width:33.34%;">
            </colgroup>
            <thead>
                <tr style="background:#f1f5f9; font-weight:800;">
                    <th style="border-right:1px solid #000; border-bottom:1px solid #000; padding:6px;">Dibuat oleh</th>
                    <th style="border-right:1px solid #000; border-bottom:1px solid #000; padding:6px;">Disetujui oleh</th>
                    <th style="border-bottom:1px solid #000; padding:6px;">Disetujui oleh</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    {{-- 1. Staff Marketing --}}
                    <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:105px; padding:8px; vertical-align:middle;">
                        @if(!empty($staffSig['name']))
                            <div style="font-size:10px; font-weight:800; color:#1d4ed8;">✓ DIBUAT</div>
                            <div style="font-weight:800; font-size:12px; margin-top:6px;">{{ $staffSig['name'] }}</div>
                            <div style="font-size:9.5px; font-family:monospace; color:#475569; margin-top:2px;">{{ $staffSig['signed_at'] ?? '' }}</div>
                        @else
                            <span style="color:#94a3b8; font-style:italic; font-size:10.5px;">Belum disimpan oleh Staff Marketing</span>
                        @endif
                    </td>

                    {{-- 2. Kepala Divisi Marketing --}}
                    <td style="border-right:1px solid #000; border-bottom:1px solid #000; height:105px; padding:8px; vertical-align:middle; {{ $mktSigned ? 'background:#ecfdf5;' : 'background:#fffbeb;' }}">
                        @if($mktSigned && !empty($mktSig['signature_image']))
                            <img src="{{ $mktSig['signature_image'] }}" alt="TTD Ka.Div Marketing" style="max-height:52px; max-width:100%; margin:0 auto; object-fit:contain;">
                            <div style="font-weight:800; font-size:11px; margin-top:3px;">{{ $mktSig['name'] }}</div>
                            <div style="font-size:9px; font-family:monospace; color:#047857;">{{ $mktSig['signed_at'] }}</div>
                            <div style="font-size:8.5px; font-family:monospace; color:#64748b;">Hash: {{ $mktSig['signature_hash'] ?? '-' }}</div>
                        @else
                            <div style="font-size:10px; color:#b45309; font-style:italic; margin-bottom:8px;">Menunggu TTD Digital</div>
                            @if($canSignKaDivMarketing)
                                <button type="button" data-open-neg-sign="ka_div_marketing" data-slot-title="Kepala Divisi Marketing"
                                        class="no-print px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[10.5px] font-extrabold transition">
                                    ✍️ TTD Digital Ka.Div Marketing
                                </button>
                            @else
                                <span style="font-size:9.5px; color:#64748b;">🔒 Khusus Ka.Div Marketing</span>
                            @endif
                        @endif
                    </td>

                    {{-- 3. Kepala Divisi Produksi --}}
                    <td style="border-bottom:1px solid #000; height:105px; padding:8px; vertical-align:middle; {{ $prodSigned ? 'background:#ecfdf5;' : 'background:#fffbeb;' }}">
                        @if($prodSigned && !empty($prodSig['signature_image']))
                            <img src="{{ $prodSig['signature_image'] }}" alt="TTD Ka.Div Produksi" style="max-height:52px; max-width:100%; margin:0 auto; object-fit:contain;">
                            <div style="font-weight:800; font-size:11px; margin-top:3px;">{{ $prodSig['name'] }}</div>
                            <div style="font-size:9px; font-family:monospace; color:#047857;">{{ $prodSig['signed_at'] }}</div>
                            <div style="font-size:8.5px; font-family:monospace; color:#64748b;">Hash: {{ $prodSig['signature_hash'] ?? '-' }}</div>
                        @else
                            <div style="font-size:10px; color:#b45309; font-style:italic; margin-bottom:8px;">Menunggu TTD Digital</div>
                            @if($canSignKaDivProduksi)
                                <button type="button" data-open-neg-sign="ka_div_produksi" data-slot-title="Kepala Divisi Produksi"
                                        class="no-print px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[10.5px] font-extrabold transition">
                                    ✍️ TTD Digital Ka.Div Produksi
                                </button>
                            @else
                                <span style="font-size:9.5px; color:#64748b;">🔒 Khusus Ka.Div Produksi</span>
                            @endif
                        @endif
                    </td>
                </tr>
                <tr style="background:#f8fafc; font-weight:800; font-size:10.5px;">
                    <td style="border-right:1px solid #000; padding:5px;">Staff Marketing</td>
                    <td style="border-right:1px solid #000; padding:5px;">Kepala Divisi Marketing</td>
                    <td style="padding:5px;">Kepala Divisi Produksi</td>
                </tr>
            </tbody>
        </table>

        <div style="border-top:1px solid #cbd5e1; padding-top:6px; display:flex; justify-content:space-between; font-size:10px; color:#64748b;">
            <span>FES-AMK-0-008-NEG — Jl. Karet 3 Blok H No. 24 Delta Silicon 2 Lippo Cikarang Bekasi 17532</span>
            <span>PT. Elektroplating Superindo</span>
        </div>
    </form>
</div>

{{-- Modal Tanda Tangan Digital Ka.Div Marketing / Ka.Div Produksi --}}
@if($canSignKaDivMarketing || $canSignKaDivProduksi)
<div id="negSignModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-5 border border-slate-200 space-y-3.5">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
            <div>
                <h3 id="negSignModalTitle" class="text-sm font-extrabold text-slate-900">✍️ Tanda Tangan Digital</h3>
                <p class="text-[11px] text-slate-500">Pengesahan Harga Deal Terakhir: <b class="text-emerald-700">Rp {{ number_format($hargaDeal, 0, ',', '.') }} / pcs</b></p>
            </div>
            <button type="button" id="btnCloseNegSign" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600">✕</button>
        </div>

        <form method="POST" action="{{ route('marketing-cso.new-parts.negotiation.sign', $newPart) }}" id="formNegSign" class="space-y-3 text-xs">
            @csrf
            <input type="hidden" name="slot" id="negSignSlotInput">
            <input type="hidden" name="signature_image" id="negSignImgInput">

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-bold text-slate-700">Goreskan Tanda Tangan Digital *</label>
                    <button type="button" id="btnClearNegSig" class="text-[11px] font-bold text-red-600 hover:underline">Bersihkan</button>
                </div>
                <div class="border-2 border-dashed border-slate-300 rounded-xl bg-slate-50 overflow-hidden">
                    <canvas id="negSigCanvas" width="380" height="130" class="w-full h-32 cursor-crosshair block touch-none"></canvas>
                </div>
                <p id="negSigErr" class="text-[11px] text-red-600 font-semibold mt-1 hidden">Silakan goreskan tanda tangan digital terlebih dahulu.</p>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Catatan Persetujuan (opsional)</label>
                <input type="text" name="sign_notes" placeholder="Catatan persetujuan harga deal..." class="w-full px-3 py-1.5 border border-slate-300 rounded-lg text-xs">
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" id="btnCancelNegSign" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold text-xs">
                    ✍️ Sahkan TTD Digital
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
(function () {
    // Live selisih calculation
    const inpAwal = document.getElementById('negHargaAwal');
    const inpDeal = document.getElementById('negHargaDeal');
    const lblSel = document.getElementById('negSelisihLabel');
    function updateSelisih() {
        if (!inpAwal || !inpDeal || !lblSel) return;
        const awal = parseFloat(inpAwal.value) || 0;
        const deal = parseFloat(inpDeal.value) || 0;
        const diff = deal - awal;
        const pct = awal > 0 ? (diff / awal) * 100 : 0;
        const sign = diff >= 0 ? '+' : '-';
        lblSel.textContent = `Selisih: ${sign}Rp ${Math.abs(Math.round(diff)).toLocaleString('id-ID')} (${pct.toFixed(1).replace('.', ',')}%)`;
        lblSel.style.color = diff < 0 ? '#b45309' : '#047857';
    }
    if (inpAwal) inpAwal.addEventListener('input', updateSelisih);
    if (inpDeal) inpDeal.addEventListener('input', updateSelisih);

    // Signature Modal
    const modal = document.getElementById('negSignModal');
    const canvas = document.getElementById('negSigCanvas');
    const form = document.getElementById('formNegSign');
    const slotInput = document.getElementById('negSignSlotInput');
    const imgInput = document.getElementById('negSignImgInput');
    const titleEl = document.getElementById('negSignModalTitle');
    const errEl = document.getElementById('negSigErr');
    if (!modal || !canvas || !form) return;

    const ctx = canvas.getContext('2d');
    let drawing = false;
    let hasInk = false;
    const defaultSig = @json($defaultSignatureImage ?? null);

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

    document.querySelectorAll('[data-open-neg-sign]').forEach(btn => {
        btn.addEventListener('click', () => {
            slotInput.value = btn.dataset.openNegSign;
            if (titleEl) titleEl.textContent = `✍️ Tanda Tangan Digital — ${btn.dataset.slotTitle}`;
            clearPad();
            loadDefaultSig();
            modal.classList.remove('hidden');
        });
    });

    ['btnCloseNegSign', 'btnCancelNegSign'].forEach(id => {
        const b = document.getElementById(id);
        if (b) b.addEventListener('click', () => modal.classList.add('hidden'));
    });
    const clearBtn = document.getElementById('btnClearNegSig');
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
@endsection
