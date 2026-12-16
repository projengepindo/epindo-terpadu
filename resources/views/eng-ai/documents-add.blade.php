@extends('layouts.app')

@section('title', 'Engineering AI — Tambah Dokumen Pengetahuan')

@section('content')
<div class="max-w-3xl mx-auto py-6 space-y-5">

    {{-- Header --}}
    <div>
        <h2 class="text-xl font-bold text-slate-900 flex items-center gap-2">
            <span class="w-8 h-8 rounded-lg bg-[#4e73df] text-white grid place-items-center shrink-0">
                <i data-lucide="book-plus" class="w-4 h-4"></i>
            </span>
            Tambah Dokumen Pengetahuan Engineering AI
        </h2>
        <p class="mt-1 text-sm text-slate-600">
            Tambahkan SOP, manual, datasheet, atau TDS ke knowledge base. Dokumen terindeks akan dipakai
            agen AI sebagai <b>evidence</b> saat menjawab pertanyaan engineering.
        </p>
    </div>

    {{-- Status health EAA --}}
    <div class="rounded-xl border border-[#e3e6f0] bg-[#f8f9fc] px-4 py-2.5 text-[11.5px] text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-1">
        <span class="font-bold text-[10px] uppercase tracking-widest text-slate-500">Status sistem</span>
        <span class="px-1.5 py-0.5 rounded font-bold border {{ ($engAiHealth['configured'] ?? false) ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700' }}">
            DeepSeek {{ ($engAiHealth['configured'] ?? false) ? 'siap' : 'belum dikonfigurasi' }}
        </span>
        <span>{{ $engAiHealth['indexed_documents'] ?? 0 }} dokumen terindeks · {{ $engAiHealth['embedded_documents'] ?? 0 }} ter-embed</span>
        <span class="text-slate-400">Folder: {{ str_replace('\\', '/', $docsRoot) }}</span>
    </div>

    {{-- Tabs --}}
    <div class="flex gap-1.5" id="method-tabs">
        <button type="button" data-tab="local"
            class="px-3.5 py-2 rounded-t-lg text-xs font-bold border border-b-0 border-[#d1d3e2] bg-white text-[#4e73df] flex items-center gap-1.5">
            <i data-lucide="hard-drive-upload" class="w-3.5 h-3.5"></i> Lokal (Upload File)
        </button>
        <button type="button" data-tab="external"
            class="px-3.5 py-2 rounded-t-lg text-xs font-bold border border-b-0 border-transparent bg-slate-100 text-slate-500 flex items-center gap-1.5">
            <i data-lucide="link" class="w-3.5 h-3.5"></i> Eksternal (URL)
        </button>
    </div>

    {{-- Panel form --}}
    <div class="rounded-b-xl rounded-tr-xl border border-[#d1d3e2] bg-white p-5 shadow-2xs">

        {{-- ================= FORM LOKAL ================= --}}
        <form id="form-local" class="space-y-4" novalidate>
            @csrf
            <input type="hidden" name="method" value="local">

            {{-- FILE INPUT (alamat dokumen lokal) --}}
            <div>
                <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1.5" for="local-file">
                    Alamat Dokumen <span class="text-rose-500">*</span>
                </label>
                <label for="local-file"
                    class="flex items-center gap-3 rounded-xl border-2 border-dashed border-[#c7cbdd] bg-[#f8f9fc] hover:border-[#4e73df] hover:bg-blue-50/40 transition cursor-pointer px-4 py-4">
                    <span class="w-9 h-9 rounded-lg bg-white border border-[#e3e6f0] grid place-items-center shrink-0 text-[#4e73df]">
                        <i data-lucide="file-up" class="w-4 h-4"></i>
                    </span>
                    <span class="min-w-0">
                        <span id="local-file-name" class="block text-xs font-bold text-slate-700 truncate">Klik untuk memilih file…</span>
                        <span class="block text-[10.5px] text-slate-500 mt-0.5">PDF, DOCX, XLSX, TXT, MD, CSV — maksimal 50 MB</span>
                    </span>
                </label>
                <input type="file" id="local-file" name="file" accept=".pdf,.docx,.xlsx,.xls,.txt,.md,.csv" class="hidden">
                <p class="hidden mt-1 text-[10.5px] text-rose-600 font-semibold" data-error-for="file"></p>
            </div>

            {{-- Jenis + Metadata --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Jenis Dokumen <span class="text-rose-500">*</span></label>
                    <select name="kind" data-kind-select class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @foreach ($kindOptions as $k)
                            <option value="{{ $k }}" @selected($k === 'tds')>{{ $kindLabels[$k] }} — kredibilitas {{ $credibilityOptions[$k] ?? 0.75 }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10.5px] text-slate-500" data-kind-desc>{{ $kindDescriptions['tds'] }}</p>
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Judul Dokumen</label>
                    <input type="text" name="title" placeholder="Contoh: Spesifikasi Chromate Line PZIR"
                        class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Line</label>
                    <input type="text" name="line" placeholder="PZIR" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">No. Dokumen</label>
                    <input type="text" name="document_no" placeholder="TDS-2024-01" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Revisi</label>
                    <input type="text" name="revision" placeholder="1" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Tgl Efektif</label>
                    <input type="date" name="effective_date" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
            </div>

            <div>
                <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Sumber / Vendor</label>
                <input type="text" name="source" placeholder="Contoh: XYZ Plating Chemicals" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="submit" data-submit-btn
                    class="rounded-lg btn-epindo-blue text-xs font-bold px-5 py-2.5 flex items-center gap-2 disabled:opacity-60 disabled:cursor-not-allowed">
                    <i data-lucide="database" class="w-3.5 h-3.5"></i>
                    <span data-submit-label>Indekskan ke Engineering AI</span>
                </button>
                <span data-status class="text-[11px] text-slate-500 font-semibold"></span>
            </div>
        </form>

        {{-- ================= FORM EKSTERNAL ================= --}}
        <form id="form-external" class="space-y-4 hidden" novalidate>
            @csrf
            <input type="hidden" name="method" value="external">

            <div>
                <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1.5" for="ext-url">
                    URL Dokumen (PDF) <span class="text-rose-500">*</span>
                </label>
                <input type="url" id="ext-url" name="url" required placeholder="https://vendor.com/tds/spesifikasi-chromate.pdf"
                    class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                <p class="mt-1 text-[10.5px] text-slate-500">Dokumen diunduh ke server lalu diindeks. Pastikan PDF bertext (bukan hasil scan).</p>
                <p class="hidden mt-1 text-[10.5px] text-rose-600 font-semibold" data-error-for="url"></p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Jenis Dokumen <span class="text-rose-500">*</span></label>
                    <select name="kind" data-kind-select data-default="tds" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                        @foreach ($kindOptions as $k)
                            <option value="{{ $k }}" @selected($k === 'tds')>{{ $kindLabels[$k] }} — kredibilitas {{ $credibilityOptions[$k] ?? 0.75 }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[10.5px] text-slate-500" data-kind-desc>{{ $kindDescriptions['tds'] }}</p>
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Judul (opsional)</label>
                    <input type="text" name="title" placeholder="Contoh: TDS Chromate Vendor ABC" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Line</label>
                    <input type="text" name="line" placeholder="PZIR" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">No. Dokumen</label>
                    <input type="text" name="document_no" placeholder="TDS-2024-01" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Revisi</label>
                    <input type="text" name="revision" placeholder="1" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
                <div>
                    <label class="block text-[10.5px] uppercase tracking-wider text-slate-600 font-bold mb-1">Sumber</label>
                    <input type="text" name="source" placeholder="Vendor / situs" class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-200">
                </div>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="submit" data-submit-btn
                    class="rounded-lg btn-epindo-blue text-xs font-bold px-5 py-2.5 flex items-center gap-2 disabled:opacity-60 disabled:cursor-not-allowed">
                    <i data-lucide="cloud-download" class="w-3.5 h-3.5"></i>
                    <span data-submit-label>Unduh &amp; Indekskan</span>
                </button>
                <span data-status class="text-[11px] text-slate-500 font-semibold"></span>
            </div>
        </form>

        {{-- ================= HASIL ================= --}}
        <div id="result-box" class="hidden mt-5 rounded-xl border p-4" data-ok="1">
            <div class="flex items-start gap-3">
                <span class="w-8 h-8 rounded-lg grid place-items-center shrink-0" data-result-icon>
                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-bold" data-result-message></p>
                    <div class="mt-2 rounded-lg bg-white/70 border px-3 py-2 text-[11px] space-y-1" data-result-detail></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Petunjuk singkat --}}
    <div class="rounded-xl border border-[#e3e6f0] bg-white p-4 text-[11px] text-slate-600 space-y-1.5">
        <p class="font-bold text-[10px] uppercase tracking-widest text-slate-500">Cara kerja pengindeksan</p>
        <p>1. File disimpan ke <code class="px-1 rounded bg-slate-100">storage/app/eng-docs/{jenis}/</code> dan metadata dicatat di <code class="px-1 rounded bg-slate-100">manifest.json</code>.</p>
        <p>2. Teks diekstrak per halaman lalu dipecah menjadi chunk (1000 karakter, overlap 150).</p>
        <p>3. Setiap chunk tersimpan di tabel <code class="px-1 rounded bg-slate-100">eng_ai_documents</code> dan langsung bisa dirujuk agen AI sebagai evidence.</p>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const root = document.currentScript ? document.currentScript.closest('body') : document;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const storeUrl = @json(route('eng-ai.documents-add.store'));
    const kindDescs = @json($kindDescriptions);
    const kindCreds = @json($credibilityOptions);

    // ---- Tab switching ----
    const tabs = document.querySelectorAll('#method-tabs [data-tab]');
    const forms = { local: document.getElementById('form-local'), external: document.getElementById('form-external') };

    function activate(tabName) {
        tabs.forEach((b) => {
            const active = b.dataset.tab === tabName;
            b.classList.toggle('bg-white', active);
            b.classList.toggle('text-[#4e73df]', active);
            b.classList.toggle('border-[#d1d3e2]', active);
            b.classList.toggle('bg-slate-100', !active);
            b.classList.toggle('text-slate-500', !active);
            b.classList.toggle('border-transparent', !active);
        });
        Object.entries(forms).forEach(([name, el]) => el.classList.toggle('hidden', name !== tabName));
        document.getElementById('result-box').classList.add('hidden');
    }

    tabs.forEach((b) => b.addEventListener('click', () => activate(b.dataset.tab)));

    // ---- Kind select: update deskripsi ----
    Object.values(forms).forEach((form) => {
        form.querySelector('[data-kind-select]')?.addEventListener('change', function () {
            const desc = form.querySelector('[data-kind-desc]');
            const cred = kindCreds[this.value] ?? '0.75';
            desc.textContent = (kindDescs[this.value] ?? '') + ' — kredibilitas ' + cred;
        });
    });

    // ---- File input: tampilkan nama file terpilih ----
    const fileInput = document.getElementById('local-file');
    fileInput.addEventListener('change', function () {
        document.getElementById('local-file-name').textContent =
            this.files.length ? this.files[0].name : 'Klik untuk memilih file…';
    });

    // ---- AJAX submit ----
    const busy = { value: false };

    Object.entries(forms).forEach(([name, form]) => {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (busy.value) return;

            const btn = form.querySelector('[data-submit-btn]');
            const label = form.querySelector('[data-submit-label]');
            const status = form.querySelector('[data-status]');
            form.querySelectorAll('[data-error-for]').forEach((el) => el.classList.add('hidden'));

            busy.value = true;
            btn.disabled = true;
            const original = label.textContent;
            label.textContent = 'Memproses…';
            status.textContent = 'Mengekstrak teks & mengindeks dokumen…';

            try {
                const fd = new FormData(form);
                const res = await fetch(storeUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: fd,
                });

                const payload = await res.json().catch(() => ({}));

                if (res.status === 422 && payload.errors) {
                    Object.entries(payload.errors).forEach(([field, msgs]) => {
                        const box = form.querySelector('[data-error-for="' + field + '"]');
                        if (box) {
                            box.textContent = msgs.join(' ');
                            box.classList.remove('hidden');
                        }
                    });
                    showResult(false, payload.message || 'Validasi gagal. Periksa isian form.', {});
                    status.textContent = '';
                    return;
                }

                if (!res.ok || !payload.ok) {
                    showResult(false, payload.message || ('Gagal (HTTP ' + res.status + ').'), {});
                    status.textContent = '';
                    return;
                }

                showResult(true, payload.message, payload);
                status.textContent = 'Selesai.';
                form.reset();
                document.getElementById('local-file-name').textContent = 'Klik untuk memilih file…';
            } catch (err) {
                showResult(false, 'Koneksi ke server gagal: ' + (err.message || err), {});
                status.textContent = '';
            } finally {
                busy.value = false;
                btn.disabled = false;
                label.textContent = original;
                if (window.lucide) window.lucide.createIcons();
            }
        });
    });

    // ---- Render hasil (termasuk alamat dokumen) ----
    function showResult(ok, message, data) {
        const box = document.getElementById('result-box');
        const icon = box.querySelector('[data-result-icon]');
        const msg = box.querySelector('[data-result-message]');
        const detail = box.querySelector('[data-result-detail]');

        box.classList.remove('hidden', 'border-emerald-300', 'bg-emerald-50', 'border-rose-300', 'bg-rose-50');
        box.classList.add(ok ? 'border-emerald-300' : 'border-rose-300', ok ? 'bg-emerald-50' : 'bg-rose-50');
        box.dataset.ok = ok ? '1' : '0';

        icon.className = 'w-8 h-8 rounded-lg grid place-items-center shrink-0 ' +
            (ok ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700');
        icon.innerHTML = '<i data-lucide="' + (ok ? 'check-circle-2' : 'alert-triangle') + '" class="w-4 h-4"></i>';

        msg.className = 'text-xs font-bold ' + (ok ? 'text-emerald-800' : 'text-rose-800');
        msg.textContent = message;

        const rows = [];
        if (data.address) rows.push(['Alamat dokumen tersimpan', data.address]);
        if (data.path) rows.push(['Path lengkap', data.path]);
        if (data.url) rows.push(['URL sumber', data.url]);
        if (data.kind) rows.push(['Jenis', data.kind + ' — kredibilitas ' + (data.credibility ?? '-')]);
        if (data.chunks !== undefined) rows.push(['Chunk terindeks', String(data.chunks) + (data.indexed_files !== undefined ? ' (dari ' + data.indexed_files + ' file)' : '')]);

        detail.innerHTML = '';
        rows.forEach(([k, v]) => {
            const row = document.createElement('div');
            row.className = 'flex flex-wrap gap-x-2';
            const kEl = document.createElement('span');
            kEl.className = 'font-bold text-slate-500 shrink-0';
            kEl.textContent = k + ':';
            const vEl = document.createElement('span');
            vEl.className = 'font-mono text-slate-700 break-all';
            vEl.textContent = v;
            row.appendChild(kEl);
            row.appendChild(vEl);
            detail.appendChild(row);
        });
        detail.classList.toggle('hidden', rows.length === 0);

        if (window.lucide) window.lucide.createIcons();
    }

    if (window.lucide) window.lucide.createIcons();
})();
</script>
@endpush
