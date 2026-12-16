{{--
    Panel Engineering AI Agent (EAA).
    Dipakai di Line Workspace (module=eng-ai) dan halaman OPAC (tab Engineering AI).

    Props:
      $eaKey     : string unik untuk id DOM
      $eaTitle   : judul panel
      $eaLine    : kode line (opsional, null = semua line)
      $eaPeriod  : periode Y-m (opsional)
      $eaScope   : label konteks tambahan (opsional)
      $eaQuick   : array pertanyaan cepat (opsional)
--}}
@php
    $eaId = 'ea-' . ($eaKey ?? 'panel');
    $eaLine = $eaLine ?? null;
    $eaPeriod = $eaPeriod ?? null;
    $eaScope = $eaScope ?? null;
    $eaQuick = $eaQuick ?? [
        'Ringkas masalah QCPC terbesar bulan ini dan akar penyebabnya',
        'Parameter proses apa yang paling sering out of spec?',
        'Apa rekomendasi perbaikan untuk defect white rust?',
        'Bandingkan NG loading bulan ini dengan bulan lalu',
    ];
    $eaContext = array_filter([
        'line' => $eaLine,
        'period' => $eaPeriod,
    ], fn ($v) => filled($v));
    $eaIsSuperAdmin = auth()->user()?->role?->value === 'super_admin';
@endphp

<div id="{{ $eaId }}"
    class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden no-print"
    data-ask-url="{{ route('eng-ai.ask') }}"
    data-ask-stream-url="{{ route('eng-ai.ask.agent.stream') }}"
    data-upload-url="{{ route('eng-ai.upload-attachment') }}"
    data-upgrade-url="{{ route('eng-ai.documents-add.store') }}"
    data-feedback-url="{{ route('eng-ai.feedback') }}"
    data-health-url="{{ route('eng-ai.health') }}"
    data-export-pptx-template="{{ route('eng-ai.export.pptx', ['engAiQuery' => '__ID__']) }}"
    data-export-pdf-template="{{ route('eng-ai.export.pdf', ['engAiQuery' => '__ID__']) }}"
    data-context='@json($eaContext)'>

    <div class="px-4 py-3 bg-gradient-to-r from-[#4e73df] to-[#224abe] text-white flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-7 h-7 rounded-lg bg-white/20 grid place-items-center shrink-0">
                <i data-lucide="bot" class="w-4 h-4"></i>
            </span>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-widest text-blue-100 font-bold">Engineering AI Agent</div>
                <div class="text-sm font-extrabold truncate">{{ $eaTitle ?? 'Konsultasi Engineering' }}</div>
            </div>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            @if($eaLine)
                <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-bold">Line {{ $eaLine }}</span>
            @endif
            @if($eaPeriod)
                <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-bold font-mono">{{ $eaPeriod }}</span>
            @endif
            <span class="px-2 py-0.5 rounded bg-emerald-400/30 text-[10px] font-bold" data-ea="engine">DeepSeek + QCPC lokal</span>
            @if($eaIsSuperAdmin)
                <button type="button" data-ea="open-upgrade"
                    title="Upgrade pengetahuan Engineering AI dengan dokumen internal atau sumber eksternal (Khusus Super Admin)"
                    class="px-2.5 py-1 rounded bg-amber-400 hover:bg-amber-300 text-slate-900 text-[10.5px] font-extrabold flex items-center gap-1 shadow-xs">
                    <i data-lucide="sparkles" class="w-3 h-3"></i> Upgrade AI
                </button>
            @endif
            <button type="button" data-ea="reset"
                class="px-2 py-1 rounded bg-white/15 hover:bg-white/25 text-[10.5px] font-bold flex items-center gap-1">
                <i data-lucide="rotate-ccw" class="w-3 h-3"></i> Sesi baru
            </button>
        </div>
    </div>

    @if($eaScope)
        <div class="px-4 py-1.5 bg-blue-50 border-b border-blue-100 text-[10.5px] text-blue-800 font-semibold">
            Konteks: {{ $eaScope }}
        </div>
    @endif

    <div data-ea="health" class="hidden px-4 py-1.5 border-b border-[#e3e6f0] bg-[#f8f9fc] text-[10.5px] text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-1"></div>

    <div class="grid grid-cols-1 lg:grid-cols-3">
        <div class="lg:col-span-2 flex flex-col border-b lg:border-b-0 lg:border-r border-[#e3e6f0]">
            <div class="px-3 py-2 border-b border-[#e3e6f0] bg-[#f8f9fc] flex flex-wrap gap-1.5" data-ea="quick">
                @php
                    $ea8dPrompt = 'Buatkan laporan engineering standar industri (format 8D Report / A3 Problem Solving ISO 9001 & IATF 16949) sekaligus siapkan untuk presentasi PPT'
                        . ($eaLine ? ' untuk Line ' . $eaLine : '')
                        . ($eaPeriod ? ' periode ' . $eaPeriod : '')
                        . '. Susun dengan heading jelas: (1) Executive Summary, (2) Problem Statement & Data Aktual QCPC/NG, (3) Containment Action, (4) Root Cause Analysis (4M1E & 5-Why), (5) Corrective & Preventive Action (PIC & target), (6) Verification & Standardization.';
                @endphp
                <button type="button" data-ea="quick-item" data-question="{{ $ea8dPrompt }}"
                    class="px-2.5 py-1 rounded-full bg-indigo-600 hover:bg-indigo-700 text-white border border-indigo-700 text-[10.5px] font-extrabold transition shadow-2xs">
                    📊 Laporan 8D Standar Industri + PPT
                </button>
                @foreach($eaQuick as $q)
                    <button type="button" data-ea="quick-item" data-question="{{ $q }}"
                        class="px-2 py-1 rounded-full bg-white hover:bg-blue-50 text-[#4e73df] border border-blue-200 text-[10.5px] font-bold transition">
                        {{ \Illuminate\Support\Str::limit($q, 46) }}
                    </button>
                @endforeach
            </div>

            <div data-ea="messages" class="h-[380px] overflow-y-auto p-3 space-y-3 bg-white">
                <div class="flex gap-2">
                    <span class="w-6 h-6 rounded-full bg-blue-100 text-[#4e73df] grid place-items-center shrink-0">
                        <i data-lucide="bot" class="w-3.5 h-3.5"></i>
                    </span>
                    <div class="rounded-lg rounded-tl-none bg-[#f8f9fc] border border-[#e3e6f0] px-3 py-2 text-[11.5px] text-slate-700 leading-relaxed">
                        Tanyakan masalah proses, QCPC, defect, atau parameter produksi. Saya akan menjawab memakai data internal
                        (QCPC, loading, laporan harian) dan menampilkan sumbernya sebagai <b>evidence</b>.
                        @if($eaLine)
                            <div class="mt-1 text-[10.5px] text-slate-500">Konteks line otomatis: <b>{{ $eaLine }}</b>.</div>
                        @endif
                    </div>
                </div>
            </div>

            <form data-ea="form" class="p-2.5 border-t border-[#e3e6f0] bg-white space-y-1.5">
                <div data-ea="attachments" class="hidden flex flex-wrap gap-1.5 pb-1"></div>
                <input type="file" data-ea="file-input" multiple
                    accept=".pdf,.docx,.xlsx,.xls,.csv,.txt,.md,.png,.jpg,.jpeg,.webp"
                    class="hidden">
                <div class="flex items-end gap-2">
                    <button type="button" data-ea="attach-btn"
                        title="Lampirkan gambar (PNG/JPG/WEBP) atau file (PDF/DOCX/XLSX/CSV/TXT) untuk dibaca AI"
                        class="px-2.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 border border-[#d1d3e2] text-xs font-bold flex items-center gap-1 shrink-0">
                        <i data-lucide="paperclip" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                        <span class="hidden sm:inline">File/Gambar</span>
                    </button>
                    <textarea data-ea="input" rows="2" maxlength="4000"
                        placeholder="Tulis pertanyaan atau lampirkan gambar/file (PDF, Excel, Word, PNG/JPG)..."
                        class="flex-1 resize-none px-2.5 py-1.5 rounded-lg border border-[#d1d3e2] text-[11.5px] leading-relaxed focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
                    <button type="submit" data-ea="send"
                        class="px-3 py-2 rounded-lg btn-epindo-blue text-xs font-bold flex items-center gap-1.5 shrink-0 disabled:opacity-60">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i> Tanya
                    </button>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <label class="flex items-center gap-1.5 text-[10.5px] text-slate-600 font-semibold">
                        <input type="checkbox" data-ea="deep" class="rounded border-slate-300">
                        Deep reasoning (lebih lambat, analisis mendalam)
                    </label>
                    <span data-ea="status" class="text-[10.5px] text-slate-400"></span>
                </div>
            </form>
        </div>

        <div class="p-3 space-y-2 bg-[#f8f9fc]">
            <div class="flex items-center justify-between">
                <div class="text-[10px] uppercase tracking-widest text-slate-500 font-extrabold">Evidence</div>
                <span data-ea="evidence-count" class="px-1.5 py-0.5 rounded bg-white border border-[#e3e6f0] text-[10px] font-bold text-slate-500">0</span>
            </div>
            <div data-ea="evidence" class="space-y-2 h-[440px] overflow-y-auto pr-0.5">
                <div class="text-[11px] text-slate-400 leading-relaxed">
                    Sumber internal yang dipakai model akan muncul di sini: dokumen QCPC per line/bulan,
                    agregat loading, dan laporan harian produksi.
                </div>
            </div>
            <div data-ea="usage" class="text-[10px] text-slate-400 font-mono"></div>
        </div>
    </div>

    @if($eaIsSuperAdmin)
        {{-- Modal Upgrade Kemampuan AI (Khusus Super Admin: tambah file internal / eksternal) --}}
        <div data-ea="upgrade-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
            <div class="bg-white rounded-xl max-w-lg w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3 text-xs">
                <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                            <i data-lucide="sparkles" class="w-4 h-4 text-amber-500"></i>
                            Upgrade Kemampuan Engineering AI
                        </h3>
                        <p class="text-[10.5px] text-slate-500">Tambahkan dokumen internal (SOP/Manual/TDS) atau URL eksternal ke knowledge base AI. Khusus Super Admin.</p>
                    </div>
                    <button type="button" data-ea="close-upgrade" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
                </div>

                <form data-ea="upgrade-form" class="space-y-3">
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 p-2 rounded-lg border border-[#d1d3e2] cursor-pointer has-[:checked]:border-[#4e73df] has-[:checked]:bg-blue-50">
                            <input type="radio" name="method" value="local" checked data-ea="up-method">
                            <span class="font-bold text-slate-700">File Internal (Upload)</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 rounded-lg border border-[#d1d3e2] cursor-pointer has-[:checked]:border-[#4e73df] has-[:checked]:bg-blue-50">
                            <input type="radio" name="method" value="external" data-ea="up-method">
                            <span class="font-bold text-slate-700">Sumber Eksternal (URL)</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Kategori Dokumen *</label>
                            <select name="kind" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                                <option value="sop">SOP (Standar Operasional)</option>
                                <option value="manual">Manual Operasional</option>
                                <option value="datasheet">Datasheet Mesin/Alat</option>
                                <option value="tds">TDS (Technical Data Sheet)</option>
                                <option value="other">Lainnya / Artikel Teknis</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Line Terkait (Opsional)</label>
                            <input type="text" name="line" value="{{ $eaLine ?? '' }}" placeholder="mis. PZ6, PN1, atau kosong"
                                class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Judul Dokumen (Opsional)</label>
                        <input type="text" name="title" placeholder="Contoh: TDS Lanthane Black 707 / SOP Plating PZ6"
                            class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    </div>

                    <div data-ea="up-local-wrap">
                        <label class="block font-bold text-slate-600 mb-1">Pilih File Internal (PDF, DOCX, XLSX, CSV, TXT, MD — maks 50 MB) *</label>
                        <input type="file" name="file" accept=".pdf,.docx,.xlsx,.xls,.txt,.md,.csv"
                            class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg bg-slate-50">
                    </div>

                    <div data-ea="up-external-wrap" class="hidden">
                        <label class="block font-bold text-slate-600 mb-1">URL Dokumen / Artikel Eksternal (PDF atau Halaman Web) *</label>
                        <input type="url" name="url" placeholder="https://vendor.com/tds/spesifikasi.pdf"
                            class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    </div>

                    <div data-ea="up-result" class="hidden p-2.5 rounded-lg text-[11px] font-semibold"></div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-[#eef0f6]">
                        <a href="{{ route('eng-ai.documents-add') }}" target="_blank" class="text-[11px] font-bold text-[#4e73df] hover:underline">
                            Buka Halaman Kelola Penuh ↗
                        </a>
                        <div class="flex gap-2">
                            <button type="button" data-ea="close-upgrade" class="px-3 py-1.5 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold">Tutup</button>
                            <button type="submit" data-ea="up-submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg font-extrabold">Indeks ke AI</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

<script>
(function () {
    const root = document.getElementById(@json($eaId));
    if (!root || root.dataset.eaReady === '1') return;
    root.dataset.eaReady = '1';

    const askUrl = root.dataset.askUrl;
    const askStreamUrl = root.dataset.askStreamUrl;
    const uploadUrl = root.dataset.uploadUrl;
    const upgradeUrl = root.dataset.upgradeUrl;
    const feedbackUrl = root.dataset.feedbackUrl;
    const exportPptxTpl = root.dataset.exportPptxTemplate || '';
    const exportPdfTpl = root.dataset.exportPdfTemplate || '';
    const baseContext = JSON.parse(root.dataset.context || '{}');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const messages = root.querySelector('[data-ea="messages"]');
    const evidenceBox = root.querySelector('[data-ea="evidence"]');
    const evidenceCount = root.querySelector('[data-ea="evidence-count"]');
    const usageBox = root.querySelector('[data-ea="usage"]');
    const form = root.querySelector('[data-ea="form"]');
    const input = root.querySelector('[data-ea="input"]');
    const sendBtn = root.querySelector('[data-ea="send"]');
    const statusBox = root.querySelector('[data-ea="status"]');
    const deep = root.querySelector('[data-ea="deep"]');
    const healthUrl = root.dataset.healthUrl;
    const healthBox = root.querySelector('[data-ea="health"]');
    const fileInput = root.querySelector('[data-ea="file-input"]');
    const attachBtn = root.querySelector('[data-ea="attach-btn"]');
    const attachmentsBox = root.querySelector('[data-ea="attachments"]');
    let pendingAttachments = [];

    function badge(label, ok) {
        const el = document.createElement('span');
        el.className = 'px-1.5 py-0.5 rounded font-bold border ' +
            (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700');
        el.textContent = label + (ok ? ' ✓' : ' ✗');
        return el;
    }

    async function loadHealth() {
        if (!healthUrl) return;

        try {
            const res = await fetch(healthUrl, { headers: { 'Accept': 'application/json' } });
            const payload = await res.json().catch(() => ({}));
            const h = payload.data || {};

            const engineBadge = root.querySelector('[data-ea="engine"]');
            if (engineBadge && h.chat_model) {
                engineBadge.textContent = (h.ollama_available ? 'Ollama ' : '') + h.chat_model + ' + QCPC';
            }

            healthBox.innerHTML = '';
            healthBox.appendChild(badge('LLM (' + (h.chat_model || 'AI') + ')', !!h.configured));
            healthBox.appendChild(badge('Ollama', !!h.ollama_available));
            healthBox.appendChild(badge('Chroma', !!h.chroma_available));

            const docs = document.createElement('span');
            docs.className = 'text-slate-500';
            docs.textContent = (h.indexed_documents ?? 0) + ' dokumen terindeks · ' +
                (h.embedded_documents ?? 0) + ' ter-embed · driver ' + (h.vector_driver || '-');
            healthBox.appendChild(docs);

            if (h.configured === false) {
                const warn = document.createElement('span');
                warn.className = 'text-amber-700 font-bold';
                warn.textContent = 'Isi ENG_AI_DEEPSEEK_API_KEY di .env agar jawaban AI aktif; retrieval dan evidence tetap berjalan.';
                healthBox.appendChild(warn);
            }

            healthBox.classList.remove('hidden');
            if (window.lucide) window.lucide.createIcons();
        } catch (e) {
            // Status opsional: abaikan bila gagal.
        }
    }

    let sessionId = null;
    let busy = false;
    let currentBotBubble = null;
    let streamingComplete = false;

    const esc = (s) => String(s == null ? '' : s);

    function bubble(text, mine) {
        const wrap = document.createElement('div');
        wrap.className = 'flex gap-2 ' + (mine ? 'justify-end' : '');

        const avatar = document.createElement('span');
        avatar.className = 'w-6 h-6 rounded-full grid place-items-center shrink-0 ' +
            (mine ? 'bg-slate-200 text-slate-600' : 'bg-blue-100 text-[#4e73df]');
        avatar.innerHTML = '<i data-lucide="' + (mine ? 'user' : 'bot') + '" class="w-3.5 h-3.5"></i>';

        const box = document.createElement('div');
        box.className = 'rounded-lg px-3 py-2 text-[11.5px] leading-relaxed whitespace-pre-wrap max-w-[85%] ' +
            (mine ? 'bg-[#4e73df] text-white rounded-tr-none' : 'bg-white border border-[#e3e6f0] text-slate-700 rounded-tl-none');
        box.textContent = text;

        if (mine) {
            wrap.appendChild(box);
            wrap.appendChild(avatar);
        } else {
            wrap.appendChild(avatar);
            wrap.appendChild(box);
        }

        messages.appendChild(wrap);
        messages.scrollTop = messages.scrollHeight;
        if (window.lucide) window.lucide.createIcons();
        return box;
    }

    function updateBotBubble(text, replace = false) {
        if (!currentBotBubble) {
            currentBotBubble = bubble(text, false);
        } else {
            const box = currentBotBubble;
            if (replace) {
                box.textContent = text;
            } else {
                box.textContent += text;
            }
        }
        messages.scrollTop = messages.scrollHeight;
    }

    function finalizeBotBubble() {
        currentBotBubble = null;
        streamingComplete = true;
    }

    function renderEvidence(items) {
        evidenceBox.innerHTML = '';
        evidenceCount.textContent = String(items.length);

        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'text-[11px] text-slate-400';
            empty.textContent = 'Belum ada dokumen relevan yang ditemukan untuk pertanyaan ini.';
            evidenceBox.appendChild(empty);
            return;
        }

        items.forEach((item, i) => {
            const card = document.createElement('details');
            card.className = 'bg-white rounded-lg border border-[#e3e6f0] p-2 text-[10.5px]';

            const summary = document.createElement('summary');
            summary.className = 'cursor-pointer font-bold text-slate-700 flex items-start gap-1.5';
            const badge = document.createElement('span');
            badge.className = 'px-1 rounded bg-blue-50 text-[#4e73df] font-extrabold shrink-0';
            badge.textContent = '#' + (i + 1);
            const title = document.createElement('span');
            title.className = 'flex-1';
            title.textContent = esc(item.title || item.source_type || 'Dokumen');
            summary.appendChild(badge);
            summary.appendChild(title);
            card.appendChild(summary);

            const meta = document.createElement('div');
            meta.className = 'mt-1 flex flex-wrap gap-1 text-[9.5px] text-slate-500';
            meta.textContent = (item.source_type || 'internal') + ' • skor ' + (item.score ?? '-') +
                ' • kredibilitas ' + (item.credibility ?? '-');
            card.appendChild(meta);

            const body = document.createElement('div');
            body.className = 'mt-1 text-[10.5px] text-slate-600 whitespace-pre-wrap';
            body.textContent = esc(item.snippet || '');
            card.appendChild(body);

            evidenceBox.appendChild(card);
        });
    }

    function setBusy(value) {
        busy = value;
        sendBtn.disabled = value;
        statusBox.textContent = value ? 'Menganalisis…' : '';
    }

    function renderPendingAttachments() {
        if (!attachmentsBox) return;
        attachmentsBox.innerHTML = '';
        if (!pendingAttachments.length) {
            attachmentsBox.classList.add('hidden');
            return;
        }
        attachmentsBox.classList.remove('hidden');
        pendingAttachments.forEach((att, idx) => {
            const chip = document.createElement('div');
            chip.className = 'inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-blue-50 border border-blue-200 text-[10.5px] text-slate-700 max-w-full';
            if (att.thumb) {
                const img = document.createElement('img');
                img.src = att.thumb;
                img.className = 'w-5 h-5 rounded object-cover border border-blue-200';
                chip.appendChild(img);
            }
            const label = document.createElement('span');
            label.className = 'truncate max-w-[180px] font-semibold';
            label.textContent = (att.is_image ? '🖼 ' : '📄 ') + att.name + ' (' + att.size_kb + ' KB)';
            label.title = att.warning || att.preview || att.name;
            chip.appendChild(label);

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'text-rose-600 hover:text-rose-800 font-extrabold px-1';
            rm.textContent = '×';
            rm.onclick = () => {
                pendingAttachments.splice(idx, 1);
                renderPendingAttachments();
            };
            chip.appendChild(rm);
            attachmentsBox.appendChild(chip);
        });
    }

    async function handleFilesSelected(fileList) {
        if (!fileList || !fileList.length || !uploadUrl) return;
        for (const file of Array.from(fileList)) {
            if (pendingAttachments.length >= 5) break;
            statusBox.textContent = 'Membaca lampiran ' + file.name + '…';
            const fd = new FormData();
            fd.append('file', file);

            let thumb = null;
            if (file.type && file.type.startsWith('image/')) {
                thumb = URL.createObjectURL(file);
            }

            try {
                const res = await fetch(uploadUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: fd,
                });
                const payload = await res.json().catch(() => ({}));
                if (!res.ok || !payload.ok) {
                    statusBox.textContent = payload.message || ('Gagal mengunggah ' + file.name);
                    statusBox.className = 'text-[10.5px] text-rose-600';
                    continue;
                }
                const att = payload.attachment;
                att.thumb = thumb;
                pendingAttachments.push(att);
                renderPendingAttachments();
                statusBox.textContent = att.warning
                    ? 'Lampiran siap (' + att.warning + ')'
                    : 'Lampiran ' + att.name + ' siap dibaca AI.';
                statusBox.className = 'text-[10.5px] text-emerald-600';
            } catch (e) {
                statusBox.textContent = 'Gagal upload: ' + (e.message || e);
                statusBox.className = 'text-[10.5px] text-rose-600';
            }
        }
        if (fileInput) fileInput.value = '';
    }

    async function ask(question) {
        let qText = (question || '').trim();
        if (busy) return;
        if (!qText && pendingAttachments.length > 0) {
            qText = 'Tolong analisa dan ringkas isi file/gambar yang saya lampirkan ini.';
        }
        if (!qText) return;
        if (qText.length < 8 && pendingAttachments.length > 0) {
            qText = qText + ' — analisa lampiran berikut.';
        }

        const attachedCopy = pendingAttachments.map(({ name, ext, is_image, extracted_text }) => ({
            name, ext, is_image, extracted_text,
        }));
        const bubbleText = attachedCopy.length
            ? qText + '\n\n' + attachedCopy.map(a => (a.is_image ? '🖼 ' : '📎 ') + a.name).join(' · ')
            : qText;

        bubble(bubbleText, true);
        input.value = '';
        pendingAttachments = [];
        renderPendingAttachments();
        setBusy(true);
        streamingComplete = false;
        currentBotBubble = null;

        // Show initial "thinking" bubble
        updateBotBubble('Menganalisis data internal dan menyusun jawaban…');

        try {
            const reqContext = Object.assign(
                {},
                baseContext,
                deep?.checked ? { deep_reasoning: true } : {},
                attachedCopy.length ? { attachments: attachedCopy } : {}
            );
            const res = await fetch(askStreamUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'text/event-stream',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    question: qText,
                    session_id: sessionId,
                    context: reqContext,
                }),
            });

            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                updateBotBubble(err.message || ('Gagal menghubungi Engineering AI (HTTP ' + res.status + ').'), true);
                currentBotBubble?.classList.add('text-rose-700');
                return;
            }

            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let accumulatedAnswer = '';
            let usage = null;
            let validation = null;
            let queryId = null;
            let intent = null;
            let citations = [];
            let toolResults = [];
            let evidence = [];

            while (true) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });
                const lines = buffer.split('\n');
                buffer = lines.pop() || '';

                for (const line of lines) {
                    const trimmed = line.trim();
                    if (!trimmed || !trimmed.startsWith('data: ')) continue;

                    try {
                        const chunk = JSON.parse(trimmed.slice(6));
                        if (chunk.intent) intent = chunk.intent;
                        if (chunk.session_id) sessionId = chunk.session_id;

                        // Handle different stages
                        if (chunk.stage) {
                            switch (chunk.stage) {
                                case 'planning_done':
                                    updateBotBubble('Merencanakan strategi analisis…', true);
                                    break;
                                case 'retrieval_done':
                                    if (chunk.evidence?.length) {
                                        evidence = chunk.evidence;
                                        renderEvidence(evidence);
                                        updateBotBubble('Mengambil bukti internal (' + chunk.evidence.length + ' dokumen)…', true);
                                    }
                                    break;
                                case 'tools_done':
                                    if (chunk.tool_results?.length) {
                                        toolResults = chunk.tool_results;
                                        updateBotBubble('Menjalankan analisis ontologi (' + chunk.tool_results.length + ' tool)…', true);
                                    }
                                    break;
                                case 'streaming':
                                    if (chunk.chunk) {
                                        accumulatedAnswer += chunk.chunk;
                                        updateBotBubble(accumulatedAnswer, true);
                                    }
                                    break;
                                case 'stream_done':
                                    accumulatedAnswer = chunk.accumulated || accumulatedAnswer;
                                    updateBotBubble(accumulatedAnswer, true);
                                    usage = chunk.usage;
                                    break;
                                case 'complete':
                                    if (chunk.accumulated) {
                                        accumulatedAnswer = chunk.accumulated;
                                        updateBotBubble(accumulatedAnswer, true);
                                    }
                                    validation = chunk.validation;
                                    citations = chunk.citations || citations;
                                    toolResults = chunk.tool_results || toolResults;
                                    evidence = chunk.evidence || evidence;
                                    queryId = chunk.query_id;
                                    usage = chunk.usage || usage;
                                    break;
                                case 'error':
                                    updateBotBubble('Error: ' + (chunk.error || 'Unknown error'), true);
                                    currentBotBubble?.classList.add('text-rose-700');
                                    break;
                            }
                        }
                    } catch (e) {
                        // Ignore parse errors for malformed chunks
                    }
                }
            }

            // Render evidence
            renderEvidence(evidence);

            // Update usage
            if (usage) {
                usageBox.textContent = 'intent: ' + (intent || '-') +
                    ' | token: ' + (usage.prompt_tokens ?? '-') + '/' + (usage.completion_tokens ?? '-') +
                    ' | model: ' + (usage.model ?? '-');
            }

            // Validation
            if (validation) {
                const statusText = validation.valid ? '✓ Valid' : '⚠ ' + (validation.issues || []).join(', ');
                statusBox.textContent = statusText;
                statusBox.className = validation.valid ? 'text-[10.5px] text-emerald-600' : 'text-[10.5px] text-amber-600';
            }

            // Export PPTX / PDF & Feedback buttons
            if (queryId && currentBotBubble) {
                const pptxUrl = exportPptxTpl.replace('__ID__', encodeURIComponent(String(queryId)));
                const pdfUrl = exportPdfTpl.replace('__ID__', encodeURIComponent(String(queryId)));

                if (/\b(ppt|pptx|powerpoint|slide|presentasi|deck)\b/i.test(qText || '')) {
                    const pptBanner = document.createElement('div');
                    pptBanner.className = 'mt-2 p-2 rounded-lg bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-2 text-[11px]';
                    pptBanner.innerHTML =
                        '<span class="font-bold text-emerald-900">✅ File presentasi PowerPoint (.pptx) standar industri siap diunduh:</span>' +
                        '<a href="' + pptxUrl + '" class="px-2.5 py-1 rounded-md bg-orange-600 hover:bg-orange-700 text-white font-extrabold inline-flex items-center gap-1 shadow-2xs">📊 Download PPTX</a>';
                    currentBotBubble.appendChild(pptBanner);
                }

                const expBar = document.createElement('div');
                expBar.className = 'mt-2 pt-2 border-t border-slate-200/80 flex flex-wrap items-center gap-1.5';
                expBar.innerHTML =
                    '<span class="text-[10px] text-slate-400 font-semibold">Ekspor Laporan:</span>' +
                    '<a href="' + pptxUrl + '" class="px-2 py-0.5 rounded border border-orange-300 bg-orange-50 hover:bg-orange-100 text-orange-800 text-[10px] font-extrabold inline-flex items-center gap-1">📊 Export PPTX</a>' +
                    '<a href="' + pdfUrl + '" class="px-2 py-0.5 rounded border border-rose-300 bg-rose-50 hover:bg-rose-100 text-rose-800 text-[10px] font-extrabold inline-flex items-center gap-1">📄 Export PDF (Standar Industri)</a>';
                currentBotBubble.appendChild(expBar);

                const fb = document.createElement('div');
                fb.className = 'mt-1.5 flex items-center gap-1.5';
                fb.innerHTML = '<span class="text-[10px] text-slate-400 font-semibold">Jawaban ini:</span>';
                [['helpful', 'Membantu', 'bg-emerald-50 border-emerald-200 text-emerald-700'],
                 ['partially', 'Sebagian', 'bg-amber-50 border-amber-200 text-amber-700'],
                 ['not_helpful', 'Kurang', 'bg-rose-50 border-rose-200 text-rose-700']]
                    .forEach(([rating, label, classes]) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'px-1.5 py-0.5 rounded border text-[10px] font-bold ' + classes;
                        btn.textContent = label;
                        btn.onclick = async () => {
                            btn.disabled = true;
                            try {
                                await fetch(feedbackUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                    body: JSON.stringify({ query_id: queryId, rating: rating }),
                                });
                                fb.innerHTML = '<span class="text-[10px] text-emerald-600 font-bold">Terima kasih, umpan balik tersimpan.</span>';
                            } catch (e) {
                                btn.disabled = false;
                            }
                        };
                        fb.appendChild(btn);
                    });
                currentBotBubble.appendChild(fb);
            }

            if (!streamingComplete) {
                finalizeBotBubble();
            }

            messages.scrollTop = messages.scrollHeight;
        } catch (e) {
            if (currentBotBubble) {
                currentBotBubble.textContent = 'Koneksi ke server gagal: ' + (e.message || e);
                currentBotBubble.classList.add('text-rose-700');
            }
        } finally {
            setBusy(false);
            finalizeBotBubble();
        }
    }

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            ask(input.value);
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                ask(input.value);
            }
        });

        root.querySelectorAll('[data-ea="quick-item"]').forEach((btn) => {
            btn.addEventListener('click', () => ask(btn.dataset.question || ''));
        });

        attachBtn?.addEventListener('click', () => fileInput?.click());
        fileInput?.addEventListener('change', (e) => handleFilesSelected(e.target.files));

        // Modal Upgrade Kemampuan AI (khusus Super Admin)
        const upgradeModal = root.querySelector('[data-ea="upgrade-modal"]');
        const upgradeForm = root.querySelector('[data-ea="upgrade-form"]');
        const upLocalWrap = root.querySelector('[data-ea="up-local-wrap"]');
        const upExternalWrap = root.querySelector('[data-ea="up-external-wrap"]');
        const upResult = root.querySelector('[data-ea="up-result"]');
        const upSubmit = root.querySelector('[data-ea="up-submit"]');

        root.querySelector('[data-ea="open-upgrade"]')?.addEventListener('click', () => {
            if (!upgradeModal) return;
            upResult?.classList.add('hidden');
            upgradeModal.classList.remove('hidden');
            upgradeModal.classList.add('flex');
        });
        root.querySelectorAll('[data-ea="close-upgrade"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                upgradeModal?.classList.add('hidden');
                upgradeModal?.classList.remove('flex');
            });
        });
        root.querySelectorAll('[data-ea="up-method"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const isExt = radio.value === 'external' && radio.checked;
                upLocalWrap?.classList.toggle('hidden', isExt);
                upExternalWrap?.classList.toggle('hidden', !isExt);
            });
        });
        upgradeForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!upgradeUrl) return;
            if (upSubmit) upSubmit.disabled = true;
            if (upResult) {
                upResult.textContent = 'Mengindeks dokumen ke knowledge base Engineering AI…';
                upResult.className = 'p-2.5 rounded-lg text-[11px] font-semibold bg-blue-50 text-blue-800 border border-blue-200';
            }
            try {
                const fd = new FormData(upgradeForm);
                const res = await fetch(upgradeUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: fd,
                });
                const payload = await res.json().catch(() => ({}));
                if (res.ok && payload.ok) {
                    if (upResult) {
                        upResult.textContent = '✓ ' + (payload.message || 'Dokumen berhasil diindeks.') +
                            ' (' + (payload.chunks ?? 0) + ' chunk ditambahkan)';
                        upResult.className = 'p-2.5 rounded-lg text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200';
                    }
                    upgradeForm.reset();
                    upLocalWrap?.classList.remove('hidden');
                    upExternalWrap?.classList.add('hidden');
                    loadHealth();
                } else {
                    const errMsg = payload.message || (payload.errors ? Object.values(payload.errors).flat().join(' ') : 'Gagal mengindeks dokumen.');
                    if (upResult) {
                        upResult.textContent = '✕ ' + errMsg;
                        upResult.className = 'p-2.5 rounded-lg text-[11px] font-semibold bg-rose-50 text-rose-800 border border-rose-200';
                    }
                }
            } catch (err) {
                if (upResult) {
                    upResult.textContent = '✕ Gagal menghubungi server: ' + (err.message || err);
                    upResult.className = 'p-2.5 rounded-lg text-[11px] font-semibold bg-rose-50 text-rose-800 border border-rose-200';
                }
            } finally {
                if (upSubmit) upSubmit.disabled = false;
            }
        });

        root.querySelector('[data-ea="reset"]')?.addEventListener('click', () => {
            sessionId = null;
            messages.innerHTML = '';
            renderEvidence([]);
            usageBox.textContent = '';
            bubble('Sesi baru dimulai. Silakan ajukan pertanyaan engineering.', false);
        });

        loadHealth();
    })();
</script>
