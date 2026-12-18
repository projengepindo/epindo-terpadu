@extends('layouts.erp')

@section('title', 'Form Permintaan Pembuatan Jig — '.$newPart->code)

@section('content')
@php
    $status = $jigRequest['status'] ?? 'draft';
    $isClosed = $status === 'closed';
    $budgetVal = (float) ($jigRequest['budget_rp'] ?? 0);
    $actualVal = is_numeric($jigRequest['actual_cost_rp'] ?? null) ? (float) $jigRequest['actual_cost_rp'] : null;
    $variance = ($actualVal !== null && $budgetVal > 0) ? ($budgetVal - $actualVal) : null;
    $hasEvidence = ! empty($jigRequest['evidence_path']);
    $isEvidenceImg = $hasEvidence && str_starts_with((string) ($jigRequest['evidence_mime'] ?? ''), 'image/');
@endphp

<style>
    @media print {
        .no-print, nav, aside, header { display: none !important; }
        body { background: #fff !important; }
        .print-card { border: 2px solid #000 !important; box-shadow: none !important; }
    }
</style>

<div class="space-y-4 max-w-5xl mx-auto">
    {{-- HEADER & TOOLBAR --}}
    <div class="bg-white border-2 border-slate-900 rounded-lg p-3.5 flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 bg-slate-900 text-white font-mono text-[10px] font-bold">FES-AMK-JIG-01</span>
                <span class="font-mono text-xs font-extrabold text-indigo-800">{{ $jigRequest['request_no'] }}</span>
                @if($isClosed)
                    <span style="padding:2px 8px; border-radius:4px; background:#0f172a; color:#ffffff; font-size:10px; font-weight:800;">🔒 CLOSED — SELESAI</span>
                @elseif($status === 'open')
                    <span style="padding:2px 8px; border-radius:4px; background:#fef3c7; color:#92400e; border:1px solid #fcd34d; font-size:10px; font-weight:800;">⏳ OPEN — MENUNGGU REALISASI ENGINEERING</span>
                @else
                    <span style="padding:2px 8px; border-radius:4px; background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; font-size:10px; font-weight:800;">DRAFT — BELUM DIKIRIM</span>
                @endif
            </div>
            <h1 class="text-base font-extrabold text-slate-900 mt-1">Form Permintaan Pembuatan Jig (Marketing → Engineering)</h1>
            <p class="text-[11px] text-slate-500">Part: <strong>{{ $newPart->code }} · {{ $newPart->part_name }}</strong> ({{ $newPart->customer_name }} · Line {{ $newPart->standar_line }})</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="window.print()"
                    style="background:#047857; color:#ffffff; border:none; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:800; cursor:pointer;">
                🖨️ Cetak Form
            </button>
            @if($isClosed && !empty($canReopen))
                <form method="POST" action="{{ route('marketing-cso.new-parts.jig-request.reopen', $newPart) }}" class="inline">
                    @csrf
                    <button type="submit" onclick="return confirm('Buka kembali aktivitas pembuatan Jig untuk revisi?')"
                            style="background:#dc2626; color:#ffffff; border:none; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:800; cursor:pointer;">
                        🔓 Buka Kembali
                    </button>
                </form>
            @endif
            <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}"
               style="background:#0f172a; color:#ffffff; padding:6px 12px; border-radius:5px; font-size:12px; font-weight:800; text-decoration:none;">
                ← Kembali ke Daftar New Part
            </a>
        </div>
    </div>

    {{-- FLASH MESSAGES --}}
    @if(session('success'))
        <div class="px-4 py-2.5 rounded border-l-4 border-emerald-600 bg-emerald-50 text-emerald-900 text-xs font-semibold flex items-center justify-between no-print">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 font-bold">×</button>
        </div>
    @endif
    @if(session('error'))
        <div class="px-4 py-2.5 rounded border-l-4 border-rose-600 bg-rose-50 text-rose-900 text-xs font-semibold no-print">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="px-4 py-2.5 rounded border-l-4 border-rose-600 bg-rose-50 text-rose-900 text-xs font-semibold no-print">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- KOP DOKUMEN & RINGKASAN PART (CBD) --}}
    <div class="bg-white border-2 border-slate-900 rounded-lg overflow-hidden print-card">
        <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
            <colgroup>
                <col style="width:18%;">
                <col style="width:54%;">
                <col style="width:28%;">
            </colgroup>
            <tr>
                <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:8px;">
                    <div style="font-size:16px; font-weight:900; letter-spacing:1px;">EPINDO</div>
                    <div style="font-size:9.5px; font-weight:700; border-top:1px solid #0f172a; margin-top:4px; padding-top:2px;">ISO 9001</div>
                </td>
                <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:8px;">
                    <div style="font-size:14px; font-weight:900;">FORM PERMINTAAN PEMBUATAN JIG</div>
                    <div style="font-size:10.5px; font-weight:700; color:#334155; margin-top:2px;">DIVISI MARKETING → DIVISI ENGINEERING</div>
                </td>
                <td style="border-bottom:1px solid #0f172a; padding:6px 10px; font-size:10.5px;">
                    <div><strong>No. Form:</strong> <span class="font-mono font-bold">{{ $jigRequest['request_no'] }}</span></div>
                    <div><strong>Kode Dok:</strong> <span class="font-mono">FES-AMK-JIG-01</span></div>
                    <div><strong>Status:</strong> <strong class="uppercase">{{ $status }}</strong></div>
                </td>
            </tr>
        </table>

        <div class="p-3 bg-slate-50 border-b border-slate-300 grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
            <div><span class="text-[10px] font-bold text-slate-500 block">Kode / Customer</span><strong>{{ $newPart->code }}</strong> · {{ $newPart->customer_name }}</div>
            <div><span class="text-[10px] font-bold text-slate-500 block">Nama Part &amp; Part No</span><strong>{{ $newPart->part_name }}</strong> <span class="font-mono text-[10px] text-slate-500">({{ $newPart->part_no ?: '-' }})</span></div>
            <div><span class="text-[10px] font-bold text-slate-500 block">Line &amp; Spesifikasi</span><strong class="font-mono text-blue-800">{{ $newPart->standar_line }}</strong> · {{ $newPart->warna ?: '-' }} {{ $newPart->mikron }}µm</div>
            <div><span class="text-[10px] font-bold text-slate-500 block">Target Maspro (CBD)</span><strong class="font-mono">{{ $cbdMeta['target_masspro'] ?? '-' }}</strong>@if(!empty($cbdMeta['forecast_bln'])) <span class="text-[10px] text-slate-500">({{ number_format((int) $cbdMeta['forecast_bln'], 0, ',', '.') }} pcs/bln)</span>@endif</div>
        </div>

        {{-- BAGIAN 1: PENGAJUAN PERMINTAAN OLEH MARKETING KEPADA ENGINEERING --}}
        <div class="p-4 border-b-2 border-slate-900 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                <div>
                    <h2 class="text-xs font-extrabold uppercase text-blue-900">1. Permintaan Pembuatan Jig (Diisi oleh Marketing)</h2>
                    <p class="text-[11px] text-slate-500">Tentukan target selesai, jumlah jig, pemilik investasi, dan budget pembuatan jig untuk dikerjakan oleh Engineering.</p>
                </div>
                @if(!empty($jigRequest['requested_by']))
                    <span class="text-[10px] font-mono text-slate-600 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded">
                        Diajukan: <strong>{{ $jigRequest['requested_by'] }}</strong> ({{ $jigRequest['requested_at'] }})
                    </span>
                @endif
            </div>

            <form method="POST" action="{{ route('marketing-cso.new-parts.jig-request.marketing', $newPart) }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Tanggal Permintaan *</label>
                        <input type="date" name="request_date" value="{{ old('request_date', $jigRequest['request_date']) }}" required @disabled($isClosed)
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono bg-white">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Pemilik Investasi Jig *</label>
                        <select name="jig_owner" required @disabled($isClosed) class="w-full px-2.5 py-1.5 border border-blue-300 rounded font-bold bg-blue-50/40 text-slate-900">
                            <option value="PT. ELEKTROPLATING SUPERINDO" @selected(old('jig_owner', $jigRequest['jig_owner']) === 'PT. ELEKTROPLATING SUPERINDO')>Investasi oleh PT. ELEKTROPLATING SUPERINDO</option>
                            <option value="Customer" @selected(old('jig_owner', $jigRequest['jig_owner']) === 'Customer')>Investasi oleh Customer</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Jumlah Jig (Unit) *</label>
                        <input type="number" name="qty_requested" min="1" value="{{ old('qty_requested', $jigRequest['qty_requested']) }}" required @disabled($isClosed)
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono font-bold bg-white">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-rose-700 mb-1">Target Selesai *</label>
                        <input type="date" name="target_date" value="{{ old('target_date', $jigRequest['target_date']) }}" required @disabled($isClosed)
                               class="w-full px-2.5 py-1.5 border border-rose-300 rounded font-mono font-bold bg-rose-50/30">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-emerald-800 mb-1">Budget Pembuatan Jig (Rp) *</label>
                        <input type="number" name="budget_rp" min="0" step="1000" value="{{ old('budget_rp', $jigRequest['budget_rp']) }}" required @disabled($isClosed)
                               placeholder="mis. 5000000"
                               class="w-full px-2.5 py-1.5 border border-emerald-300 rounded font-mono font-extrabold text-emerald-900 bg-emerald-50/40">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Spesifikasi / Catatan Kebutuhan Jig (Marketing)</label>
                        <input type="text" name="marketing_notes" value="{{ old('marketing_notes', $jigRequest['marketing_notes']) }}" @disabled($isClosed)
                               placeholder="mis. Material stainless / tembaga, kapasitas kait per hanger, coating plastisol, dll..."
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">
                    </div>
                </div>

                @if(! $isClosed && !empty($canEditMarketing))
                    <div class="flex justify-end no-print">
                        <button type="submit"
                                style="background:#1d4ed8; color:#ffffff; border:1px solid #1e40af; padding:7px 16px; border-radius:5px; font-size:12px; font-weight:800; cursor:pointer;">
                            📩 Simpan &amp; Kirim Permintaan ke Engineering
                        </button>
                    </div>
                @endif
            </form>
        </div>

        {{-- BAGIAN 2: REALISASI & CLOSING AKTIVITAS OLEH ENGINEERING --}}
        <div class="p-4 space-y-3 bg-slate-50/40">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                <div>
                    <h2 class="text-xs font-extrabold uppercase text-emerald-900">2. Realisasi Pembuatan Jig &amp; Closing Aktivitas (Diisi oleh Engineering)</h2>
                    <p class="text-[11px] text-slate-500">Engineering mengisi tanggal selesai aktual, jumlah unit jadi, biaya realisasi, dan wajib melampirkan file <strong>PDF atau Gambar</strong> untuk melakukan <strong>Closing</strong>.</p>
                </div>
                @if(!empty($jigRequest['closed_by']))
                    <span style="padding:3px 10px; border-radius:4px; background:#0f172a; color:#ffffff; font-size:10px; font-weight:800;">
                        🔒 CLOSED oleh {{ $jigRequest['closed_by'] }} ({{ $jigRequest['closed_at'] }})
                    </span>
                @elseif(!empty($jigRequest['realized_by']))
                    <span class="text-[10px] font-mono text-slate-600 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded">
                        Update terakhir: <strong>{{ $jigRequest['realized_by'] }}</strong> ({{ $jigRequest['realized_at'] }})
                    </span>
                @endif
            </div>

            <form method="POST" action="{{ route('marketing-cso.new-parts.jig-request.engineering', $newPart) }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Tanggal Realisasi Selesai</label>
                        <input type="date" name="realisasi_date" value="{{ old('realisasi_date', $jigRequest['realisasi_date']) }}" @disabled($isClosed)
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono bg-white">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Jumlah Jig Terealisasi (Unit)</label>
                        <input type="number" name="qty_realisasi" min="1" value="{{ old('qty_realisasi', $jigRequest['qty_realisasi']) }}" @disabled($isClosed)
                               placeholder="mis. {{ $jigRequest['qty_requested'] }}"
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono font-bold bg-white">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Biaya Aktual Realisasi (Rp)</label>
                        <input type="number" name="actual_cost_rp" min="0" step="1000" value="{{ old('actual_cost_rp', $jigRequest['actual_cost_rp']) }}" @disabled($isClosed)
                               placeholder="mis. 4750000"
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono font-bold bg-white">
                        @if($variance !== null)
                            <div class="text-[10px] font-mono font-bold mt-1 {{ $variance >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $variance >= 0 ? '✓ Hemat Rp '.number_format($variance, 0, ',', '.') : '⚠ Over Budget Rp '.number_format(abs($variance), 0, ',', '.') }}
                            </div>
                        @endif
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Vendor / Workshop Pelaksana</label>
                        <input type="text" name="vendor_or_pic" value="{{ old('vendor_or_pic', $jigRequest['vendor_or_pic']) }}" @disabled($isClosed)
                               placeholder="Workshop Internal / Nama Vendor..."
                               class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Catatan Realisasi Engineering</label>
                    <textarea name="engineering_notes" rows="2" @disabled($isClosed) placeholder="Catatan hasil pembuatan jig, hasil uji coba gantung part, modifikasi, dll..."
                              class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">{{ old('engineering_notes', $jigRequest['engineering_notes']) }}</textarea>
                </div>

                {{-- KOLOM UPLOAD FILE PDF / GAMBAR UNTUK CLOSING AKTIVITAS --}}
                <div class="p-3 rounded-lg border-2 border-dashed {{ $hasEvidence ? 'border-emerald-400 bg-emerald-50/40' : 'border-indigo-300 bg-indigo-50/30' }} space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <label class="block text-xs font-extrabold text-slate-800">
                                📎 Lampiran Bukti Closing Pembuatan Jig (PDF atau Gambar) <span class="text-rose-600">* Wajib saat Closing</span>
                            </label>
                            <p class="text-[10.5px] text-slate-500">Unggah foto fisik jig selesai, berita acara serah terima, atau dokumen PDF (maks. 10 MB · JPG/PNG/WEBP/PDF).</p>
                        </div>
                        @if($hasEvidence)
                            <a href="{{ route('marketing-cso.new-parts.jig-request.evidence', $newPart) }}" target="_blank"
                               style="background:#0f172a; color:#ffffff; padding:5px 12px; border-radius:4px; font-size:11px; font-weight:700; text-decoration:none;">
                                🔍 Buka Bukti: {{ $jigRequest['evidence_name'] ?: 'File Bukti' }}
                            </a>
                        @endif
                    </div>

                    @if($isEvidenceImg)
                        <div class="pt-1">
                            <img src="{{ route('marketing-cso.new-parts.jig-request.evidence', $newPart) }}" alt="Bukti Pembuatan Jig"
                                 class="max-h-48 rounded border border-slate-300 bg-white p-1">
                        </div>
                    @endif

                    @if(! $isClosed)
                        <input type="file" name="closing_evidence" accept=".pdf,.jpg,.jpeg,.png,.webp"
                               class="w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded file:border-0 file:text-xs file:font-bold file:bg-slate-900 file:text-white hover:file:bg-slate-800">
                    @endif
                </div>

                @if(! $isClosed && !empty($canEditEngineering))
                    <div class="flex flex-wrap justify-end gap-2 pt-1 no-print">
                        <button type="submit" name="action_mode" value="progress"
                                style="background:#f1f5f9; color:#0f172a; border:1px solid #94a3b8; padding:7px 14px; border-radius:5px; font-size:12px; font-weight:700; cursor:pointer;">
                            💾 Simpan Progress Realisasi
                        </button>
                        <button type="submit" name="action_mode" value="close"
                                style="background:#047857; color:#ffffff; border:1px solid #065f46; padding:7px 16px; border-radius:5px; font-size:12px; font-weight:800; cursor:pointer;">
                            ✅ Closing Aktivitas Pembuatan Jig
                        </button>
                    </div>
                @endif
            </form>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; padding:5px 12px; background:#f8fafc; border-top:1px solid #0f172a; font-size:10px; font-weight:700; color:#334155;">
            <span class="font-mono">FES-AMK-JIG-01</span>
            <span>PT. Elektroplating Superindo</span>
        </div>
    </div>
</div>
@endsection
