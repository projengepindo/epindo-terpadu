@extends('layouts.erp')

@section('title', 'Tambah New Part — Terima Gambar / Sample (Tahap a)')

@section('content')
@php
    $lineLabels = [
        'PZ6' => 'PZ6 — Line Zinc Rack 6',
        'PZIR' => 'PZIR — Line Zinc Iron Rack',
        'PN1' => 'PN1 — Line Nickel Chrome',
        'PBR' => 'PBR — Line Zinc Barrel',
        'PHC' => 'PHC — Line Hard Chrome',
        'PEN' => 'PEN — Line Electroless Nickel',
    ];
    $oldLine = strtoupper((string) old('standar_line', ''));
    $oldWarna = (string) old('warna', '');
@endphp

<div class="max-w-3xl mx-auto space-y-4">
    {{-- HEADER + TOMBOL KEMBALI --}}
    <div class="bg-white border-2 border-slate-900 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono text-[10px] font-bold">TAHAP a</span>
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">MARKETING &amp; CSO · NEW PART → CBD</span>
            </div>
            <h1 class="text-base font-extrabold text-slate-900 mt-1">Tambah New Part — Terima Gambar / Sample</h1>
            <p class="text-[11px] text-slate-500">Pilih <strong>Line Produksi</strong> di awal agar pilihan warna otomatis menyesuaikan. Penambahan part baru untuk perhitungan <strong>CBD</strong> dilakukan melalui form ini.</p>
        </div>
        <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}"
           style="background:#0f172a; color:#ffffff; padding:6px 14px; border-radius:6px; font-size:12px; font-weight:800; text-decoration:none;">
            ← Kembali ke Daftar New Part
        </a>
    </div>

    @if($errors->any())
        <div class="px-4 py-2.5 rounded border-l-4 border-rose-600 bg-rose-50 text-rose-900 text-xs font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- FORM 2a: TERIMA GAMBAR / SAMPLE NEW PART --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-5 shadow-2xs space-y-3">
        <form method="POST" action="{{ route('marketing-cso.new-parts.store') }}" enctype="multipart/form-data" class="space-y-3.5 text-xs">
            @csrf

            {{-- LANGKAH 1 PALING AWAL: PILIH LINE PRODUKSI --}}
            <div class="p-3.5 rounded-xl border-2 border-blue-300 bg-blue-50/60 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="npLineSelect" class="font-extrabold text-blue-950 text-xs uppercase tracking-wide">
                        1. Pilih Line Produksi Terlebih Dahulu <span class="text-red-600">*</span>
                    </label>
                    <span class="text-[10px] font-semibold text-blue-800">Pilihan warna di bawah otomatis mengikuti line yang dipilih</span>
                </div>
                <select name="standar_line" id="npLineSelect" required
                        class="w-full px-3 py-2 border-2 border-blue-400 rounded-lg font-extrabold text-slate-900 bg-white text-xs">
                    <option value="">-- Pilih Line Produksi --</option>
                    @foreach($lineLabels as $lnCode => $lnLabel)
                        <option value="{{ $lnCode }}" @selected($oldLine === $lnCode)>{{ $lnLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Kode Cust</label>
                    <input type="text" name="customer_code" value="{{ old('customer_code') }}" placeholder="YSI / KMR" class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-600 mb-1">Nama Customer *</label>
                    <input type="text" name="customer_name" value="{{ old('customer_name') }}" required placeholder="PT ..." class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Nama Part *</label>
                    <input type="text" name="part_name" value="{{ old('part_name') }}" required class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Part No / Drawing Ref</label>
                    <input type="text" name="part_no" value="{{ old('part_no') }}" placeholder="DRW-..." class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div class="sm:col-span-2">
                    <label for="npWarnaSelect" class="block font-bold text-slate-600 mb-1">
                        Warna (Sesuai Line) *
                    </label>
                    <select name="warna" id="npWarnaSelect" required disabled
                            class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-bold bg-slate-50 text-slate-800">
                        <option value="">-- Pilih Line Produksi terlebih dahulu --</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Mikron *</label>
                    <input type="number" step="0.1" min="0.1" name="mikron" value="{{ old('mikron', 8) }}" required class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Luas (dm²) *</label>
                    <input type="number" step="0.01" min="0" name="luas_dm2" value="{{ old('luas_dm2', 1.5) }}" required class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tgl Terima Gambar *</label>
                    <input type="date" name="tgl_terima_gambar" value="{{ old('tgl_terima_gambar', now()->toDateString()) }}" required class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-600 mb-1">Spesifikasi Teknis</label>
                    <input type="text" name="spesifikasi" value="{{ old('spesifikasi') }}" placeholder="Spesifikasi teknis (material, SST, dll)" class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>

            <div class="p-3 rounded-lg border-2 border-dashed border-blue-300 bg-blue-50/40 space-y-2">
                <label for="newPartImageInput" class="block font-extrabold text-slate-700">
                    📷 Lampiran Gambar / Foto Part <span class="text-red-600">*</span> <span class="font-normal text-slate-500">(Wajib — JPG/PNG/WEBP, maks. 5 MB)</span>
                </label>
                <input type="file" id="newPartImageInput" name="part_image" accept="image/*" required
                       class="w-full text-[11px] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#1B365D] file:text-white hover:file:bg-[#142947]">
                @error('part_image')
                    <p class="text-[11px] font-bold text-red-600">{{ $message }}</p>
                @enderror
                <div id="newPartImagePreviewWrap" class="hidden pt-1">
                    <img id="newPartImagePreview" src="" alt="Preview Foto Part" class="max-h-44 rounded-lg border border-slate-300 object-contain bg-white p-1">
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-200">
                <a href="{{ route('marketing-cso.index', ['tab' => 'new-part']) }}"
                   style="background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; padding:8px 16px; border-radius:6px; font-size:12px; font-weight:700; text-decoration:none;">
                    Batal
                </a>
                <button type="submit"
                        style="background:#047857; color:#ffffff; border:1px solid #065f46; padding:8px 20px; border-radius:6px; font-size:12px; font-weight:800; cursor:pointer;">
                    💾 Simpan Penerimaan Gambar (a)
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const COLORS_BY_LINE = @json($colorsByLine ?? []);
    const INITIAL_WARNA = @json($oldWarna);

    const lineSel = document.getElementById('npLineSelect');
    const warnaSel = document.getElementById('npWarnaSelect');

    function populateColorsForLine(lineCode, preferredColor) {
        if (!warnaSel) return;
        const ln = String(lineCode || '').toUpperCase().trim();
        const colors = COLORS_BY_LINE[ln] || [];

        warnaSel.innerHTML = '';
        if (!ln || colors.length === 0) {
            warnaSel.disabled = true;
            warnaSel.style.background = '#f8fafc';
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Pilih Line Produksi terlebih dahulu --';
            warnaSel.appendChild(opt);
            return;
        }

        warnaSel.disabled = false;
        warnaSel.style.background = '#ffffff';
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '-- Pilih Warna Line ' + ln + ' --';
        warnaSel.appendChild(ph);

        colors.forEach(function (clr) {
            const opt = document.createElement('option');
            opt.value = clr;
            opt.textContent = clr;
            if (preferredColor && String(preferredColor).toLowerCase() === String(clr).toLowerCase()) {
                opt.selected = true;
            }
            warnaSel.appendChild(opt);
        });
    }

    if (lineSel) {
        lineSel.addEventListener('change', function () {
            populateColorsForLine(this.value, '');
        });
        if (lineSel.value) {
            populateColorsForLine(lineSel.value, INITIAL_WARNA);
        }
    }

    const inp = document.getElementById('newPartImageInput');
    const wrap = document.getElementById('newPartImagePreviewWrap');
    const img = document.getElementById('newPartImagePreview');
    if (inp && wrap && img) {
        inp.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) { wrap.classList.add('hidden'); return; }
            const reader = new FileReader();
            reader.onload = e => { img.src = e.target.result; wrap.classList.remove('hidden'); };
            reader.readAsDataURL(file);
        });
    }
})();
</script>
@endsection
